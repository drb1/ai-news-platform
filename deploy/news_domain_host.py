"""Shared host-side routing primitives. No publisher lifecycle decisions here."""
from contextlib import contextmanager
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
ORIGIN_CONFIG = Path("/etc/news-domain-reconcile.env")
ROUTING_LOCK = Path("/var/lock/news-domain-reconcile.lock")
HOST_PATTERN = r"(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*"
PROOF_PATTERN = r"[a-f0-9]{64}"


def checked(args, timeout=30):
    return subprocess.run(args, check=True, capture_output=True, text=True, timeout=timeout).stdout


def valid_host(host, max_length=253):
    return isinstance(host, str) and len(host) <= max_length and bool(re.fullmatch(HOST_PATTERN, host))


def valid_proof(proof):
    return isinstance(proof, str) and bool(re.fullmatch(PROOF_PATTERN, proof))


@contextmanager
def host_context(website, run=checked):
    if os.geteuid() != 0 or type(website) is not int or not 0 < website < 10**18:
        raise ValueError("Root and valid website ID required")
    os.umask(0o077)
    with ROUTING_LOCK.open("a") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        origins = [line.split("=", 1)[1] for line in ORIGIN_CONFIG.read_text().splitlines()
                   if line.startswith("NEWS_ORIGIN_IPV4=")]
        if len(origins) != 1 or not ipaddress.IPv4Address(origins[0]).is_global:
            raise ValueError("Exactly one verified public origin IPv4 required")
        origin = origins[0]
        addresses = run(["ip", "-4", "-o", "addr", "show", "scope", "global"]).splitlines()
        if not any(len(line.split()) > 3 and line.split()[3].split("/")[0] == origin for line in addresses):
            raise ValueError("Origin is not assigned locally")
        apps = run(["docker", "ps", "--filter", f"name={APP_SERVICE}", "--format", "{{.ID}}"]).splitlines()
        if not apps:
            raise ValueError("Application unavailable")
        yield apps[0], origin


def artisan(app, website, command, *options, run=checked, timeout=60):
    return json.loads(run(["docker", "exec", app, "php", "artisan", command,
                           str(website), "--no-ansi", *options], timeout))


def full_host_route(website, host, key_prefix, owner, http_redirect=True):
    if type(website) is not int or not 0 < website < 10**18 or not valid_host(host):
        raise ValueError("Invalid route identity")
    key = f"{key_prefix}-{website}"
    text = f"""# Managed by {owner}; website={website}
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
"""
    if http_redirect:
        text += f"""    {key}-http:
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
"""
    return text + f"""  services:
    {key}:
      loadBalancer:
        passHostHeader: true
        servers:
          - url: "http://{APP_SERVICE}:80"
"""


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


def remove_exact_route(path, expected, missing_ok=True):
    if path.is_symlink():
        raise ValueError("Unsafe route path")
    if not path.exists():
        if missing_ok:
            return False
        raise ValueError("Owned route disappeared; operator review required")
    if not path.is_file() or path.read_text() != expected:
        raise ValueError("Route changed; operator review required")
    path.unlink()
    return True


def restricted_probe(directory, website, host):
    path = directory / f"news-pending-probe-{website}.yml"
    if path.is_symlink() or not path.is_file():
        raise ValueError("Existing restricted probe route required")
    text = path.read_text()
    if (not text.startswith(f"# Managed by news-pending-domain-probe; website={website}\n")
            or f'Host({chr(96)}{host}{chr(96)}) && Path(' not in text):
        raise ValueError("Restricted probe does not match the pending hostname")
    return path


def inspect_routes(directory, host, allowed=(), run=checked):
    if not valid_host(host):
        raise ValueError("Invalid hostname")
    allowed = set(allowed)
    if directory.is_symlink() or not directory.is_dir():
        raise ValueError("Routing directory unavailable or unsafe")
    # Literal host references only: this is not a complete wildcard-rule analyser.
    for path in directory.rglob("*"):
        if path.is_symlink():
            raise ValueError("Routing symlink requires review")
        if path in allowed or not path.is_file() or path.suffix.lower() not in {".yml", ".yaml", ".toml"}:
            continue
        if host in path.read_text().lower():
            raise ValueError("Hostname still referenced by routing configuration")
    for service in run(["docker", "service", "ls", "--format", "{{.ID}}"]).splitlines():
        labels = run(["docker", "service", "inspect", service, "--format",
                      "{{json .Spec.Labels}} {{json .Spec.TaskTemplate.ContainerSpec.Labels}}"])
        if host in labels.lower():
            raise ValueError("Hostname still referenced by service routing configuration")
    for container in run(["docker", "ps", "--format", "{{.ID}}"]).splitlines():
        labels = run(["docker", "inspect", container, "--format", "{{json .Config.Labels}}"])
        if host in labels.lower():
            raise ValueError("Hostname still referenced by container routing configuration")


def curl(host, ip, path, proof=False, scheme="https", run=checked):
    if not valid_host(host) or scheme not in {"http", "https"} or not path.startswith("/"):
        raise ValueError("Invalid probe target")
    ipaddress.IPv4Address(ip)
    port = 443 if scheme == "https" else 80
    args = ["curl", "--disable", "--proto", "=" + scheme, "--silent", "--show-error",
            "--noproxy", "*", "--max-time", "8", "--resolve", f"{host}:{port}:{ip}"]
    if proof:
        args += ["--max-filesize", "1024", "--write-out", "\n%{http_code}"]
    else:
        args += ["--output", "/dev/null", "--write-out", "%{http_code}\n%{redirect_url}"]
    return run(args + [f"{scheme}://{host}{path}"], 10)


def identity(host, origin, path, proof, request=curl):
    return all(request(host, ip, path, True) == proof + "\n200" for ip in ("127.0.0.1", origin))


def home(host, origin, status, destination="", scheme="https", request=curl):
    return all(request(host, ip, "/", scheme=scheme) == status + "\n" + destination
               for ip in ("127.0.0.1", origin))


def retired_http(host, ip, request=curl):
    """Allow a global same-host HTTPS redirect only after a separate HTTPS 404 check."""
    response = request(host, ip, "/", scheme="http")
    return response == "404\n" or response in {
        status + "\nhttps://" + host + "/" for status in ("301", "302", "307", "308")
    }


def wait_for(check, attempts=5):
    for _ in range(attempts):
        try:
            if check():
                return True
        except subprocess.SubprocessError:
            pass
        time.sleep(2)
    return False
