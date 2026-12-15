#!/usr/bin/env python3
"""Root-only central host maintenance. Trust the operator-configured Git release source, never container code."""
import argparse
import fcntl
import hashlib
import json
import os
from pathlib import Path
import subprocess
import tempfile
import time

SERVICE = "news-platform-news-platform-lkjt1j"
DNS = ["1.1.1.1", "8.8.8.8"]
REPO = Path("/var/lib/news-host-maintenance/repository.git")
STATE = Path("/var/lib/news-host-maintenance")
DEST = Path("/usr/local/sbin")
FILES = {
    "news_domain_host.py": ("news_domain_host.py", 0o644),
    "news-domain-route-rehearsal.py": ("news-domain-route-rehearsal", 0o750),
    "news-domain-cutover.py": ("news-domain-cutover", 0o750),
    "news-www-alias.py": ("news-www-alias", 0o750),
    "news-pending-domain-probe.sh": ("news-pending-domain-probe", 0o750),
    "news-external-domain-reconcile.py": ("news-external-domain-reconcile", 0o750),
}
ORIGIN = "git@github.com:drb1/ai-news-platform.git"
REF = "refs/heads/staging"
COOLDOWN = 900


def checked(args, timeout=45):
    result = subprocess.run(args, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                            timeout=timeout, check=False)
    if result.returncode:
        raise RuntimeError("Command failed: " + args[0])
    return result.stdout


def safe_root_path(path, directory=False):
    info = path.lstat()
    if path.is_symlink() or info.st_uid != 0 or info.st_mode & 0o022:
        raise RuntimeError("Unsafe root-owned maintenance path")
    if not (path.is_dir() if directory else path.is_file()):
        raise RuntimeError("Unexpected maintenance path type")


def dns_args(current):
    if set(current) == set(DNS):
        return []
    # Preserve non-nameserver DNS options and service discovery.
    return [item for address in current if address not in DNS for item in ("--dns-rm", address)] + [
        item for address in DNS if address not in current for item in ("--dns-add", address)]


def service():
    data = json.loads(checked(["docker", "service", "inspect", SERVICE]))
    if len(data) != 1 or data[0]["Spec"]["Name"] != SERVICE:
        raise RuntimeError("Exact application service required")
    return data[0]


def app_container():
    ids = checked(["docker", "ps", "--filter", "label=com.docker.swarm.service.name=" + SERVICE,
                   "--format", "{{.ID}}"]).decode().splitlines()
    if len(ids) != 1:
        raise RuntimeError("One running application task required")
    health = checked(["docker", "inspect", ids[0], "--format",
                      "{{if .State.Health}}{{.State.Health.Status}}{{else}}unknown{{end}}"]).decode().strip()
    if health != "healthy":
        raise RuntimeError("Application task is not healthy")
    return ids[0]


def atomic_file(path, data, mode):
    fd, temp = tempfile.mkstemp(prefix=".news-maintenance-", dir=path.parent)
    try:
        with os.fdopen(fd, "wb") as out:
            out.write(data)
            out.flush()
            os.fchmod(out.fileno(), mode)
            os.fsync(out.fileno())
        os.replace(temp, path)
    finally:
        Path(temp).unlink(missing_ok=True)


def dns_reconcile(spec, apply):
    current = spec["Spec"]["TaskTemplate"]["ContainerSpec"].get("DNSConfig", {}).get("Nameservers", []) or []
    if not isinstance(current, list) or not all(isinstance(x, str) for x in current):
        raise RuntimeError("Invalid DNS configuration")
    args = dns_args(current)
    if not args:
        print("DNS=COMPLIANT")
        return False
    print("DNS=DRIFT")
    if not apply:
        return True
    stamp = STATE / "last-dns-update"
    if stamp.exists():
        safe_root_path(stamp)
        if time.time() - int(stamp.read_text()) < COOLDOWN:
            print("DNS=COOLDOWN")
            return True
    atomic_file(stamp, str(int(time.time())).encode(), 0o600)
    checked(["docker", "service", "update", "--detach=false", *args, SERVICE], 180)
    latest = service()["Spec"]["TaskTemplate"]["ContainerSpec"].get("DNSConfig", {}).get("Nameservers", [])
    if set(latest or []) != set(DNS):
        raise RuntimeError("DNS update not confirmed")
    print("DNS=UPDATED")
    return True


