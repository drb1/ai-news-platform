#!/usr/bin/env python3
"""Explicit root-only www alias routing; never modifies canonical publisher routes."""
import argparse
import fcntl
import ipaddress
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
import time

BASE = Path("/etc/dokploy/traefik")
DYNAMIC = BASE / "dynamic"
APP_SERVICE = "news-platform-news-platform-lkjt1j"
WWW_PATH = "/.well-known/news-platform-www-proof"
CANONICAL_PATH = "/.well-known/news-platform-cutover-proof"
HOST = r"(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*"
PROOF = r"[a-f0-9]{64}"


def checked(args, timeout=30):
    return subprocess.run(args, check=True, capture_output=True, text=True, timeout=timeout).stdout


def artisan(app, website, *args):
    return json.loads(checked(["docker", "exec", app, "php", "artisan", "platform:www-alias",
                               str(website), "--no-ansi", *args], 60))


def valid_host(host):
    return isinstance(host, str) and len(host) <= 238 and bool(re.fullmatch(HOST, host))


def valid_proof(proof):
    return isinstance(proof, str) and bool(re.fullmatch(PROOF, proof))


def validate_status(value, website):
    alias = value.get("alias")
    canonical = value.get("canonical_hostname")
    if (value.get("website_id") != website or value.get("eligible") is not True
            or not valid_host(canonical) or not valid_proof(value.get("canonical_proof"))
            or not isinstance(alias, dict) or alias.get("hostname") != "www." + canonical
            or not valid_host(alias["hostname"]) or type(alias.get("alias_id")) is not int
            or alias["alias_id"] < 1 or alias.get("state") not in {"pending", "active", "disabled"}):
        raise ValueError("Eligible external publisher and exact www alias required")
    return value


def validate_plan(plan, value):
    alias = value["alias"]
    if (plan.get("status") != "DNS_READY" or plan.get("website_id") != value["website_id"]
            or plan.get("alias_id") != alias["alias_id"] or plan.get("hostname") != alias["hostname"]
            or plan.get("state") != alias["state"] or plan.get("state") not in {"pending", "active"}
            or plan.get("canonical_hostname") != value["canonical_hostname"]
            or plan.get("canonical_proof") != value["canonical_proof"]
            or not valid_proof(plan.get("expected_proof")) or plan.get("probe_path") != WWW_PATH):
        raise ValueError("Fresh DNS and unchanged alias identity required")
    return plan


def route_file(website):
    return DYNAMIC / f"news-www-alias-{website}.yml"


def route(website, host):
    key = f"news-www-alias-{website}"
    return f"""# Managed by news-www-alias; website={website}
http:
  routers:
    {key}:
      rule: "Host({chr(96)}{host}{chr(96)})"
      entryPoints:
        - websecure
      service: {key}
      tls:
        certResolver: letsencrypt
        domains:
          - main: "{host}"
    {key}-http:
      rule: "Host({chr(96)}{host}{chr(96)})"
      entryPoints:
        - web
      service: {key}
      middlewares:
        - {key}-https
  middlewares:
    {key}-https:
      redirectScheme:
        scheme: https
        permanent: false
  services:
    {key}:
      loadBalancer:
        passHostHeader: true
        servers:
          - url: "http://{APP_SERVICE}:80"
"""


def inspect_routes(website, host, allow_owned=False):
    owned = route_file(website)
    for path in DYNAMIC.rglob("*"):
        if path.is_symlink():
            raise ValueError("Routing symlink requires operator review")
        if not path.is_file() or path.suffix.lower() not in {".yml", ".yaml", ".toml"}:
            continue
        text = path.read_text()
        if path == owned:
            if not allow_owned or text != route(website, host):
                raise ValueError("Existing www route requires review")
        elif host in text.lower():
            raise ValueError("Existing hostname routing reference requires review")
    for service in checked(["docker", "service", "ls", "--format", "{{.ID}}"]).splitlines():
        labels = checked(["docker", "service", "inspect", service, "--format",
                          "{{json .Spec.Labels}} {{json .Spec.TaskTemplate.ContainerSpec.Labels}}"])
        if host in labels.lower():
            raise ValueError("Existing service routing reference requires review")
    for container in checked(["docker", "ps", "--format", "{{.ID}}"]).splitlines():
        labels = checked(["docker", "inspect", container, "--format", "{{json .Config.Labels}}"])
        if host in labels.lower():
            raise ValueError("Existing container routing reference requires review")


