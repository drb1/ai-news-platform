#!/usr/bin/env python3
"""Central host only. Reconcile verification routes and execute explicit Superadmin approvals."""
import argparse
import fcntl
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
import time

from news_domain_host import valid_host

DYNAMIC = Path("/etc/dokploy/traefik/dynamic")
STATE_DIR = Path("/var/lib/news-external-domain-reconcile")
PROBE = "/usr/local/sbin/news-pending-domain-probe"
SERVICE = "news-platform-news-platform-lkjt1j"
LIMIT = 3
RETRY_SECONDS = 900
REFRESH_SECONDS = 300
MANUAL_MIN_INTERVAL = 120
STATUSES = {"ELIGIBLE", "OWNERSHIP_PENDING", "EXPIRED", "INELIGIBLE"}


def run(args, timeout=30):
    return subprocess.run(args, capture_output=True, text=True, timeout=timeout, check=False)


def checked(args, timeout=30):
    result = run(args, timeout)
    if result.returncode:
        raise RuntimeError("Command failed: " + args[0])
    return result.stdout


def inventory(app):
    payload = json.loads(checked(["docker", "exec", app, "php", "artisan",
                                  "platform:pending-domain-inventory", "--no-ansi"]))
    if payload.get("mode") != "read_only" or not isinstance(payload.get("domains"), list):
        raise ValueError("Invalid inventory")
    rows = {}
    for row in payload["domains"]:
        site, request = row["website_id"], row["request_id"]
        if (type(site) is not int or type(request) is not int or not 0 < site < 10**18
                or request < 1 or site in rows or row["status"] not in STATUSES
                or not isinstance(row["hostname"], str)):
            raise ValueError("Invalid inventory entry")
        refresh = row.get("refresh_requested_at", 0)
        if type(refresh) is not int or refresh < 0:
            raise ValueError("Invalid refresh request timestamp")
        rows[site] = row
    return rows


def candidates(rows, state, now):
    eligible = []
    for site, row in rows.items():
        if row["status"] not in {"ELIGIBLE", "OWNERSHIP_PENDING"}:
            continue
        previous = state.get(str(row["request_id"]), {})
        due = previous.get("due", 0)
        requested = row.get("refresh_requested_at", 0)
        last_attempt = previous.get("attempted_at", max(0, due - RETRY_SECONDS))
        consumed = previous.get("consumed_refresh", 0)
        if consumed < requested <= now and now >= last_attempt + MANUAL_MIN_INTERVAL:
            due = min(due, now)
        if due <= now:
            eligible.append((due, site))
    return [site for _, site in sorted(eligible)[:LIMIT]]


def obsolete_routes(rows, directory):
    obsolete = []
    for path in sorted(directory.glob("news-pending-probe-*.yml")):
        match = re.fullmatch(r"news-pending-probe-([1-9][0-9]{0,17})\.yml", path.name)
        if not match or path.is_symlink() or not path.is_file():
            continue
        site = int(match.group(1))
        with path.open() as handle:
            if handle.readline().strip() != f"# Managed by news-pending-domain-probe; website={site}":
                continue
        if site not in rows or rows[site]["status"] in {"EXPIRED", "INELIGIBLE"}:
            obsolete.append(site)
    return obsolete[:LIMIT]


def save_state(state):
    with tempfile.NamedTemporaryFile(mode="w", dir=STATE_DIR, delete=False) as handle:
        temp = Path(handle.name)
        json.dump(state, handle)
        handle.flush()
        os.fsync(handle.fileno())
    try:
        os.replace(temp, STATE_DIR / "retry.json")
    finally:
        temp.unlink(missing_ok=True)


DNS_FAILURES = {"OWNERSHIP_TXT_MISSING", "DNS_LOOKUP_FAILED", "IPV4_MISSING",
                "IPV6_REVIEW_REQUIRED", "ORIGIN_MISMATCH", "REQUEST_CHANGED",
                "REQUEST_EXPIRED", "SITE_CHANGED", "HOSTNAME_CONFLICT",
                "OWNERSHIP_NOT_VERIFIED", "INVALID_HOSTNAME"}


