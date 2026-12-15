import importlib.util
from pathlib import Path
import unittest
from unittest.mock import patch

source = Path(__file__).resolve().parents[2] / "deploy/news-host-maintenance.py"
spec = importlib.util.spec_from_file_location("maintenance", source)
maintenance = importlib.util.module_from_spec(spec)
spec.loader.exec_module(maintenance)


class MaintenanceTest(unittest.TestCase):
    def test_dns_drift_only_changes_nameservers(self):
        self.assertEqual(maintenance.dns_args(["1.1.1.1", "8.8.8.8"]), [])
        self.assertEqual(maintenance.dns_args(["8.8.8.8", "1.1.1.1"]), [])
        self.assertEqual(maintenance.dns_args(["1.1.1.1", "195.179.224.53"]),
                         ["--dns-rm", "195.179.224.53", "--dns-add", "8.8.8.8"])
        self.assertEqual(maintenance.dns_args([]),
                         ["--dns-add", "1.1.1.1", "--dns-add", "8.8.8.8"])

    def test_container_bytes_are_only_compared_with_trusted_sources(self):
        with patch.object(maintenance, "checked", return_value=b"trusted") as run:
            self.assertTrue(maintenance.matching_release("app", {"a.py": b"trusted"}))
            self.assertEqual(run.call_args.args[0],
                             ["docker", "exec", "app", "cat", "/var/www/html/deploy/a.py"])
        with patch.object(maintenance, "checked", return_value=b"tampered"):
            self.assertFalse(maintenance.matching_release("app", {"a.py": b"trusted"}))


if __name__ == "__main__":
    unittest.main()
