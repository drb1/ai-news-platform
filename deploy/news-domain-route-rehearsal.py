#!/usr/bin/env python3
"""Explicit root-operated, reversible full-route rehearsal. Never activates a domain."""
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
PROOF_PATH = "/.well-known/news-platform-cutover-proof"


def checked(args, timeout=30):
    return subprocess.run(args, check=True, capture_output=True, text=True, timeout=timeout).stdout


def validate_plan(plan, website):
    if (plan.get("status") != "PREFLIGHT_READY" or plan.get("website_id") != website
            or plan.get("activation_enabled") is not False or plan.get("probe_path") != PROOF_PATH):
        raise ValueError("Cutover preflight is not ready")
    for field in ("current_hostname", "pending_hostname"):
        host = plan[field]
        if len(host) > 253 or not re.fullmatch(
                r"(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*", host):
            raise ValueError("Invalid hostname")
    if plan["current_hostname"] == plan["pending_hostname"]:
        raise ValueError("Hostnames must differ")
    for field in ("current_proof", "pending_proof"):
        if not re.fullmatch(r"[a-f0-9]{64}", plan[field]):
            raise ValueError("Invalid route identity")
    return plan


def route(website, host):
    key = f"news-cutover-rehearsal-{website}"
    return f"""# Managed by news-domain-route-rehearsal; website={website}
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
  services:
    {key}:
      loadBalancer:
        passHostHeader: true
        servers:
          - url: "http://{APP_SERVICE}:80"
"""


def check_conflicts(website, host):
    existing = DYNAMIC / f"news-pending-probe-{website}.yml"
    if existing.is_symlink() or not existing.is_file():
        raise ValueError("Restricted probe route must exist first")
    text = existing.read_text()
    if (not text.startswith(f"# Managed by news-pending-domain-probe; website={website}\n")
            or f'Host({chr(96)}{host}{chr(96)}) && Path(' not in text):
        raise ValueError("Restricted route does not match this request")
    for path in DYNAMIC.iterdir():
        if path == existing or path.suffix not in {".yml", ".yaml", ".toml"}:
            continue
        if path.is_symlink():
            raise ValueError("Routing symlink requires operator review")
        if path.is_file() and host in path.read_text().lower():
            raise ValueError("Existing external hostname route requires review")
    for service in checked(["docker", "service", "ls", "--format", "{{.ID}}"]).splitlines():
        labels = checked(["docker", "service", "inspect", service, "--format",
                          "{{json .Spec.Labels}} {{json .Spec.TaskTemplate.ContainerSpec.Labels}}"])
        if host in labels.lower():
            raise ValueError("Existing service hostname requires review")


def request(host, ip, path):
    return checked(["curl", "--disable", "--proto", "=https", "--silent", "--show-error",
                    "--noproxy", "*", "--max-time", "8", "--resolve", f"{host}:443:{ip}",
                    "--write-out", "\n%{http_code}", f"https://{host}{path}"], 10)


def verify(host, ip, proof):
    return request(host, ip, PROOF_PATH) == proof + "\n200"


def rehearse(website, plan, origin, app, apply):
    host = plan["pending_hostname"]
    old = plan["current_hostname"]
    filename = DYNAMIC / f"news-cutover-rehearsal-{website}.yml"
    if filename.exists() or filename.is_symlink():
        raise ValueError("Existing rehearsal route requires operator review")
    check_conflicts(website, host)
    yaml = route(website, host)
    print(yaml, end="")
    if not apply:
        print("FULL_ROUTE_PREVIEW=PASS")
        return 0
    if not all(verify(old, ip, plan["current_proof"]) for ip in ("127.0.0.1", origin)):
        raise ValueError("Existing managed route identity check failed")
    # A distinct endpoint must not already be reachable through another route.
    for ip in ("127.0.0.1", origin):
        if request(host, ip, PROOF_PATH).rsplit("\n", 1)[-1] != "404":
            raise ValueError("Pending host already has broader routing; review manually")
    temp = None
    created = False
    try:
        with tempfile.NamedTemporaryFile(mode="w", dir=BASE, delete=False) as handle:
            temp = Path(handle.name)
            handle.write(yaml)
            handle.flush()
            os.fsync(handle.fileno())
        temp.chmod(0o644)
        # The shared routing lock prevents our own workers from modifying this file.
        os.link(temp, filename)
        created = True
        for _ in range(5):
            if all(verify(host, ip, plan["pending_proof"]) for ip in ("127.0.0.1", origin)):
                break
            time.sleep(2)
        else:
            raise ValueError("New full-route identity probe failed")
        for ip in ("127.0.0.1", origin):
            if request(host, ip, "/").rsplit("\n", 1)[-1] != "404":
                raise ValueError("Pending host unexpectedly serves content")
            if not verify(old, ip, plan["current_proof"]):
                raise ValueError("Existing managed route changed")
        fresh = get_plan(app, website, origin)
        if any(fresh[key] != plan[key] for key in (
                "current_hostname", "pending_hostname", "current_proof", "pending_proof")):
            raise ValueError("Pending request changed during rehearsal")
        print("FULL_ROUTE_REHEARSAL=PASS")
    finally:
        if temp:
            temp.unlink(missing_ok=True)
        if created:
            if filename.is_symlink() or not filename.is_file() or filename.read_text() != yaml:
                raise ValueError("Rehearsal file changed; operator cleanup required")
            filename.unlink()
            print("REHEARSAL_ROUTE_REMOVED")
    for _ in range(5):
        if all(request(host, ip, PROOF_PATH).rsplit("\n", 1)[-1] == "404"
               for ip in ("127.0.0.1", origin)):
            print("RESTRICTED_ROUTING_RESTORED")
            return 0
        time.sleep(2)
    raise ValueError("Full route removal has not been confirmed")


def get_plan(app, website, origin):
    return validate_plan(json.loads(checked(["docker", "exec", app, "php", "artisan",
                         "platform:domain-route-preparation", str(website), "--origin-ip=" + origin,
                         "--no-ansi"], 45)), website)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("website", type=int)
    modes = parser.add_mutually_exclusive_group()
    modes.add_argument("--preview", action="store_true")
    modes.add_argument("--rehearse", action="store_true")
    args = parser.parse_args()
    if not 0 < args.website < 10**18:
        raise ValueError("Invalid website ID")
    os.umask(0o077)
    with open("/var/lock/news-domain-reconcile.lock", "a") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        lines = Path("/etc/news-domain-reconcile.env").read_text().splitlines()
        origins = [line.split("=", 1)[1] for line in lines if line.startswith("NEWS_ORIGIN_IPV4=")]
        if len(origins) != 1:
            raise ValueError("Exactly one verified origin required")
        origin = origins[0]
        if not ipaddress.IPv4Address(origin).is_global:
            raise ValueError("Invalid public IPv4")
        addresses = checked(["ip", "-4", "-o", "addr", "show", "scope", "global"]).splitlines()
        if not any(line.split()[3].split("/")[0] == origin for line in addresses):
            raise ValueError("Origin not assigned locally")
        apps = checked(["docker", "ps", "--filter", f"name={APP_SERVICE}",
                        "--format", "{{.ID}}"]).splitlines()
        if not apps:
            raise ValueError("Application unavailable")
        app = apps[0]
        return rehearse(args.website, get_plan(app, args.website, origin), origin, app, args.rehearse)


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except (ValueError, KeyError, TypeError, OSError, subprocess.SubprocessError) as error:
        print("REHEARSAL_FAILED: " + str(error) if isinstance(error, ValueError)
              else "REHEARSAL_FAILED: " + type(error).__name__)
        raise SystemExit(1)
