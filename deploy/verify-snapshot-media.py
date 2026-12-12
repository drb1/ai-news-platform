#!/usr/bin/env python3
"""Read-only validation of the media tar against the exact PostgreSQL dump snapshot."""
import json
import sys
import tarfile


def safe_path(path):
    if not isinstance(path, str) or not path or "\\" in path:
        raise ValueError("Invalid stored media path")
    if any(part in ("", ".", "..") for part in path.split("/")):
        raise ValueError("Unsafe stored media path")
    return path


def verify(manifest, archive):
    required = set()
    inline = None
    with open(manifest, encoding="utf-8") as source:
        for line in source:
            row = json.loads(line)
            if set(row) == {"path"}:
                required.add("private/" + safe_path(row["path"]))
            elif set(row) == {"broken_inline"} and inline is None:
                inline = row["broken_inline"]
            else:
                raise ValueError("Invalid snapshot reference inventory")
    if inline != 0:
        raise ValueError("Missing or cross-tenant inline media references")
    members = {}
    duplicates = set()
    with tarfile.open(archive, "r:") as tar:
        for member in tar:
            name = safe_path(member.name.rstrip("/"))
            if name in members and not (member.isdir() and members[name].isdir()):
                duplicates.add(name)
            members[name] = member
    for root in ("private", "public"):
        if root not in members or not members[root].isdir():
            raise ValueError("Missing media archive directory")
    for path in required:
        parts = path.split("/")
        for index in range(1, len(parts)):
            parent = "/".join(parts[:index])
            if parent in duplicates or (parent in members and not members[parent].isdir()):
                raise ValueError("Unsafe media archive ancestor")
        target = path
        seen = set()
        while True:
            entry = members.get(target)
            if entry is None or target in duplicates or target in seen:
                raise ValueError("Missing or ambiguous snapshot media reference")
            seen.add(target)
            if entry.islnk():
                target = safe_path(entry.linkname)
                if not target.startswith("private/"):
                    raise ValueError("Unsafe archive hard link")
                continue
            if not entry.isfile() or entry.size <= 0:
                raise ValueError("Invalid snapshot media reference")
            break
    print(f"PASS: {len(required)} snapshot media references and inline tenant boundaries verified.")


if __name__ == "__main__":
    if len(sys.argv) != 3:
        sys.exit("Usage: verify-snapshot-media.py MANIFEST MEDIA_TAR")
    try:
        verify(sys.argv[1], sys.argv[2])
    except (OSError, ValueError, tarfile.TarError):
        sys.exit("Snapshot media verification failed. No new recovery copy will be promoted.")
