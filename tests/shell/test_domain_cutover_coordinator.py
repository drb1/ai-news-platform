import importlib.util
import json
from pathlib import Path
import subprocess
import tempfile
import unittest
from unittest.mock import patch

source = Path(__file__).resolve().parents[2] / "deploy/news-domain-cutover.py"
spec = importlib.util.spec_from_file_location("coordinator", source)
worker = importlib.util.module_from_spec(spec)
spec.loader.exec_module(worker)

PLAN = {
    "website_id": 4, "request_id": 12, "status": "PREFLIGHT_READY", "activation_enabled": False,
    "current_hostname": "publisher.platform.example.com", "pending_hostname": "publisher.example.org",
    "current_proof": "a" * 64, "pending_proof": "b" * 64, "expected_canonical_proof": "c" * 64,
    "probe_path": worker.PROOF_PATH,
}
OLD, NEW = PLAN["current_hostname"], PLAN["pending_hostname"]


class CoordinatorTest(unittest.TestCase):
    def exercise(self, outcome):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            dynamic = root / "dynamic"
            dynamic.mkdir()
            permanent = dynamic / "news-active-domain-4.yml"
            probe = dynamic / "news-pending-probe-4.yml"
            probe.write_text("original probe")
            unrelated = dynamic / "unrelated.yml"
            unrelated.write_text("unrelated")
            state = {"phase": "pending", "uuid": None}

            def status(app, website):
                aliases = []
                host = OLD
                if state["phase"] == "active":
                    host = NEW
                    aliases = [{"hostname": OLD, "canonical_hostname": NEW, "cutover_id": state["uuid"]}]
                elif state["phase"] == "rolled_back":
                    aliases = [{"hostname": NEW, "canonical_hostname": OLD, "cutover_id": None}]
                return {"website_id": website, "active": True, "current_hostname": host,
                        "aliases": aliases, "activation_enabled": outcome != "disabled"}

            def artisan(app, website, command, *options):
                if "--activate" in options:
                    self.assertTrue(permanent.exists())
                    journal = json.loads((root / "state/4.json").read_text())
                    self.assertEqual(journal["phase"], "activation_requested")
                    state["uuid"] = next(x.split("=", 1)[1] for x in options if x.startswith("--cutover-id="))
                    self.assertEqual(journal["cutover_id"], state["uuid"])
                    if outcome == "ambiguous":
                        raise subprocess.TimeoutExpired("docker", 60)
                    state["phase"] = "active"
                    return {"status": "ACTIVATED", "website_id": website, "cutover_id": state["uuid"],
                            "current_hostname": NEW, "previous_hostname": OLD}
                self.assertIn("--rollback=" + state["uuid"], options)
                self.assertTrue(permanent.exists())
                state["phase"] = "rolled_back"
                return {"status": "ROLLED_BACK", "cutover_id": state["uuid"]}

            def identity(host, origin, expected):
                if state["phase"] == "active":
                    return host == NEW and expected == PLAN["expected_canonical_proof"]
                return (host == OLD and expected == PLAN["current_proof"]) or (
                    state["phase"] == "pending" and host == NEW and permanent.exists()
                    and expected == PLAN["pending_proof"])

            def home(host, origin, code, destination=""):
                if state["phase"] == "active":
                    if host == OLD:
                        return code == "302" and destination == "https://" + NEW + "/"
                    return code == "200" and outcome != "post_failure"
                return (host == OLD and code == "200") or (host == NEW and code == "404")

            with patch.object(worker, "BASE", root), patch.object(worker, "DYNAMIC", dynamic), \
                    patch.object(worker, "STATE_DIR", root / "state"), \
                    patch.object(worker, "check_conflicts"), patch.object(worker, "get_plan", return_value=PLAN), \
                    patch.object(worker, "status", side_effect=status), patch.object(worker, "artisan", side_effect=artisan), \
                    patch.object(worker, "identity", side_effect=identity), patch.object(worker, "home", side_effect=home), \
                    patch.object(worker, "wait_for", side_effect=lambda fn: fn()):
                self.assertEqual(worker.activate("app", 4, "8.8.8.8", PLAN, False, None), 0)
                self.assertFalse(permanent.exists())
                if outcome in ("disabled", "ambiguous"):
                    with self.assertRaises(ValueError):
                        worker.activate("app", 4, "8.8.8.8", PLAN, True, NEW)
                    self.assertEqual(permanent.exists(), outcome == "ambiguous")
                    if outcome == "ambiguous":
                        self.assertEqual(worker.load(4)["phase"], "activation_requested")
                else:
                    result = worker.activate("app", 4, "8.8.8.8", PLAN, True, NEW)
                    if outcome == "success":
                        self.assertEqual(result, 0)
                        self.assertTrue(permanent.exists())
                        self.assertEqual(worker.load(4)["phase"], "verified")
                        worker.rollback("app", 4, "8.8.8.8", PLAN, state["uuid"])
                    else:
                        self.assertEqual(result, 2)
                    self.assertFalse(permanent.exists())
                    self.assertEqual(worker.load(4)["phase"], "rolled_back")
                self.assertEqual(probe.read_text(), "original probe")
                self.assertEqual(unrelated.read_text(), "unrelated")

    def test_success_then_manual_rollback(self):
        self.exercise("success")

    def test_post_activation_failure_rolls_back(self):
        self.exercise("post_failure")

    def test_ambiguous_command_preserves_permanent_route(self):
        self.exercise("ambiguous")

    def test_disabled_activation_never_writes_route(self):
        self.exercise("disabled")

    def test_plan_and_route_are_bound_to_exact_pending_hostname(self):
        self.assertEqual(worker.validate_plan(PLAN, 4), PLAN)
        with self.assertRaises(ValueError):
            worker.validate_plan(dict(PLAN, request_id=0), 4)
        with self.assertRaises(ValueError):
            worker.validate_plan(dict(PLAN, pending_hostname="bad/host"), 4)
        yaml = worker.route(4, NEW)
        self.assertIn("news-active-domain-4", yaml)
        self.assertNotIn("news-pending-probe-4", yaml)


if __name__ == "__main__":
    unittest.main()
