import importlib.util
from pathlib import Path
import subprocess
import tempfile
import unittest
from unittest.mock import patch

source = Path(__file__).resolve().parents[2] / "deploy/news-external-domain-reconcile.py"
spec = importlib.util.spec_from_file_location("worker", source)
worker = importlib.util.module_from_spec(spec)
spec.loader.exec_module(worker)


def row(site, status="ELIGIBLE"):
    return {"website_id": site, "request_id": site + 100, "hostname": f"site{site}.example.org", "status": status}


class ReconcileTest(unittest.TestCase):
    def test_bounded_fair_selection_and_persistent_cooldown(self):
        rows = {i: row(i) for i in range(1, 7)}
        rows[1]["status"] = "EXPIRED"
        rows[2]["status"] = "OWNERSHIP_PENDING"
        self.assertEqual(worker.candidates(rows, {"103": {"due": 200}}, 100), [2, 4, 5])
        self.assertEqual(worker.candidates(rows, {"102": {"due": 200}, "104": {"due": 200},
                                                  "105": {"due": 200}}, 100), [3, 6])

    def test_cleanup_only_recognizes_owned_obsolete_probe_files(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            for site in range(1, 5):
                (root / f"news-pending-probe-{site}.yml").write_text(
                    f"# Managed by news-pending-domain-probe; website={site}\n")
            (root / "news-pending-probe-5.yml").write_text("unowned\n")
            (root / "news-auto-site.yml").write_text("# unrelated\n")
            (root / "news-pending-probe-6.yml").symlink_to(root / "news-pending-probe-1.yml")
            rows = {1: row(1), 2: row(2, "EXPIRED"), 3: row(3, "OWNERSHIP_PENDING")}
            self.assertEqual(worker.obsolete_routes(rows, root), [2, 4])

    def test_attempt_requires_success_and_matching_marker(self):
        with patch.object(worker, "run", return_value=subprocess.CompletedProcess([], 0, "TLS_PROBE=PASS\n", "")):
            self.assertEqual(worker.attempt("app", row(2)), ("TLS_READY", 300))
        with patch.object(worker, "run", return_value=subprocess.CompletedProcess([], 0, "other output\n", "")):
            self.assertEqual(worker.attempt("app", row(2)), ("PROBE_RETRY_REQUIRED", 900))
        with patch.object(worker, "run", return_value=subprocess.CompletedProcess([], 1, "", "")) as runner:
            self.assertEqual(worker.attempt("app", row(2, "OWNERSHIP_PENDING")), ("OWNERSHIP_PENDING", 900))
            self.assertEqual(runner.call_count, 1)
        with patch.object(worker, "run", return_value=subprocess.CompletedProcess([], 0, "", "")), \
                patch.object(worker, "inventory", return_value={}):
            self.assertEqual(worker.attempt("app", row(2, "OWNERSHIP_PENDING")), ("REQUEST_CHANGED", 900))


if __name__ == "__main__":
    unittest.main()
