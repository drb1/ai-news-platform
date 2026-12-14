#!/usr/bin/env python3
"""Host-only reconciler. No Docker socket or Traefik config is mounted into the CMS."""
import argparse
import fcntl
import hashlib
import ipaddress
import json
import os
import re
import subprocess
import sys
import tempfile
from pathlib import Path

HOST = re.compile(r"(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\Z")
NAME = re.compile(r"[A-Za-z0-9_-]{1,180}\Z")
SERVICE = re.compile(r"[A-Za-z0-9_-]{1,180}@(file|docker|swarm)\Z")
TOKEN = re.compile(r"[0-9a-f]{48}\Z")
CONTAINER = re.compile(r"[0-9a-f]{12,64}\Z")
OUTPUT = "news-platform-custom-domains.yml"

def run(args, timeout=90):
    return subprocess.run(args, check=True, capture_output=True, text=True, timeout=timeout).stdout

def is_ip(value):
    try:
        ipaddress.ip_address(value)
        return True
    except ValueError:
        return False

def validate_manifest(raw):
    data = json.loads(raw)
    if not isinstance(data, dict) or data.get("schema") != 1 or not isinstance(data.get("domains"), list):
        raise ValueError("Invalid domain manifest")
    rows = data["domains"]
    if len(rows) > 2000:
        raise ValueError("Domain manifest exceeds reviewed capacity")
    seen = set()
    ids = set()
    for row in rows:
        if not isinstance(row, dict) or type(row.get("id")) is not int or row["id"] < 1 or row["id"] in ids:
            raise ValueError("Invalid connection ID")
        ids.add(row["id"])
        if row.get("status") not in ("waiting_tls", "active") or not isinstance(row.get("token"), str) or not TOKEN.fullmatch(row["token"]):
            raise ValueError("Invalid connection status or token")
        host = row.get("hostname")
        alias = row.get("www_host")
        if not isinstance(host, str) or host.startswith("www.") or (alias is not None and alias != "www." + host):
            raise ValueError("Invalid canonical/alias pair")
        for value in [host] + ([alias] if alias is not None else []):
            if not isinstance(value, str) or len(value) > 253 or not HOST.fullmatch(value) or is_ip(value) or value in seen:
                raise ValueError("Invalid or duplicate hostname")
            seen.add(value)
    return rows

def configuration(rows, service, resolver, http, https):
    routers = {}
    for row in rows:
        for host in [row["hostname"]] + ([row["www_host"]] if row["www_host"] else []):
            key = "np-custom-" + hashlib.sha256(host.encode("ascii")).hexdigest()[:24]
            base = {"rule": "Host(\x60" + host + "\x60)", "service": service}
            routers[key + "-http"] = dict(base, entryPoints=[http], middlewares=["np-custom-force-https"])
            routers[key + "-https"] = dict(base, entryPoints=[https], tls={"certResolver": resolver})
    return {"http": {"routers": routers, "middlewares": {"np-custom-force-https": {"redirectScheme": {"scheme": "https", "permanent": True}}}}}

def check_manual_conflicts(directory, rows):
    # Refuse overlapping literal host references in other file-provider rules.
    # This conservative check does not attempt to interpret arbitrary HostRegexp.
    hosts = [h for row in rows for h in (row["hostname"], row["www_host"]) if h]
    for path in directory.rglob("*"):
        if not path.is_file() or path.name == OUTPUT or path.suffix not in (".yml", ".yaml", ".toml"):
            continue
        body = path.read_text()
        for host in hosts:
            if re.search(r"(?<![a-z0-9.-])" + re.escape(host) + r"(?![a-z0-9.-])", body, re.IGNORECASE):
                raise RuntimeError("A hostname is referenced in another dynamic routing file")