def write_route(website, host):
    path = route_file(website)
    expected = route(website, host)
    if path.is_symlink():
        raise ValueError("Unsafe route path")
    if path.exists():
        if not path.is_file() or path.read_text() != expected:
            raise ValueError("Existing route differs; review manually")
        return
    temp = None
    try:
        with tempfile.NamedTemporaryFile(mode="w", dir=BASE, delete=False) as handle:
            temp = Path(handle.name)
            handle.write(expected)
            handle.flush()
            os.fsync(handle.fileno())
        temp.chmod(0o644)
        os.link(temp, path)
    finally:
        if temp:
            temp.unlink(missing_ok=True)


def remove_route(website, host):
    path = route_file(website)
    if path.is_symlink():
        raise ValueError("Unsafe route path")
    if path.exists():
        if not path.is_file() or path.read_text() != route(website, host):
            raise ValueError("Route changed; review manually")
        path.unlink()


def curl(host, ip, path, proof=False, scheme="https"):
    port = 443 if scheme == "https" else 80
    args = ["curl", "--disable", "--proto", "=" + scheme, "--silent", "--show-error",
            "--noproxy", "*", "--max-time", "8", "--resolve", f"{host}:{port}:{ip}"]
    if proof:
        args += ["--max-filesize", "1024", "--write-out", "\n%{http_code}"]
    else:
        args += ["--output", "/dev/null", "--write-out", "%{http_code}\n%{redirect_url}"]
    return checked(args + [f"{scheme}://{host}{path}"], 10)


def identity(host, origin, path, proof):
    return all(curl(host, ip, path, True) == proof + "\n200" for ip in ("127.0.0.1", origin))


def home(host, origin, status, destination="", scheme="https"):
    return all(curl(host, ip, "/", scheme=scheme) == status + "\n" + destination
               for ip in ("127.0.0.1", origin))


def healthy(value, origin):
    canonical = value["canonical_hostname"]
    return (identity(canonical, origin, CANONICAL_PATH, value["canonical_proof"])
            and home(canonical, origin, "200"))


def wait_for(check):
    for _ in range(5):
        try:
            if check():
                return True
        except subprocess.SubprocessError:
            pass
        time.sleep(2)
    return False


def connect(app, website, origin, value, plan, confirmed, apply):
    validate_plan(plan, value)
    alias = value["alias"]
    host = alias["hostname"]
    canonical = value["canonical_hostname"]
    inspect_routes(website, host, allow_owned=True)
    print(route(website, host), end="")
    if not apply:
        print("WWW_PREVIEW=PASS")
        return 0
    if confirmed != host or value.get("activation_enabled") is not True:
        raise ValueError("Exact hostname confirmation and enabled cutover required")
    if not healthy(value, origin):
        raise ValueError("Canonical publisher verification failed")
    write_route(website, host)
    expected_home = "404" if alias["state"] == "pending" else "302"
    destination = "" if expected_home == "404" else "https://" + canonical + "/"
    if not wait_for(lambda: identity(host, origin, WWW_PATH, plan["expected_proof"])
                    and home(host, origin, expected_home, destination)):
        print("WWW_HTTPS_PENDING; route retained for certificate provisioning")
        return 2
    current = validate_status(artisan(app, website), website)
    fresh = validate_plan(artisan(app, website, "--plan", "--origin-ip=" + origin), current)
    if fresh != plan or not healthy(current, origin):
        raise ValueError("Alias or canonical publisher changed")
    result = artisan(app, website, "--activate", "--alias-id=" + str(alias["alias_id"]),
                     "--origin-ip=" + origin, "--proof=" + plan["expected_proof"], "--confirm")
    if (result.get("status") != "ACTIVE" or result.get("alias_id") != alias["alias_id"]
            or result.get("hostname") != host or result.get("canonical_hostname") != canonical):
        raise ValueError("Activation outcome uncertain; route retained")
    if not wait_for(lambda: home(host, origin, "302", "https://" + canonical + "/")
                    and healthy(value, origin)):
        result = artisan(app, website, "--disable", "--alias-id=" + str(alias["alias_id"]), "--confirm")
        if result.get("status") != "DISABLED" or result.get("alias_id") != alias["alias_id"]:
            raise ValueError("Disable outcome uncertain; route retained")
        print("WWW_VERIFICATION_FAILED; redirect disabled, reservation retained")
        return 2
    print("WWW_ACTIVE=PASS")
    return 0


