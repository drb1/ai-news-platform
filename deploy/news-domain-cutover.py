#!/usr/bin/env python3
"""Explicit central host cutover. Never run from a reconciliation timer."""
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
import uuid

BASE = Path("/etc/dokploy/traefik")
DYNAMIC = BASE / "dynamic"
STATE_DIR = Path("/var/lib/news-domain-cutover")
APP_SERVICE = "news-platform-news-platform-lkjt1j"
PROOF_PATH = "/.well-known/news-platform-cutover-proof"
HOST_PATTERN = r"(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*"
PROOF_PATTERN = r"[a-f0-9]{64}"


def checked(args, timeout=30):
    return subprocess.run(args, check=True, capture_output=True, text=True, timeout=timeout).stdout


def valid_host(host):
    return isinstance(host, str) and len(host) <= 253 and re.fullmatch(HOST_PATTERN, host)


def validate_plan(plan, website):
    if (plan.get("status") != "PREFLIGHT_READY" or plan.get("website_id") != website
            or plan.get("probe_path") != PROOF_PATH or plan.get("activation_enabled") is not False
            or type(plan.get("request_id")) is not int or plan["request_id"] < 1):
        raise ValueError("Cutover preflight not ready")
    if (not valid_host(plan.get("current_hostname")) or not valid_host(plan.get("pending_hostname"))
            or plan["current_hostname"] == plan["pending_hostname"]):
        raise ValueError("Invalid hostnames")
    for key in ("current_proof", "pending_proof", "expected_canonical_proof"):
        if not isinstance(plan.get(key), str) or not re.fullmatch(PROOF_PATTERN, plan[key]):
            raise ValueError("Invalid identity marker")
    return {key: plan[key] for key in ("website_id", "request_id", "current_hostname",
            "pending_hostname", "current_proof", "pending_proof", "expected_canonical_proof",
            "status", "probe_path", "activation_enabled")}


def artisan(app, website, command, *options):
    return json.loads(checked(["docker", "exec", app, "php", "artisan",
                               command, str(website), "--no-ansi", *options], 60))


def get_plan(app, website, origin):
    return validate_plan(artisan(app, website, "platform:domain-route-preparation",
                                 "--origin-ip=" + origin), website)


def status(app, website):
    value = artisan(app, website, "platform:domain-cutover")
    if (value.get("website_id") != website or not valid_host(value.get("current_hostname"))
            or not isinstance(value.get("aliases"), list) or type(value.get("active")) is not bool):
        raise ValueError("Invalid publisher status")
    return value


def active_cutover(value, plan):
    if not value["active"] or value["current_hostname"] != plan["pending_hostname"]:
        return None
    matches = [row for row in value["aliases"] if row.get("hostname") == plan["current_hostname"]
               and row.get("canonical_hostname") == plan["pending_hostname"]
               and isinstance(row.get("cutover_id"), str)
               and re.fullmatch(r"[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}", row["cutover_id"])]
    return matches[0]["cutover_id"] if len(matches) == 1 else None


def rolled_back(value, plan, cutover):
    return (isinstance(cutover, str) and bool(re.fullmatch(r"[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}", cutover))
            and value["active"] and value["current_hostname"] == plan["current_hostname"]
            and any(row.get("hostname") == plan["pending_hostname"]
                    and row.get("canonical_hostname") == plan["current_hostname"]
                    and row.get("cutover_id") is None
                    and row.get("rolled_back_cutover_id") == cutover for row in value["aliases"]))