def trusted_release():
    safe_root_path(REPO, True)
    git = ["git", "--git-dir=" + str(REPO)]
    remote = checked(git + ["remote", "get-url", "origin"]).decode().strip()
    if remote != ORIGIN:
        raise RuntimeError("Unexpected trusted release origin")
    # SSH host key and read-only deploy credential are provisioned by the operator.
    checked(git + ["fetch", "--no-tags", "origin", REF], 60)
    commit = checked(git + ["rev-parse", "FETCH_HEAD^{commit}"]).decode().strip()
    return commit, {name: checked(git + ["show", commit + ":deploy/" + name]) for name in FILES}


def matching_release(app, sources):
    # The container is only compared against trusted Git bytes; it never supplies executable code.
    for name, content in sources.items():
        actual = checked(["docker", "exec", app, "cat", "/var/www/html/deploy/" + name])
        if hashlib.sha256(actual).digest() != hashlib.sha256(content).digest():
            return False
    return True


def install_release(sources, apply):
    changes = {}
    for name, (target, mode) in FILES.items():
        path = DEST / target
        safe_root_path(path)
        old = path.read_bytes()
        if old != sources[name] or (path.stat().st_mode & 0o777) != mode:
            changes[name] = (path, old, path.stat().st_mode & 0o777)
    if not changes:
        print("HOST_UTILITIES=COMPLIANT")
        return
    with tempfile.TemporaryDirectory(dir=STATE) as directory:
        root = Path(directory)
        for name, content in sources.items():
            path = root / name
            path.write_bytes(content)
            checked(["bash", "-n", str(path)] if name.endswith(".sh")
                    else ["python3", "-m", "py_compile", str(path)])
        print("HOST_UTILITIES=UPDATE_AVAILABLE")
        if not apply:
            return
        backup = Path(tempfile.mkdtemp(prefix="backup-", dir=STATE))
        for name, (path, old, mode) in changes.items():
            atomic_file(backup / path.name, old, mode)
        installed = []
        try:
            for name, (path, old, mode) in changes.items():
                atomic_file(path, sources[name], FILES[name][1])
                installed.append(name)
        except Exception:
            for name in reversed(installed):
                path, old, mode = changes[name]
                atomic_file(path, old, mode)
            raise
        print("HOST_UTILITIES=UPDATED")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--apply", action="store_true")
    args = parser.parse_args()
    if os.geteuid() != 0:
        raise RuntimeError("Root required")
    os.umask(0o077)
    safe_root_path(STATE, True)
    # Same lock order as existing domain worker; never race a cutover.
    with open("/var/lock/news-external-domain-reconcile.lock", "a") as outer, \
            open("/var/lock/news-domain-reconcile.lock", "a") as inner:
        try:
            fcntl.flock(outer, fcntl.LOCK_EX | fcntl.LOCK_NB)
            fcntl.flock(inner, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            print("HOST_MAINTENANCE=BUSY")
            return 0
        spec = service()
        if spec.get("UpdateStatus", {}).get("State") not in (None, "", "completed"):
            print("HOST_MAINTENANCE=DEPLOYMENT_IN_PROGRESS")
            return 0
        app = app_container()
        if dns_reconcile(spec, args.apply):
            return 0
        commit, sources = trusted_release()
        if not matching_release(app, sources):
            print("HOST_UTILITIES=WAITING_FOR_MATCHING_DEPLOYMENT")
            return 0
        install_release(sources, args.apply)
        print("TRUSTED_RELEASE=" + commit)
    return 0


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except (RuntimeError, ValueError, KeyError, TypeError, OSError, subprocess.SubprocessError) as error:
        print("HOST_MAINTENANCE_FAILED: " + type(error).__name__)
        raise SystemExit(1)