def write_atomic(directory, data):
    path = directory / OUTPUT
    # JSON flow syntax is valid YAML; only this dedicated file is ever changed.
    body = json.dumps(data, sort_keys=True, indent=2) + "\n"
    if path.exists() and path.read_text() == body:
        return
    fd, temp = tempfile.mkstemp(prefix=".np-custom-", suffix=".tmp", dir=directory)
    try:
        with os.fdopen(fd, "w") as out:
            os.fchmod(out.fileno(), 0o644)
            out.write(body)
            out.flush()
            os.fsync(out.fileno())
        os.replace(temp, path)
    finally:
        if os.path.exists(temp):
            os.unlink(temp)

def probe(row, host):
    # Force the exact hostname/SNI to the local Traefik listener. Never follow
    # redirects, disable TLS verification, use proxy env, or accept arbitrary URLs.
    url = "https://" + host + "/.well-known/news-platform-domain/" + row["token"]
    try:
        value = run(["curl", "--disable", "--noproxy", "*", "--proto", "=https",
                     "--resolve", host + ":443:127.0.0.1", "--connect-timeout", "3",
                     "--max-time", "6", "--max-filesize", "1024", "--fail", "--silent",
                     "--show-error", url], timeout=9)
        return value == "news-platform-domain:" + str(row["id"]) + ":" + row["token"]
    except (subprocess.SubprocessError, OSError):
        return False

def main():
    p = argparse.ArgumentParser()
    p.add_argument("--app-filter", required=True)
    p.add_argument("--service", required=True)
    p.add_argument("--resolver", required=True)
    p.add_argument("--http-entrypoint", default="web")
    p.add_argument("--https-entrypoint", default="websecure")
    p.add_argument("--directory", default="/etc/dokploy/traefik/dynamic")
    p.add_argument("--dry-run", action="store_true")
    args = p.parse_args()
    if not all(NAME.fullmatch(v) for v in [args.app_filter, args.resolver, args.http_entrypoint, args.https_entrypoint]) or not SERVICE.fullmatch(args.service):
        p.error("Use reviewed literal container filter, service, resolver and entrypoint names")
    directory = Path(args.directory)
    if not directory.is_dir():
        p.error("Traefik dynamic directory not found")
    with open("/run/lock/news-platform-custom-domains.lock", "w") as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            return
        ids = run(["docker", "ps", "--filter", "name=" + args.app_filter,
                   "--filter", "status=running", "--format", "{{.ID}}"]).splitlines()
        if len(ids) != 1 or not CONTAINER.fullmatch(ids[0]):
            raise RuntimeError("Exactly one running application container required; retain existing routing")
        cli = ["docker", "exec", "-u", "www-data", ids[0], "php", "artisan"]
        rows = validate_manifest(run(cli + ["platform:custom-domains-manifest", "--no-ansi"], timeout=180))
        check_manual_conflicts(directory, rows)
        data = configuration(rows, args.service, args.resolver, args.http_entrypoint, args.https_entrypoint)
        print("Validated %d domain connections, %d routers" % (len(rows), len(data["http"]["routers"])))
        if args.dry_run:
            return
        write_atomic(directory, data)
        for row in rows:
            if row["status"] != "waiting_tls":
                continue
            hosts = [row["hostname"]] + ([row["www_host"]] if row["www_host"] else [])
            if all(probe(row, host) for host in hosts):
                try:
                    run(cli + ["platform:custom-domains-promote", str(row["id"]), "--token=" + row["token"], "--no-ansi"])
                    print("Activated " + row["hostname"])
                except (subprocess.SubprocessError, OSError):
                    print("Promotion deferred for " + row["hostname"], file=sys.stderr)

if __name__ == "__main__":
    try:
        main()
    except (ValueError, RuntimeError, subprocess.SubprocessError, OSError) as exc:
        # Do not print subprocess stderr or command lines containing tokens.
        print("Custom-domain reconciliation failed (" + type(exc).__name__ + "); inspect configuration. No replacement on manifest failure.", file=sys.stderr)
        sys.exit(1)
