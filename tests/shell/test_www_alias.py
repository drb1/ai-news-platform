import importlib.util
import sys
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

source = Path(__file__).resolve().parents[2] / "deploy/news-www-alias.py"
sys.path.insert(0, str(source.parent))
spec = importlib.util.spec_from_file_location("www_alias", source)
worker = importlib.util.module_from_spec(spec)
spec.loader.exec_module(worker)
CANONICAL = "publisher.example.org"
HOST = "www." + CANONICAL
VALUE = {
    "website_id": 4, "eligible": True, "activation_enabled": True,
    "canonical_hostname": CANONICAL, "canonical_proof": "a" * 64,
    "alias": {"alias_id": 15, "hostname": HOST, "state": "pending"},
}
PLAN = {
    "website_id": 4, "alias_id": 15, "status": "DNS_READY", "state": "pending",
    "hostname": HOST, "canonical_hostname": CANONICAL, "canonical_proof": "a" * 64,
    "expected_proof": "b" * 64, "probe_path": worker.WWW_PATH,
}


class WwwAliasTest(unittest.TestCase):
    def test_connect_only_activates_after_certificate_and_identity_checks(self):
        with tempfile.TemporaryDirectory() as directory:
            base = Path(directory)
            dynamic = base / "dynamic"
            dynamic.mkdir()
            target = dynamic / "news-www-alias-4.yml"
            foreign = dynamic / "news-active-domain-4.yml"
            foreign.write_text(CANONICAL)
            result = {"status": "ACTIVE", "alias_id": 15, "hostname": HOST, "canonical_hostname": CANONICAL}
            def artisan(app, website, *args):
                if not args:
                    return VALUE
                if "--plan" in args:
                    return PLAN
                self.assertIn("--activate", args)
                self.assertTrue(target.exists())
                return result
            with patch.object(worker, "BASE", base), patch.object(worker, "DYNAMIC", dynamic), \
                    patch.object(worker, "checked", return_value=""), \
                    patch.object(worker, "healthy", return_value=True), \
                    patch.object(worker, "identity", return_value=True), \
                    patch.object(worker, "home", return_value=True), \
                    patch.object(worker, "artisan", side_effect=artisan) as command, \
                    patch.object(worker, "wait_for", side_effect=lambda fn: fn()):
                self.assertEqual(worker.connect("app", 4, "8.8.8.8", VALUE, PLAN, None, False), 0)
                self.assertFalse(target.exists())
                command.assert_not_called()
                with self.assertRaises(ValueError):
                    worker.connect("app", 4, "8.8.8.8", VALUE, PLAN, CANONICAL, True)
                self.assertFalse(target.exists())
                self.assertEqual(worker.connect("app", 4, "8.8.8.8", VALUE, PLAN, HOST, True), 0)
                self.assertTrue(target.exists())
                self.assertEqual(foreign.read_text(), CANONICAL)
                self.assertIn(HOST, target.read_text())

    def test_disconnect_retains_reservation_and_release_checks_route_absence(self):
        with tempfile.TemporaryDirectory() as directory:
            base = Path(directory)
            target = base / "news-www-alias-4.yml"
            target.write_text(worker.route(4, HOST))
            disabled = dict(VALUE, alias=dict(VALUE["alias"], state="disabled"))
            def artisan(app, website, *args):
                if not args:
                    return disabled
                if "--disable" in args:
                    self.assertTrue(target.exists())
                    return {"status": "DISABLED", "alias_id": 15}
                self.assertIn("--release", args)
                self.assertFalse(target.exists())
                return {"status": "RELEASED", "alias_id": 15, "hostname": HOST}
            with patch.object(worker, "DYNAMIC", base), patch.object(worker, "checked", return_value=""), \
                    patch.object(worker, "healthy", return_value=True), patch.object(worker, "home", return_value=True), \
                    patch.object(worker, "curl", return_value="404\n"), \
                    patch.object(worker, "artisan", side_effect=artisan):
                with self.assertRaises(ValueError):
                    worker.disconnect("app", 4, "8.8.8.8", disabled, HOST, True)
                self.assertTrue(target.exists())
                self.assertEqual(worker.disconnect("app", 4, "8.8.8.8", VALUE, HOST), 0)
                self.assertFalse(target.exists())
                self.assertEqual(worker.disconnect("app", 4, "8.8.8.8", disabled, HOST, True), 0)

    def test_reject_wrong_alias_identity_and_dns_plan(self):
        self.assertEqual(worker.validate_status(VALUE, 4), VALUE)
        self.assertEqual(worker.validate_plan(PLAN, VALUE), PLAN)
        with self.assertRaises(ValueError):
            worker.validate_plan(dict(PLAN, alias_id=16), VALUE)
        with self.assertRaises(ValueError):
            worker.validate_plan(dict(PLAN, status="ORIGIN_MISMATCH"), VALUE)


if __name__ == "__main__":
    unittest.main()
