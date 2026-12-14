#!/usr/bin/env python3
"""Explicit root-only www alias routing; never modifies canonical publisher routes."""
import argparse
import subprocess

from news_domain_host import BASE, DYNAMIC, checked, atomic_write, wait_for
import news_domain_host as host_ops
WWW_PATH = "/.well-known/news-platform-www-proof"
CANONICAL_PATH = "/.well-known/news-platform-cutover-proof"


def artisan(app, website, *args):
    return host_ops.artisan(app, website, "platform:www-alias", *args, run=checked)


def valid_host(host):
    return host_ops.valid_host(host, max_length=238)


def valid_proof(proof):
    return host_ops.valid_proof(proof)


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
    return host_ops.full_host_route(website, host, "news-www-alias",
                                    "news-www-alias")


def inspect_routes(website, host, allow_owned=False):
    owned = route_file(website)
    if owned.is_symlink():
        raise ValueError("Unsafe route path")
    if owned.exists() and (not allow_owned or not owned.is_file() or owned.read_text() != route(website, host)):
        raise ValueError("Existing www route requires review")
    host_ops.inspect_routes(DYNAMIC, host, allowed=(owned,) if allow_owned else (), run=checked)


def write_route(website, host):
    path = route_file(website)
    expected = route(website, host)
    if path.is_symlink():
        raise ValueError("Unsafe route path")
    if path.exists():
        if not path.is_file() or path.read_text() != expected:
            raise ValueError("Existing route differs; review manually")
        return
    atomic_write(path, expected, mode=0o644, exclusive=True, temp_dir=BASE)


def remove_route(website, host):
    host_ops.remove_exact_route(route_file(website), route(website, host))


def curl(host, ip, path, proof=False, scheme="https"):
    return host_ops.curl(host, ip, path, proof=proof, scheme=scheme, run=checked)


def identity(host, origin, path, proof):
    return host_ops.identity(host, origin, path, proof, request=curl)


def home(host, origin, status, destination="", scheme="https"):
    return host_ops.home(host, origin, status, destination, scheme=scheme, request=curl)


def healthy(value, origin):
    canonical = value["canonical_hostname"]
    return (identity(canonical, origin, CANONICAL_PATH, value["canonical_proof"])
            and home(canonical, origin, "200"))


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
    if not home(host, origin, "404") or not all(
            host_ops.retired_http(host, ip, request=curl) for ip in ("127.0.0.1", origin)):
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
    parser.add_argument("--expected-target", help="Exact approved request, cutover or alias identity")
    args = parser.parse_args()
    with host_ops.host_context(args.website, run=checked) as (app, origin):
        value = validate_status(artisan(app, args.website), args.website)
        if args.expected_target and str(value["alias"]["alias_id"]) != args.expected_target:
            raise ValueError("Approved www alias identity changed")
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
