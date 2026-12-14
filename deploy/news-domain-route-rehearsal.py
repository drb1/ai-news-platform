#!/usr/bin/env python3
"""Explicit root-operated, reversible full-route rehearsal. Never activates a domain."""
import argparse
from pathlib import Path
import subprocess
import time

from news_domain_host import BASE, DYNAMIC, checked, atomic_write
import news_domain_host as host_ops
PROOF_PATH = "/.well-known/news-platform-cutover-proof"


def validate_plan(plan, website):
    if (plan.get("status") != "PREFLIGHT_READY" or plan.get("website_id") != website
            or plan.get("activation_enabled") is not False or plan.get("probe_path") != PROOF_PATH):
        raise ValueError("Cutover preflight is not ready")
    for field in ("current_hostname", "pending_hostname"):
        host = plan[field]
        if not host_ops.valid_host(host):
            raise ValueError("Invalid hostname")
    if plan["current_hostname"] == plan["pending_hostname"]:
        raise ValueError("Hostnames must differ")
    for field in ("current_proof", "pending_proof"):
        if not host_ops.valid_proof(plan[field]):
            raise ValueError("Invalid route identity")
    return plan


def route(website, host):
    return host_ops.full_host_route(website, host, "news-cutover-rehearsal",
                                    "news-domain-route-rehearsal", http_redirect=False)


def check_conflicts(website, host):
    probe = host_ops.restricted_probe(DYNAMIC, website, host)
    host_ops.inspect_routes(DYNAMIC, host, allowed=(probe,), run=checked)


def request(host, ip, path):
    if path == PROOF_PATH:
        return host_ops.curl(host, ip, path, proof=True, run=checked)
    return "\n" + host_ops.curl(host, ip, path, run=checked).split("\n", 1)[0]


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
    created = False
    try:
        atomic_write(filename, yaml, mode=0o644, exclusive=True, temp_dir=BASE)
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
        if created:
            host_ops.remove_exact_route(filename, yaml, missing_ok=False)
            print("REHEARSAL_ROUTE_REMOVED")
    for _ in range(5):
        if all(request(host, ip, PROOF_PATH).rsplit("\n", 1)[-1] == "404"
               for ip in ("127.0.0.1", origin)):
            print("RESTRICTED_ROUTING_RESTORED")
            return 0
        time.sleep(2)
    raise ValueError("Full route removal has not been confirmed")


def get_plan(app, website, origin):
    return validate_plan(host_ops.artisan(app, website, "platform:domain-route-preparation",
                                         "--origin-ip=" + origin, run=checked, timeout=45), website)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("website", type=int)
    modes = parser.add_mutually_exclusive_group()
    modes.add_argument("--preview", action="store_true")
    modes.add_argument("--rehearse", action="store_true")
    args = parser.parse_args()
    with host_ops.host_context(args.website, run=checked) as (app, origin):
        return rehearse(args.website, get_plan(app, args.website, origin), origin, app, args.rehearse)


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except (ValueError, KeyError, TypeError, OSError, subprocess.SubprocessError) as error:
        print("REHEARSAL_FAILED: " + str(error) if isinstance(error, ValueError)
              else "REHEARSAL_FAILED: " + type(error).__name__)
        raise SystemExit(1)
