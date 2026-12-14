#!/usr/bin/env python3
"""Explicit central host cutover. Never run from a reconciliation timer."""
import argparse
import json
from pathlib import Path
import re
import subprocess
import uuid

from news_domain_host import BASE, DYNAMIC, checked, atomic_write, wait_for
import news_domain_host as host_ops
STATE_DIR = Path("/var/lib/news-domain-cutover")
PROOF_PATH = "/.well-known/news-platform-cutover-proof"


def valid_host(host):
    return host_ops.valid_host(host)


def validate_plan(plan, website):
    if (plan.get("status") != "PREFLIGHT_READY" or plan.get("website_id") != website
            or plan.get("probe_path") != PROOF_PATH or plan.get("activation_enabled") is not False
            or type(plan.get("request_id")) is not int or plan["request_id"] < 1):
        raise ValueError("Cutover preflight not ready")
    if (not valid_host(plan.get("current_hostname")) or not valid_host(plan.get("pending_hostname"))
            or plan["current_hostname"] == plan["pending_hostname"]):
        raise ValueError("Invalid hostnames")
    for key in ("current_proof", "pending_proof", "expected_canonical_proof"):
        if not host_ops.valid_proof(plan.get(key)):
            raise ValueError("Invalid identity marker")
    return {key: plan[key] for key in ("website_id", "request_id", "current_hostname",
            "pending_hostname", "current_proof", "pending_proof", "expected_canonical_proof",
            "status", "probe_path", "activation_enabled")}


def artisan(app, website, command, *options):
    return host_ops.artisan(app, website, command, *options, run=checked)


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
    return host_ops.full_host_route(website, host, "news-active-domain",
                                    "news-domain-cutover")


def route_file(website):
    return DYNAMIC / f"news-active-domain-{website}.yml"


def journal_file(website):
    return STATE_DIR / f"{website}.json"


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
    probe = host_ops.restricted_probe(DYNAMIC, website, host)
    host_ops.inspect_routes(DYNAMIC, host, allowed=(probe,), run=checked)


def curl(host, ip, path, proof=False, scheme="https"):
    return host_ops.curl(host, ip, path, proof=proof, scheme=scheme, run=checked)


def identity(host, origin, expected):
    return host_ops.identity(host, origin, PROOF_PATH, expected, request=curl)


def home(host, origin, expected, destination=""):
    return host_ops.home(host, origin, expected, destination, request=curl)


def remove_owned_route(website, plan):
    if host_ops.remove_exact_route(route_file(website), route(website, plan["pending_hostname"])):
        print("PERMANENT_ROUTE_REMOVED")


def retired_www(value, plan):
    rows = [row for row in value["aliases"] if row.get("www_state") is not None]
    if not rows:
        return None
    host = "www." + plan["pending_hostname"]
    if (len(rows) != 1 or rows[0].get("hostname") != host
            or rows[0].get("canonical_hostname") != plan["pending_hostname"]
            or rows[0].get("www_state") != "disabled"
            or rows[0].get("cutover_id") is not None
            or rows[0].get("rolled_back_cutover_id") is not None):
        raise ValueError("Retired www reservation needs manual review")
    return host


def verify_rollback(app, website, origin, plan, cutover):
    value = status(app, website)
    if not rolled_back(value, plan, cutover):
        raise ValueError("Rollback state not confirmed; permanent route retained")
    old = plan["current_hostname"]
    if not wait_for(lambda: identity(old, origin, plan["current_proof"]) and home(old, origin, "200")):
        raise ValueError("Original publisher verification failed; permanent route retained")
    # Record verified recovery before non-essential route cleanup. Re-running
    # rollback is safe and can retry cleanup after a transient file conflict.
    save(website, plan, "rolled_back", cutover)
    print("ROLLBACK_VERIFIED")
    remove_owned_route(website, plan)
    www = retired_www(value, plan)
    if www:
        path = DYNAMIC / f"news-www-alias-{website}.yml"
        if host_ops.remove_exact_route(path, host_ops.full_host_route(website, www, "news-www-alias", "news-www-alias")):
            print("WWW_ROUTE_REMOVED; reservation retained")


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
    for name in (f"news-active-domain-{website}.yml", f"news-pending-probe-{website}.yml",
                 f"news-cutover-rehearsal-{website}.yml", f"news-www-alias-{website}.yml"):
        path = DYNAMIC / name
        if path.exists() or path.is_symlink():
            raise ValueError("Domain route cleanup not complete; reservation retained")
    host_ops.inspect_routes(DYNAMIC, host, run=checked)


def http_not_found(host, ip):
    return host_ops.retired_http(host, ip, request=curl)


def release(app, website, origin, journal, confirmed, apply):
    plan = journal["plan"]
    cutover = journal.get("cutover_id")
    old, host = plan["current_hostname"], plan["pending_hostname"]
    if confirmed != host:
        raise ValueError("Exact rolled-back hostname confirmation required")
    if journal.get("phase") not in {"rolled_back", "release_requested"}:
        raise ValueError("Verified rollback journal required")
    value = status(app, website)
    if not rolled_back(value, plan, cutover):
        raise ValueError("Exact rollback reservation not confirmed")
    www = retired_www(value, plan)
    if not identity(old, origin, plan["current_proof"]) or not home(old, origin, "200"):
        raise ValueError("Restored publisher verification failed")
    for retired in (host, www) if www else (host,):
        verify_no_routes(website, retired)
        # TLS failure alone cannot establish that a hostname has no remaining routes.
        if not home(retired, origin, "404") or not all(http_not_found(retired, ip) for ip in ("127.0.0.1", origin)):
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
    parser.add_argument("--expected-target", help="Exact approved request, cutover or alias identity")
    args = parser.parse_args()
    with host_ops.host_context(args.website, run=checked) as (app, origin):
        if args.release_preview or args.release:
            journal = load(args.website)
            if args.expected_target and journal.get("cutover_id") != args.expected_target:
                raise ValueError("Approved cutover identity changed")
            return release(app, args.website, origin, journal, args.confirm_host, args.release)
        if args.rollback or args.abort_prepared:
            journal = load(args.website)
            plan = journal["plan"]
            if args.expected_target and journal.get("cutover_id") != args.expected_target:
                raise ValueError("Approved cutover identity changed")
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
        plan = get_plan(app, args.website, origin)
        if args.expected_target and str(plan["request_id"]) != args.expected_target:
            raise ValueError("Approved pending request identity changed")
        return activate(app, args.website, origin, plan, args.activate, args.confirm_host)


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except (ValueError, KeyError, TypeError, OSError, subprocess.SubprocessError) as error:
        print("CUTOVER_FAILED: " + (str(error) if isinstance(error, ValueError) else type(error).__name__))
        raise SystemExit(1)