def probe_failure(result):
    # Never log raw command output, ownership tokens, proof markers or secrets.
    match = re.search(r'"status"\s*:\s*"([A-Z_]+)"', result.stdout)
    if match and match.group(1) in DNS_FAILURES:
        return match.group(1)
    if "TLS_PROBE=PENDING_OR_FAILED; retry after checking ACME logs" in result.stdout.splitlines():
        return "TLS_PENDING"
    if any(text in result.stderr for text in ("requires review", "Existing probe differs", "Another reconciliation")):
        return "ROUTING_REVIEW_REQUIRED"
    return "PROBE_RETRY_REQUIRED"


def record_check(app, row, status, delay):
    result = run(["docker", "exec", app, "php", "artisan", "platform:domain-check-result",
                  str(row["website_id"]), str(row["request_id"]), status,
                  "--retry-in=" + str(delay), "--no-ansi"], 30)
    if result.returncode:
        print(f"website={row['website_id']} diagnostic_record=FAILED")


def attempt(app, row):
    site = str(row["website_id"])
    if row["status"] == "OWNERSHIP_PENDING":
        result = run(["docker", "exec", app, "php", "artisan",
                      "platform:pending-domain", site, "--verify", "--no-ansi"], 30)
        if result.returncode:
            return "OWNERSHIP_PENDING", RETRY_SECONDS
        # Only proceed with the same request; the host probe independently checks DNS again.
        current = inventory(app).get(int(site))
        if not current or current["request_id"] != row["request_id"] or current["status"] != "ELIGIBLE":
            return "REQUEST_CHANGED", RETRY_SECONDS
    result = run([PROBE, site, "--apply"], 120)
    if result.returncode == 0 and "TLS_PROBE=PASS" in result.stdout.splitlines():
        return "TLS_READY", REFRESH_SECONDS
    return probe_failure(result), RETRY_SECONDS


OPERATIONS = {
    "activate": ("/usr/local/sbin/news-domain-cutover", "--activate", "CUTOVER_VERIFIED"),
    "rollback": ("/usr/local/sbin/news-domain-cutover", "--rollback", "ROLLBACK_VERIFIED"),
    "release": ("/usr/local/sbin/news-domain-cutover", "--release", "HOSTNAME_RELEASED"),
    "www_connect": ("/usr/local/sbin/news-www-alias", "--apply", "WWW_ACTIVE=PASS"),
    "www_disconnect": ("/usr/local/sbin/news-www-alias", "--disconnect", "WWW_DISABLED; reservation retained"),
    "www_release": ("/usr/local/sbin/news-www-alias", "--release", "WWW_RELEASED"),
}
UUID = r"[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}"


def validate_operation(value):
    if not isinstance(value, dict):
        raise ValueError("Invalid domain operation")
    action = value.get("action")
    website = value.get("website_id")
    host = value.get("hostname")
    key = value.get("operation_key")
    target = value.get("target_id")
    if (action not in OPERATIONS or type(website) is not int or not 0 < website < 10**18
            or not valid_host(host, max_length=238)
            or not isinstance(key, str) or not re.fullmatch(UUID, key)
            or not isinstance(target, str)):
        raise ValueError("Invalid domain operation identity")
    pattern = UUID if action in {"rollback", "release"} else r"[1-9][0-9]{0,17}"
    if not re.fullmatch(pattern, target):
        raise ValueError("Invalid domain operation target")
    return value


