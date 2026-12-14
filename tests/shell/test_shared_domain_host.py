"""Regression tests for shared primitives and byte-compatible deployed route YAML."""
import importlib.util
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch

DEPLOY = Path(__file__).resolve().parents[2] / "deploy"
sys.path.insert(0, str(DEPLOY))
import news_domain_host as host

# Snapshots captured from the previous staging implementations. Exact route
# equality matters: rollback and cleanup intentionally refuse changed YAML.
ROUTES = [
    [
        "news-domain-route-rehearsal.py",
        "publisher.example.org",
        "# Managed by news-domain-route-rehearsal; website=4\nhttp:\n  routers:\n    news-cutover-rehearsal-4:\n      rule: \"Host(`publisher.example.org`)\"\n      entryPoints:\n        - websecure\n      service: news-cutover-rehearsal-4\n      tls:\n        certResolver: letsencrypt\n        domains:\n          - main: \"publisher.example.org\"\n  services:\n    news-cutover-rehearsal-4:\n      loadBalancer:\n        passHostHeader: true\n        servers:\n          - url: \"http://news-platform-news-platform-lkjt1j:80\"\n"
    ],
    [
        "news-domain-cutover.py",
        "publisher.example.org",
        "# Managed by news-domain-cutover; website=4\nhttp:\n  routers:\n    news-active-domain-4:\n      rule: \"Host(`publisher.example.org`)\"\n      entryPoints:\n        - websecure\n      service: news-active-domain-4\n      tls:\n        certResolver: letsencrypt\n        domains:\n          - main: \"publisher.example.org\"\n    news-active-domain-4-http:\n      rule: \"Host(`publisher.example.org`)\"\n      entryPoints:\n        - web\n      service: news-active-domain-4\n      middlewares:\n        - news-active-domain-4-https\n  middlewares:\n    news-active-domain-4-https:\n      redirectScheme:\n        scheme: https\n        permanent: false\n  services:\n    news-active-domain-4:\n      loadBalancer:\n        passHostHeader: true\n        servers:\n          - url: \"http://news-platform-news-platform-lkjt1j:80\"\n"
    ],
    [
        "news-www-alias.py",
        "www.publisher.example.org",
        "# Managed by news-www-alias; website=4\nhttp:\n  routers:\n    news-www-alias-4:\n      rule: \"Host(`www.publisher.example.org`)\"\n      entryPoints:\n        - websecure\n      service: news-www-alias-4\n      tls:\n        certResolver: letsencrypt\n        domains:\n          - main: \"www.publisher.example.org\"\n    news-www-alias-4-http:\n      rule: \"Host(`www.publisher.example.org`)\"\n      entryPoints:\n        - web\n      service: news-www-alias-4\n      middlewares:\n        - news-www-alias-4-https\n  middlewares:\n    news-www-alias-4-https:\n      redirectScheme:\n        scheme: https\n        permanent: false\n  services:\n    news-www-alias-4:\n      loadBalancer:\n        passHostHeader: true\n        servers:\n          - url: \"http://news-platform-news-platform-lkjt1j:80\"\n"
    ]
]


class SharedHostTest(unittest.TestCase):
    def test_previous_route_bytes_unchanged(self):
        for filename, hostname, expected in ROUTES:
            spec = importlib.util.spec_from_file_location("worker", DEPLOY / filename)
            worker = importlib.util.module_from_spec(spec)
            spec.loader.exec_module(worker)
            self.assertEqual(worker.route(4, hostname), expected, filename)

    def test_https_probe_is_pinned_and_never_follows_redirects_or_ignores_tls(self):
        calls = []
        def run(args, timeout):
            calls.append(args)
            return "a" * 64 + "\n200"
        self.assertEqual(host.curl("publisher.example.org", "8.8.8.8", "/proof",
                                   proof=True, run=run), "a" * 64 + "\n200")
        args = calls[0]
        self.assertIn("publisher.example.org:443:8.8.8.8", args)
        self.assertIn("=https", args)
        self.assertIn("--max-filesize", args)
        self.assertNotIn("-k", args)
        self.assertNotIn("--insecure", args)
        self.assertNotIn("--location", args)
        with self.assertRaises(ValueError):
            host.curl("bad/host", "8.8.8.8", "/", run=run)

    def test_conflicts_include_nested_files_and_container_labels(self):
        with tempfile.TemporaryDirectory() as directory:
            base = Path(directory)
            nested = base / "nested"
            nested.mkdir()
            path = nested / "route.yml"
            path.write_text("publisher.example.org")
            with self.assertRaisesRegex(ValueError, "still referenced"):
                host.inspect_routes(base, "publisher.example.org", run=lambda args: "")
            host.inspect_routes(base, "publisher.example.org", allowed=(path,), run=lambda args: "")
            path.unlink()
            def run(args):
                if args[:2] == ["docker", "ps"]:
                    return "container-id"
                if args[:2] == ["docker", "inspect"]:
                    return '{"rule":"publisher.example.org"}'
                return ""
            with self.assertRaisesRegex(ValueError, "container routing"):
                host.inspect_routes(base, "publisher.example.org", run=run)
            with self.assertRaises(subprocess.CalledProcessError):
                host.inspect_routes(base, "publisher.example.org",
                                    run=lambda args: (_ for _ in ()).throw(subprocess.CalledProcessError(1, args)))

    def test_exclusive_write_and_exact_removal(self):
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / "route.yml"
            host.atomic_write(path, "original", mode=0o644, exclusive=True)
            with self.assertRaises(FileExistsError):
                host.atomic_write(path, "replacement", exclusive=True)
            self.assertEqual(path.read_text(), "original")
            with self.assertRaises(ValueError):
                host.remove_exact_route(path, "replacement")
            self.assertTrue(host.remove_exact_route(path, "original"))
            self.assertFalse(host.remove_exact_route(path, "original"))

    def test_origin_context_rejects_duplicate_and_unassigned_addresses(self):
        with tempfile.TemporaryDirectory() as directory:
            base = Path(directory)
            env = base / "origin.env"
            env.write_text("NEWS_ORIGIN_IPV4=8.8.8.8\n")
            def run(args):
                if args[0] == "ip":
                    return "2: eth0 inet 8.8.8.8/24 scope global eth0"
                return "app-id"
            with patch.object(host, "ORIGIN_CONFIG", env), patch.object(host, "ROUTING_LOCK", base / "lock"), \
                    patch.object(host.os, "geteuid", return_value=0), patch.object(host.os, "umask"):
                with host.host_context(4, run=run) as result:
                    self.assertEqual(result, ("app-id", "8.8.8.8"))
                with self.assertRaises(ValueError):
                    with host.host_context(4, run=lambda args: ""):
                        self.fail("Unassigned origin accepted")
                env.write_text("NEWS_ORIGIN_IPV4=8.8.8.8\nNEWS_ORIGIN_IPV4=1.1.1.1\n")
                with self.assertRaises(ValueError):
                    with host.host_context(4, run=run):
                        self.fail("Duplicate origin accepted")


if __name__ == "__main__":
    unittest.main()
