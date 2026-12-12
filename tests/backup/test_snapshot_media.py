import importlib.util
import io
import json
import pathlib
import re
import tarfile
import tempfile
import unittest


ROOT = pathlib.Path(__file__).resolve().parents[2]
SPEC = importlib.util.spec_from_file_location(
    "verify_snapshot_media", ROOT / "deploy/verify-snapshot-media.py"
)
MODULE = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(MODULE)


class OnlineBackupTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = pathlib.Path(self.temp.name)
        self.manifest = self.root / "refs.jsonl"
        self.archive = self.root / "media.tar"

    def write_manifest(self, paths=(), broken=0):
        rows = [{"path": path} for path in paths] + [{"broken_inline": broken}]
        self.manifest.write_text(
            "".join(json.dumps(row) + "\n" for row in rows), encoding="utf-8"
        )

    def write_archive(self, files=(), hardlinks=(), symlinks=()):
        with tarfile.open(self.archive, "w") as tar:
            for root in ("private", "public"):
                member = tarfile.TarInfo(root)
                member.type = tarfile.DIRTYPE
                tar.addfile(member)
            for path, data in files:
                member = tarfile.TarInfo(path)
                member.size = len(data)
                tar.addfile(member, io.BytesIO(data))
            for path, target, kind in (
                [(p, t, tarfile.LNKTYPE) for p, t in hardlinks]
                + [(p, t, tarfile.SYMTYPE) for p, t in symlinks]
            ):
                member = tarfile.TarInfo(path)
                member.type = kind
                member.linkname = target
                tar.addfile(member)

    def test_local_and_remote_snapshot_media_present(self):
        self.write_manifest(["sites/1/old.jpg", "sites/1/objects/images/new.jpg"])
        self.write_archive([
            ("private/sites/1/old.jpg", b"original"),
            ("private/sites/1/objects/images/new.jpg", b"remote"),
        ])
        MODULE.verify(self.manifest, self.archive)

    def test_hard_link_to_regular_original_is_accepted(self):
        self.write_manifest(["sites/1/old.jpg"])
        self.write_archive(
            [("private/sites/1/original.jpg", b"original")],
            [("private/sites/1/old.jpg", "private/sites/1/original.jpg")],
        )
        MODULE.verify(self.manifest, self.archive)

    def test_missing_empty_duplicate_or_symlinked_original_fails(self):
        path = "private/sites/1/old.jpg"
        self.write_manifest(["sites/1/old.jpg"])
        cases = [
            ([], [], []),
            ([(path, b"")], [], []),
            ([(path, b"a"), (path, b"b")], [], []),
            ([], [], [(path, "/tmp/other")]),
            ([(path, b"a")], [], [("private/sites/1", "/tmp/other")]),
        ]
        for files, links, symlinks in cases:
            with self.subTest(files=files, links=links, symlinks=symlinks):
                self.write_archive(files, links, symlinks)
                with self.assertRaises(ValueError):
                    MODULE.verify(self.manifest, self.archive)

    def test_invalid_references_fail_closed(self):
        self.write_archive()
        for paths, broken in [(["../outside"], 0), ([], 1)]:
            with self.subTest(paths=paths, broken=broken):
                self.write_manifest(paths, broken)
                with self.assertRaises(ValueError):
                    MODULE.verify(self.manifest, self.archive)

    def test_routine_scripts_do_not_pause_services(self):
        for filename in (
            "backup.sh", "backup-snapshot.sh", "backup-replication.sh",
            "replicate-backup.sh", "backup-and-verify.sh",
        ):
            script = (ROOT / "deploy" / filename).read_text()
            self.assertIsNone(
                re.search(r"artisan\s+(?:down|up)\b|supervisorctl\s+(?:stop|start|restart)\b", script),
                filename,
            )
        snapshot = (ROOT / "deploy/backup-snapshot.sh").read_text()
        self.assertIn("pg_export_snapshot()", snapshot)
        self.assertIn('--snapshot="$2"', snapshot)
        self.assertIn("SET TRANSACTION SNAPSHOT :'snapshot'", snapshot)


if __name__ == "__main__":
    unittest.main()
