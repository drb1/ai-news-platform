import importlib.util
import sys
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

source = Path(__file__).resolve().parents[2] / "deploy/news-domain-route-rehearsal.py"
sys.path.insert(0, str(source.parent))
spec = importlib.util.spec_from_file_location("rehearsal", source)
worker = importlib.util.module_from_spec(spec)
spec.loader.exec_module(worker)

PLAN = {
    "website_id": 4, "status": "PREFLIGHT_READY", "activation_enabled": False,
    "current_hostname": "publisher.platform.example.com",
    "pending_hostname": "publisher.example.org",
    "current_proof": "a" * 64, "pending_proof": "b" * 64,
    "probe_path": worker.PROOF_PATH,
}


class RehearsalTest(unittest.TestCase):
    def test_validate_plan_refuses_changed_or_unready_identity(self):
        self.assertEqual(worker.validate_plan(PLAN, 4), PLAN)
        for changes in ({"website_id": 5}, {"activation_enabled": True},
                        {"pending_hostname": "bad/host"}, {"pending_proof": "x"}):
            with self.assertRaises(ValueError):
                worker.validate_plan(dict(PLAN, **changes), 4)

    def test_rehearsal_restores_restricted_route_and_preserves_existing_files(self):
        with tempfile.TemporaryDirectory() as directory:
            base = Path(directory)
            dynamic = base / "dynamic"
            dynamic.mkdir()
            file = dynamic / "news-cutover-rehearsal-4.yml"
            probe = dynamic / "news-pending-probe-4.yml"
            original = "# Managed by news-pending-domain-probe; website=4\n"
            original += 'Host(' + chr(96) + PLAN["pending_hostname"] + chr(96) + ') && Path('
            probe.write_text(original)

            def request(host, ip, path):
                if host == PLAN["current_hostname"]:
                    return PLAN["current_proof"] + "\n200"
                if path == worker.PROOF_PATH and file.exists():
                    return PLAN["pending_proof"] + "\n200"
                return "Not found\n404"

            with patch.object(worker, "BASE", base), patch.object(worker, "DYNAMIC", dynamic), \
                    patch.object(worker, "checked", return_value=""), \
                    patch.object(worker, "request", side_effect=request), \
                    patch.object(worker, "get_plan", return_value=PLAN):
                self.assertEqual(worker.rehearse(4, PLAN, "8.8.8.8", "app", False), 0)
                self.assertFalse(file.exists())
                self.assertEqual(worker.rehearse(4, PLAN, "8.8.8.8", "app", True), 0)
                self.assertFalse(file.exists())
                self.assertEqual(probe.read_text(), original)
                (dynamic / "unrelated.yml").write_text(PLAN["pending_hostname"])
                with self.assertRaises(ValueError):
                    worker.rehearse(4, PLAN, "8.8.8.8", "app", True)
                self.assertFalse(file.exists())

    def test_failed_content_check_removes_only_created_route(self):
        with tempfile.TemporaryDirectory() as directory:
            base = Path(directory)
            file = base / "news-cutover-rehearsal-4.yml"
            def request(host, ip, path):
                if host == PLAN["current_hostname"]:
                    return PLAN["current_proof"] + "\n200"
                if file.exists():
                    return PLAN["pending_proof"] + "\n200"
                return "Not found\n404"
            with patch.object(worker, "BASE", base), patch.object(worker, "DYNAMIC", base), \
                    patch.object(worker, "check_conflicts"), patch.object(worker, "request", side_effect=request):
                with self.assertRaisesRegex(ValueError, "unexpectedly serves content"):
                    worker.rehearse(4, PLAN, "8.8.8.8", "app", True)
                self.assertFalse(file.exists())


if __name__ == "__main__":
    unittest.main()