def process_approved_operation(app):
    payload = json.loads(checked(["docker", "exec", app, "php", "artisan",
                                  "platform:domain-operation", "--claim", "--no-ansi"]))
    if not isinstance(payload, dict) or "operation" not in payload:
        raise ValueError("Invalid operation handoff")
    if payload["operation"] is None:
        return False
    operation = validate_operation(payload["operation"])
    site = str(operation["website_id"])
    action = operation["action"]
    script, mode, marker = OPERATIONS[action]
    outcome = "verification_failed"
    cutover_invoked = False
    try:
        # Refresh the existing restricted probe immediately before cutover.
        # No independent TLS or routing implementation is introduced.
        if action == "activate":
            probe = run([PROBE, site, "--apply"], 120)
            if probe.returncode or "TLS_PROBE=PASS" not in probe.stdout.splitlines():
                print(f"website={site} activation_probe={probe_failure(probe)}")
                raise RuntimeError("Fresh restricted probe failed")
        cutover_invoked = True
        result = run([script, site, mode, "--confirm-host=" + operation["hostname"],
                      "--expected-target=" + operation["target_id"]], 480)
        if result.returncode == 0 and marker in result.stdout.splitlines():
            outcome = "completed"
    except subprocess.TimeoutExpired:
        outcome = "interrupted"
    except (RuntimeError, OSError, ValueError):
        outcome = "verification_failed"
    # Only a failed pre-mutation restricted probe may return to DNS waiting.
    # Once the coordinator is invoked, ambiguity always requires explicit review.
    if action == "activate" and operation.get("automatic") is True and not cutover_invoked:
        outcome = "retry_dns"
    # Never retry automatically after a command might have mutated the live domain.
    checked(["docker", "exec", app, "php", "artisan", "platform:domain-operation",
             "--finish=" + operation["operation_key"], "--result=" + outcome, "--no-ansi"])
    print(f"website={site} approved_action={action} result={outcome}")
    return True


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    group = parser.add_mutually_exclusive_group()
    group.add_argument("--preview", action="store_true")
    group.add_argument("--apply", action="store_true")
    args = parser.parse_args()
    os.umask(0o077)
    # A separate worker lock; the probe itself takes the shared routing lock.
    with open("/var/lock/news-external-domain-reconcile.lock", "a") as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            print("EXTERNAL_RECONCILIATION_ALREADY_RUNNING")
            return 0
        apps = checked(["docker", "ps", "--filter", f"name={SERVICE}",
                        "--format", "{{.ID}}"]).splitlines()
        if not apps:
            raise RuntimeError("Application unavailable")
        app = apps[0]
        # One approved operation per timer invocation. Preview never claims work.
        if args.apply and process_approved_operation(app):
            return 0
        rows = inventory(app)
        state_path = STATE_DIR / "retry.json"
        state = json.loads(state_path.read_text()) if state_path.exists() else {}
        if not isinstance(state, dict):
            raise ValueError("Invalid retry state")
        now = int(time.time())
        cleanup = obsolete_routes(rows, DYNAMIC)
        due = candidates(rows, state, now)
        print(json.dumps({"mode": "apply" if args.apply else "preview",
                          "total": len(rows), "due_website_ids": due,
                          "obsolete_probe_website_ids": cleanup}))
        if not args.apply:
            return 0
        STATE_DIR.mkdir(mode=0o700, parents=True, exist_ok=True)
        live = {str(row["request_id"]) for row in rows.values()
                if row["status"] in {"ELIGIBLE", "OWNERSHIP_PENDING"}}
        state = {key: value for key, value in state.items() if key in live}
        failed = False
        for site in cleanup:
            try:
                result = run([PROBE, str(site), "--remove-if-obsolete"], 45)
                print(f"website={site} cleanup={'REMOVED' if result.returncode == 0 else 'BLOCKED'}")
                failed |= result.returncode != 0
            except subprocess.TimeoutExpired:
                print(f"website={site} cleanup=TIMEOUT")
                failed = True
        tls_ready = False
        for site in due:
            row = rows[site]
            key = str(row["request_id"])
            # Persist cooldown before executing so interruptions cannot cause rapid retries.
            started = int(time.time())
            consumed = max(state.get(key, {}).get("consumed_refresh", 0),
                           row.get("refresh_requested_at", 0))
            state[key] = {"due": started + RETRY_SECONDS,
                          "attempted_at": started, "consumed_refresh": consumed}
            save_state(state)
            try:
                status, delay = attempt(app, row)
            except (RuntimeError, ValueError, subprocess.TimeoutExpired):
                status, delay = "RETRY_REQUIRED", RETRY_SECONDS
            state[key] = {"due": int(time.time()) + delay,
                          "attempted_at": started, "consumed_refresh": consumed}
            tls_ready |= status == "TLS_READY"
            save_state(state)
            print(f"website={site} status={status}")
            try:
                record_check(app, row, status, delay)
            except (OSError, subprocess.TimeoutExpired):
                print(f"website={site} diagnostic_record=FAILED")
        save_state(state)
        # A fresh attestation can unlock an already-consented activation.
        # Still execute at most one approved operation per invocation.
        if tls_ready:
            process_approved_operation(app)
        return int(failed)


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except (RuntimeError, ValueError, OSError, KeyError, TypeError, subprocess.TimeoutExpired) as error:
        print("EXTERNAL_RECONCILIATION_FAILED: " + type(error).__name__)
        raise SystemExit(1)
