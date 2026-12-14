"""Exercise the actual host script against an isolated fake VPS."""
import json
import os
from pathlib import Path
import subprocess
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
SOURCE = ROOT / "deploy/news-pending-domain-probe.sh"
PROOF = "a" * 64
HOST = "publisher.example.org"


class ProbeScriptTest(unittest.TestCase):
    def test_preview_apply_failure_and_remove(self):
        subprocess.run(["bash", "-n", str(SOURCE)], check=True)
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            base = root / "traefik"
            dynamic = base / "dynamic"
            dynamic.mkdir(parents=True)
            envfile = root / "origin.env"
            envfile.write_text("NEWS_ORIGIN_IPV4=8.8.8.8\n")
            script = root / "probe.sh"
            source = SOURCE.read_text()
            for old, new in {
                "/etc/dokploy/traefik": str(base),
                "/etc/news-domain-reconcile.env": str(envfile),
                "/var/lock/news-domain-reconcile.lock": str(root / "reconcile.lock"),
            }.items():
                self.assertIn(old, source)
                source = source.replace(old, new)
            script.write_text(source)
            binpath = root / "bin"
            binpath.mkdir()
            plan = json.dumps({
                "website_id": 4, "hostname": HOST, "status": "DNS_READY",
                "expected_proof": PROOF, "probe_path": "/.well-known/news-platform-domain-probe",
            })
            for name, body in {
                "docker": """#!/usr/bin/env bash
set -eu
if [[ "$1" == ps ]]; then
    echo mock-container
elif [[ "$1" == service && "$2" == ls ]]; then
    exit "${MOCK_LIST_EXIT:-0}"
elif [[ "$1" == inspect ]]; then
    printf '%s\\n' "${MOCK_LABELS:-}"
elif [[ "$*" == *platform:pending-domain-probe* ]]; then
    printf '%s\n' "$MOCK_PLAN"
elif [[ "$*" == *platform:pending-domain-tls* ]]; then
    printf '%s\n' "$*" >> "$MOCK_LOG"
else
    exit 1
fi
""",
                "ip": """#!/usr/bin/env bash
echo '2: eth0 inet 8.8.8.8/24 scope global eth0'
""",
                "curl": """#!/usr/bin/env bash
printf '%s\n%s' "$MOCK_PROOF" "$MOCK_STATUS"
""",
            }.items():
                path = binpath / name
                path.write_text(body)
                path.chmod(0o755)
            log = root / "attestations.log"
            env = dict(os.environ, PATH=str(binpath) + ":" + os.environ["PATH"],
                       MOCK_PLAN=plan, MOCK_LOG=str(log), MOCK_PROOF=PROOF, MOCK_STATUS="200")
            target = dynamic / "news-pending-probe-4.yml"

            def run(mode, **overrides):
                return subprocess.run(["bash", str(script), "4", mode],
                                      env=dict(env, **overrides), text=True, capture_output=True)

            preview = run("--preview")
            self.assertEqual(preview.returncode, 0, preview.stderr)
            self.assertIn('Host(' + chr(96) + HOST + chr(96) + ') && Path(' +
                          chr(96) + '/.well-known/news-platform-domain-probe' + chr(96) + ')',
                          preview.stdout)
            self.assertFalse(target.exists())
            self.assertFalse(log.exists())
            failed_inventory = run("--preview", MOCK_LIST_EXIT="1")
            self.assertNotEqual(failed_inventory.returncode, 0)
            conflict = run("--preview", MOCK_LABELS=HOST)
            self.assertNotEqual(conflict.returncode, 0)
            self.assertFalse(target.exists())
            success = run("--apply")
            self.assertEqual(success.returncode, 0, success.stderr)
            self.assertIn("TLS_PROBE=PASS", success.stdout)
            self.assertIn("--record=" + PROOF, log.read_text())
            self.assertTrue(target.exists())
            for overrides in ({"MOCK_STATUS": "302"}, {"MOCK_PROOF": "b" * 64}):
                log.write_text("")
                failure = run("--apply", **overrides)
                self.assertEqual(failure.returncode, 2, failure.stderr)
                self.assertNotIn("--record=", log.read_text())
                self.assertIn("--clear", log.read_text())
            removal = run("--remove")
            self.assertEqual(removal.returncode, 0, removal.stderr)
            self.assertFalse(target.exists())


if __name__ == "__main__":
    unittest.main()