def disconnect(app, website, origin, value, confirmed, release=False):
    alias = value["alias"]
    host, alias_id = alias["hostname"], alias["alias_id"]
    if confirmed != host or not healthy(value, origin):
        raise ValueError("Exact alias confirmation and healthy canonical publisher required")
    inspect_routes(website, host, allow_owned=True)
    if alias["state"] != "disabled":
        if release:
            raise ValueError("Disable and remove alias route before release")
        result = artisan(app, website, "--disable", "--alias-id=" + str(alias_id), "--confirm")
        if result.get("status") != "DISABLED" or result.get("alias_id") != alias_id:
            raise ValueError("Disable outcome uncertain; route retained")
    current = validate_status(artisan(app, website), website)
    if (current["alias"]["alias_id"] != alias_id or current["alias"]["state"] != "disabled"
            or current["canonical_proof"] != value["canonical_proof"] or not healthy(current, origin)):
        raise ValueError("Disabled alias identity not confirmed")
    if not release:
        remove_route(website, host)
        print("WWW_DISABLED; reservation retained")
        return 0
    inspect_routes(website, host)
    if not home(host, origin, "404") or not home(host, origin, "404", scheme="http"):
        raise ValueError("Unused hostname routing could not be verified; reservation retained")
    result = artisan(app, website, "--release", "--alias-id=" + str(alias_id), "--hostname=" + host,
                     "--proof=" + current["canonical_proof"], "--confirm")
    if (result.get("status") != "RELEASED" or result.get("alias_id") != alias_id
            or result.get("hostname") != host):
        raise ValueError("Release outcome uncertain; review database status")
    print("WWW_RELEASED")
    return 0


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("website", type=int)
    modes = parser.add_mutually_exclusive_group()
    modes.add_argument("--preview", action="store_true")
    modes.add_argument("--apply", action="store_true")
    modes.add_argument("--disconnect", action="store_true")
    modes.add_argument("--release", action="store_true")
    parser.add_argument("--confirm-host")
    args = parser.parse_args()
    if os.geteuid() != 0 or not 0 < args.website < 10**18:
        raise ValueError("Root and valid website ID required")
    os.umask(0o077)
    with open("/var/lock/news-domain-reconcile.lock", "a") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        origins = [line.split("=", 1)[1] for line in Path("/etc/news-domain-reconcile.env").read_text().splitlines()
                   if line.startswith("NEWS_ORIGIN_IPV4=")]
        if len(origins) != 1 or not ipaddress.IPv4Address(origins[0]).is_global:
            raise ValueError("Verified public IPv4 required")
        origin = origins[0]
        addresses = checked(["ip", "-4", "-o", "addr", "show", "scope", "global"]).splitlines()
        if not any(line.split()[3].split("/")[0] == origin for line in addresses):
            raise ValueError("Origin is not assigned locally")
        apps = checked(["docker", "ps", "--filter", f"name={APP_SERVICE}", "--format", "{{.ID}}"]).splitlines()
        if not apps:
            raise ValueError("Application unavailable")
        app = apps[0]
        value = validate_status(artisan(app, args.website), args.website)
        if args.disconnect or args.release:
            return disconnect(app, args.website, origin, value, args.confirm_host, args.release)
        plan = artisan(app, args.website, "--plan", "--origin-ip=" + origin)
        return connect(app, args.website, origin, value, plan, args.confirm_host, args.apply)


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except (ValueError, KeyError, TypeError, OSError, subprocess.SubprocessError) as error:
        print("WWW_ALIAS_FAILED: " + (str(error) if isinstance(error, ValueError) else type(error).__name__))
        raise SystemExit(1)