def route(website, host):
    key = f"news-active-domain-{website}"
    return f"""# Managed by news-domain-cutover; website={website}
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


def route_file(website):
    return DYNAMIC / f"news-active-domain-{website}.yml"


def journal_file(website):
    return STATE_DIR / f"{website}.json"


def atomic_write(path, text, mode=0o600, exclusive=False, temp_dir=None):
    temp = None
    try:
        with tempfile.NamedTemporaryFile(mode="w", dir=temp_dir or path.parent, delete=False) as handle:
            temp = Path(handle.name)
            handle.write(text)
            handle.flush()
            os.fsync(handle.fileno())
        temp.chmod(mode)
        if exclusive:
            os.link(temp, path)
        else:
            os.replace(temp, path)
        directory = os.open(path.parent, os.O_DIRECTORY)
        try:
            os.fsync(directory)
        finally:
            os.close(directory)
    finally:
        if temp:
            temp.unlink(missing_ok=True)


def save(website, plan, phase, cutover=None):
    STATE_DIR.mkdir(mode=0o700, parents=True, exist_ok=True)
    if STATE_DIR.is_symlink() or journal_file(website).is_symlink():
        raise ValueError("Unsafe journal path")
    atomic_write(journal_file(website), json.dumps({"plan": plan, "phase": phase, "cutover_id": cutover}) + "\n")


def load(website):
    path = journal_file(website)
    if path.is_symlink() or not path.is_file():
        raise ValueError("Existing cutover journal required")
    value = json.loads(path.read_text())
    value["plan"] = validate_plan(value["plan"], website)
    return value


def check_conflicts(website, host):
    probe = DYNAMIC / f"news-pending-probe-{website}.yml"
    if probe.is_symlink() or not probe.is_file():
        raise ValueError("Existing restricted probe route required")
    probe_text = probe.read_text()
    if (not probe_text.startswith(f"# Managed by news-pending-domain-probe; website={website}\n")
            or f'Host({chr(96)}{host}{chr(96)}) && Path(' not in probe_text):
        raise ValueError("Restricted probe does not match the pending hostname")
    for path in DYNAMIC.iterdir():
        if path == probe or path.suffix not in {".yml", ".yaml", ".toml"}:
            continue
        if path.is_symlink():
            raise ValueError("Routing symlink requires review")
        if path.is_file() and host in path.read_text().lower():
            raise ValueError("Existing hostname routing reference requires review")
    for service in checked(["docker", "service", "ls", "--format", "{{.ID}}"]).splitlines():
        labels = checked(["docker", "service", "inspect", service, "--format",
                          "{{json .Spec.Labels}} {{json .Spec.TaskTemplate.ContainerSpec.Labels}}"])
        if host in labels.lower():
            raise ValueError("Existing service routing reference requires review")


def curl(host, ip, path, proof=False):
    args = ["curl", "--disable", "--proto", "=https", "--silent", "--show-error",
            "--noproxy", "*", "--max-time", "8", "--resolve", f"{host}:443:{ip}"]
    if proof:
        args += ["--max-filesize", "1024", "--write-out", "\n%{http_code}"]
    else:
        args += ["--output", "/dev/null", "--write-out", "%{http_code}\n%{redirect_url}"]
    return checked(args + [f"https://{host}{path}"], 10)


def identity(host, origin, expected):
    return all(curl(host, ip, PROOF_PATH, True) == expected + "\n200"
               for ip in ("127.0.0.1", origin))


def home(host, origin, expected, destination=""):
    return all(curl(host, ip, "/") == expected + "\n" + destination
               for ip in ("127.0.0.1", origin))


def wait_for(check, attempts=5):
    for _ in range(attempts):
        try:
            if check():
                return True
        except subprocess.SubprocessError:
            pass
        time.sleep(2)
    return False


def remove_owned_route(website, plan):
    path = route_file(website)
    if path.is_symlink():
        raise ValueError("Unsafe permanent route path")
    if path.exists():
        if not path.is_file() or path.read_text() != route(website, plan["pending_hostname"]):
            raise ValueError("Permanent route changed; manual recovery required")
        path.unlink()
        print("PERMANENT_ROUTE_REMOVED")


def verify_rollback(app, website, origin, plan, cutover):
    value = status(app, website)
    if not rolled_back(value, plan, cutover):
        raise ValueError("Rollback state not confirmed; permanent route retained")
    old = plan["current_hostname"]
    if not wait_for(lambda: identity(old, origin, plan["current_proof"]) and home(old, origin, "200")):
        raise ValueError("Original publisher verification failed; permanent route retained")
    remove_owned_route(website, plan)
    save(website, plan, "rolled_back", cutover)
    print("ROLLBACK_VERIFIED")


def rollback(app, website, origin, plan, expected_cutover=None):
    value = status(app, website)
    if rolled_back(value, plan, expected_cutover):
        verify_rollback(app, website, origin, plan, expected_cutover)
        return
    cutover = active_cutover(value, plan)
    if not cutover or (expected_cutover and cutover != expected_cutover):
        raise ValueError("Exact active cutover not confirmed; permanent route retained")
    save(website, plan, "rollback_requested", cutover)
    # If the command outcome is ambiguous, keep both the journal and routing.
    result = artisan(app, website, "platform:domain-cutover", "--rollback=" + cutover, "--confirm")
    if result.get("status") != "ROLLED_BACK" or result.get("cutover_id") != cutover:
        raise ValueError("Rollback command outcome uncertain")
    verify_rollback(app, website, origin, plan, cutover)


def verify_no_routes(website, host):
    # Never delete a route during release. The existing probe reconciler must
    # have removed its obsolete file, and rollback must have removed the permanent route.
    for name in (f"news-active-domain-{website}.yml", f"news-pending-probe-{website}.yml",
                 f"news-cutover-rehearsal-{website}.yml"):
        path = DYNAMIC / name
        if path.exists() or path.is_symlink():
            raise ValueError("Domain route cleanup not complete; reservation retained")
    for path in DYNAMIC.rglob("*"):
        if path.is_symlink():
            raise ValueError("Routing symlink requires review")
        if path.is_file() and path.suffix.lower() in {".yml", ".yaml", ".toml"}:
            if host in path.read_text().lower():
                raise ValueError("Hostname still referenced by routing configuration")
    for service in checked(["docker", "service", "ls", "--format", "{{.ID}}"]).splitlines():
        labels = checked(["docker", "service", "inspect", service, "--format",
                          "{{json .Spec.Labels}} {{json .Spec.TaskTemplate.ContainerSpec.Labels}}"])
        if host in labels.lower():
            raise ValueError("Hostname still referenced by service routing configuration")
    for container in checked(["docker", "ps", "--format", "{{.ID}}"]).splitlines():
        labels = checked(["docker", "inspect", container, "--format", "{{json .Config.Labels}}"])
        if host in labels.lower():
            raise ValueError("Hostname still referenced by container routing configuration")


def http_not_found(host, ip):
    return checked(["curl", "--disable", "--proto", "=http", "--silent", "--show-error",
                    "--noproxy", "*", "--max-time", "8", "--resolve", f"{host}:80:{ip}",
                    "--output", "/dev/null", "--write-out", "%{http_code}",
                    f"http://{host}/"], 10) == "404"


def release(app, website, origin, journal, confirmed, apply):
    plan = journal["plan"]
    cutover = journal.get("cutover_id")
    old, host = plan["current_hostname"], plan["pending_hostname"]
    if confirmed != host:
        raise ValueError("Exact rolled-back hostname confirmation required")
    if journal.get("phase") not in {"rolled_back", "release_requested"}:
        raise ValueError("Verified rollback journal required")
    if not rolled_back(status(app, website), plan, cutover):
        raise ValueError("Exact rollback reservation not confirmed")
    if not identity(old, origin, plan["current_proof"]) or not home(old, origin, "200"):
        raise ValueError("Restored publisher verification failed")
    verify_no_routes(website, host)
    # Fail closed on unexpected status, redirects, connection or certificate errors.
    # TLS failure alone cannot establish that a hostname has no remaining routes.
    if not home(host, origin, "404") or not all(http_not_found(host, ip) for ip in ("127.0.0.1", origin)):
        raise ValueError("Retired hostname still responds unexpectedly; reservation retained")
    if not apply:
        print("RELEASE_PREVIEW=PASS")
        return 0
    archive = STATE_DIR / "archive"
    if archive.is_symlink():
        raise ValueError("Unsafe journal archive")
    archive.mkdir(mode=0o700, exist_ok=True)
    destination = archive / f"{website}-{cutover}.json"
    if destination.exists() or destination.is_symlink():
        raise ValueError("Existing release archive requires review")
    save(website, plan, "release_requested", cutover)
    result = artisan(app, website, "platform:domain-cutover", "--release-host=" + host,
                     "--cutover-id=" + cutover, "--current-proof=" + plan["current_proof"], "--confirm")
    if (result.get("status") != "RELEASED" or result.get("website_id") != website
            or result.get("cutover_id") != cutover or result.get("released_hostname") != host
            or result.get("current_hostname") != old):
        raise ValueError("Release outcome uncertain; journal retained")
    save(website, plan, "released", cutover)
    atomic_write(destination, journal_file(website).read_text(), exclusive=True)
    journal_file(website).unlink()
    print("HOSTNAME_RELEASED")
    return 0


def activate(app, website, origin, plan, apply, confirmed):
    old = plan["current_hostname"]
    new = plan["pending_hostname"]
    if route_file(website).exists() or route_file(website).is_symlink() or journal_file(website).exists():
        raise ValueError("Existing cutover route or journal; review recovery before retry")
    check_conflicts(website, new)
    print(route(website, new), end="")
    if not apply:
        print("CUTOVER_PREVIEW=PASS")
        return 0
    if confirmed != new:
        raise ValueError("Exact pending hostname confirmation required")
    before = status(app, website)
    if (not before["active"] or before["current_hostname"] != old or before["aliases"]
            or before.get("activation_enabled") is not True):
        raise ValueError("Database activation is disabled or publisher state changed")
    if not identity(old, origin, plan["current_proof"]) or not home(old, origin, "200"):
        raise ValueError("Current website health check failed")
    if not home(new, origin, "404"):
        raise ValueError("Pending homepage is not isolated")
    save(website, plan, "preparing")
    try:
        atomic_write(route_file(website), route(website, new), mode=0o644, exclusive=True, temp_dir=BASE)
        if not wait_for(lambda: identity(new, origin, plan["pending_proof"]) and home(new, origin, "404")):
            raise ValueError("Permanent route preparation failed")
        if not identity(old, origin, plan["current_proof"]) or not home(old, origin, "200"):
            raise ValueError("Existing website changed during preparation")
        if get_plan(app, website, origin) != plan:
            raise ValueError("Pending request changed")
    except Exception:
        # No activation has been requested. Only remove our exact route if the old site is still canonical.
        current = status(app, website)
        if current["current_hostname"] == old and not current["aliases"]:
            remove_owned_route(website, plan)
            journal_file(website).unlink()
        raise
    # Write durable intent before invoking the database transaction.
    cutover = str(uuid.uuid4())
    save(website, plan, "activation_requested", cutover)
    try:
        result = artisan(app, website, "platform:domain-cutover", "--activate", "--confirm",
                         "--origin-ip=" + origin, "--current-proof=" + plan["current_proof"],
                         "--pending-proof=" + plan["pending_proof"], "--cutover-id=" + cutover)
        if (result.get("status") != "ACTIVATED" or result.get("website_id") != website
                or result.get("current_hostname") != new or result.get("previous_hostname") != old
                or result.get("cutover_id") != cutover or active_cutover(status(app, website), plan) != cutover):
            raise ValueError("Database activation outcome uncertain")
        save(website, plan, "activated", cutover)
        if not wait_for(lambda: identity(new, origin, plan["expected_canonical_proof"])
                        and home(new, origin, "200") and home(old, origin, "302", "https://" + new + "/")):
            raise ValueError("Post-activation verification failed")
        save(website, plan, "verified", cutover)
        print("CUTOVER_VERIFIED")
        return 0
    except Exception:
        print("ACTIVATION_CHECK_FAILED; checking recovery state")
        # Never remove a permanent route on an ambiguous activation outcome.
        # A failed docker exec may have left an in-flight database command.
        try:
            rollback(app, website, origin, plan, cutover)
        except Exception:
            print("RECOVERY_REQUIRED; journal and permanent route retained")
            raise
        return 2


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("website", type=int)
    modes = parser.add_mutually_exclusive_group()
    modes.add_argument("--preview", action="store_true")
    modes.add_argument("--activate", action="store_true")
    modes.add_argument("--rollback", action="store_true")
    modes.add_argument("--abort-prepared", action="store_true")
    modes.add_argument("--release-preview", action="store_true")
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
            raise ValueError("Verified public origin required")
        origin = origins[0]
        addresses = checked(["ip", "-4", "-o", "addr", "show", "scope", "global"]).splitlines()
        if not any(line.split()[3].split("/")[0] == origin for line in addresses):
            raise ValueError("Origin is not assigned locally")
        apps = checked(["docker", "ps", "--filter", f"name={APP_SERVICE}",
                        "--format", "{{.ID}}"]).splitlines()
        if not apps:
            raise ValueError("Application unavailable")
        app = apps[0]
        if args.release_preview or args.release:
            return release(app, args.website, origin, load(args.website), args.confirm_host, args.release)
        if args.rollback or args.abort_prepared:
            journal = load(args.website)
            plan = journal["plan"]
            if args.confirm_host != plan["pending_hostname"]:
                raise ValueError("Exact external hostname confirmation required")
            if args.abort_prepared:
                current = status(app, args.website)
                if (journal.get("phase") != "preparing" or journal.get("cutover_id") is not None
                        or current["current_hostname"] != plan["current_hostname"] or current["aliases"]
                        or not identity(plan["current_hostname"], origin, plan["current_proof"])):
                    raise ValueError("Cannot safely abort; activation might have been requested")
                remove_owned_route(args.website, plan)
                journal_file(args.website).unlink()
                print("PREPARATION_ABORTED")
            else:
                if not journal.get("cutover_id") and journal.get("phase") != "rolled_back":
                    raise ValueError("No active cutover identity; use abort-prepared for an interrupted preparation")
                rollback(app, args.website, origin, plan, journal.get("cutover_id"))
            return 0
        return activate(app, args.website, origin, get_plan(app, args.website, origin),
                        args.activate, args.confirm_host)


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except (ValueError, KeyError, TypeError, OSError, subprocess.SubprocessError) as error:
        print("CUTOVER_FAILED: " + (str(error) if isinstance(error, ValueError) else type(error).__name__))
        raise SystemExit(1)
