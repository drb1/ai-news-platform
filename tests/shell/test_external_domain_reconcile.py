import importlib.util
import json
import sys
from pathlib import Path
import subprocess
import tempfile
import unittest
from unittest.mock import patch

source = Path(__file__).resolve().parents[2] / "deploy/news-external-domain-reconcile.py"
sys.path.insert(0, str(source.parent))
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

    def test_probe_failure_exposes_only_fixed_codes(self):
        result = subprocess.CompletedProcess([], 1, '{"status":"OWNERSHIP_TXT_MISSING","token":"secret"}', "")
        self.assertEqual(worker.probe_failure(result), "OWNERSHIP_TXT_MISSING")
        result = subprocess.CompletedProcess([], 1, '{"status":"private-value"}', "")
        self.assertEqual(worker.probe_failure(result), "PROBE_RETRY_REQUIRED")
        result = subprocess.CompletedProcess([], 2, "TLS_PROBE=PENDING_OR_FAILED; retry after checking ACME logs\n", "")
        self.assertEqual(worker.probe_failure(result), "TLS_PENDING")

    def test_customer_refresh_bypasses_long_cooldown_once_with_minimum_spacing(self):
        rows = {2: dict(row(2, "OWNERSHIP_PENDING"), refresh_requested_at=1050)}
        state = {"102": {"due": 1900, "attempted_at": 1000, "consumed_refresh": 0}}
        self.assertEqual(worker.candidates(rows, state, 1100), [])
        self.assertEqual(worker.candidates(rows, state, 1120), [2])
        state["102"] = {"due": 2020, "attempted_at": 1120, "consumed_refresh": 1050}
        self.assertEqual(worker.candidates(rows, state, 1300), [])
        rows[2]["refresh_requested_at"] = 1301
        self.assertEqual(worker.candidates(rows, state, 1300), [])
        self.assertEqual(worker.candidates(rows, state, 1301), [2])
        rows[2]["status"] = "EXPIRED"
        self.assertEqual(worker.candidates(rows, state, 1400), [])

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


    def test_approved_activation_reuses_probe_and_exact_coordinator_target(self):
        job = {"operation_key": "00000000-0000-4000-8000-000000000001",
               "website_id": 4, "action": "activate", "target_id": "15",
               "hostname": "publisher.example.org"}
        with patch.object(worker, "checked", side_effect=[json.dumps({"operation": job}), ""]) as cli, \
                patch.object(worker, "run", side_effect=[
                    subprocess.CompletedProcess([], 0, "TLS_PROBE=PASS\n", ""),
                    subprocess.CompletedProcess([], 0, "CUTOVER_VERIFIED\n", ""),
                ]) as runner:
            self.assertTrue(worker.process_approved_operation("app"))
            self.assertEqual(runner.call_args_list[0].args[0], [worker.PROBE, "4", "--apply"])
            self.assertEqual(runner.call_args_list[1].args[0], [
                "/usr/local/sbin/news-domain-cutover", "4", "--activate",
                "--confirm-host=publisher.example.org", "--expected-target=15",
            ])
            self.assertIn("--result=completed", cli.call_args_list[1].args[0])

    def test_failed_approval_does_not_retry_or_mark_success(self):
        job = {"operation_key": "00000000-0000-4000-8000-000000000001",
               "website_id": 4, "action": "activate", "target_id": "15",
               "hostname": "publisher.example.org"}
        with patch.object(worker, "checked", side_effect=[json.dumps({"operation": job}), ""]) as cli, \
                patch.object(worker, "run", return_value=subprocess.CompletedProcess([], 2, "TLS_PROBE=PENDING\n", "")) as runner:
            self.assertTrue(worker.process_approved_operation("app"))
            runner.assert_called_once()
            self.assertIn("--result=verification_failed", cli.call_args_list[1].args[0])
        with patch.object(worker, "checked", return_value=json.dumps({"operation": None})), \
                patch.object(worker, "run") as runner:
            self.assertFalse(worker.process_approved_operation("app"))
            runner.assert_not_called()
        for invalid in (dict(job, action="shell"), dict(job, hostname="x; id"), dict(job, target_id="--activate")):
            with self.assertRaises(ValueError):
                worker.validate_operation(invalid)


    def test_automatic_approval_retries_only_before_cutover_invocation(self):
        job = {"operation_key": "00000000-0000-4000-8000-000000000001",
               "website_id": 4, "action": "activate", "target_id": "15",
               "hostname": "publisher.example.org", "automatic": True}
        with patch.object(worker, "checked", side_effect=[json.dumps({"operation": job}), ""]) as cli, \
                patch.object(worker, "run", return_value=subprocess.CompletedProcess([], 2, "TLS_PROBE=PENDING\n", "")) as runner:
            self.assertTrue(worker.process_approved_operation("app"))
            runner.assert_called_once()
            self.assertIn("--result=retry_dns", cli.call_args_list[1].args[0])
        with patch.object(worker, "checked", side_effect=[json.dumps({"operation": job}), ""]) as cli, \
                patch.object(worker, "run", side_effect=[
                    subprocess.CompletedProcess([], 0, "TLS_PROBE=PASS\n", ""),
                    subprocess.CompletedProcess([], 1, "CUTOVER_FAILED\n", ""),
                ]) as runner:
            self.assertTrue(worker.process_approved_operation("app"))
            self.assertEqual(runner.call_count, 2)
            self.assertIn("--result=verification_failed", cli.call_args_list[1].args[0])


if __name__ == "__main__":
    unittest.main()
