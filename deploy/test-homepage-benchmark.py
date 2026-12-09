"""Local-only tests of the external benchmark client. Run with python3 deploy/test-homepage-benchmark.py."""
import gzip
import importlib.util
import pathlib
import threading
import unittest
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlsplit

spec = importlib.util.spec_from_file_location("benchmark", pathlib.Path(__file__).with_name("homepage-benchmark.py"))
bench = importlib.util.module_from_spec(spec)
spec.loader.exec_module(bench)


class Fixture(BaseHTTPRequestHandler):
    def log_message(self, *args):
        pass

    def do_GET(self):
        body = b"<!doctype html><html><body>Public news marker</body></html>"
        if self.path == "/bad":
            self.send_error(503)
            return
        encoding = self.headers.get("Accept-Encoding")
        self.send_response(200)
        self.send_header("Content-Type", "text/html; charset=utf-8")
        self.send_header("X-Homepage-Cache", "HIT")
        if encoding == "gzip":
            body = gzip.compress(body)
            if self.path == "/corrupt":
                body = body[:-4]
            self.send_header("Content-Encoding", "gzip")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)


class BenchmarkTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.server = ThreadingHTTPServer(("127.0.0.1", 0), Fixture)
        cls.thread = threading.Thread(target=cls.server.serve_forever, daemon=True)
        cls.thread.start()
        cls.target = urlsplit(f"http://127.0.0.1:{cls.server.server_port}")

    @classmethod
    def tearDownClass(cls):
        cls.server.shutdown()
        cls.server.server_close()
        cls.thread.join()

    def test_percentiles(self):
        self.assertEqual(bench.percentile([4, 2, 3, 1], 50), 2)
        self.assertEqual(bench.percentile([4, 2, 3, 1], 95), 4)

    def test_identity_and_gzip(self):
        for encoding in ("identity", "gzip"):
            row = bench.request_once(self.target, "/", encoding, 2, "Public news marker")
            self.assertNotIn("error", row)
            self.assertEqual(row["cache"], "HIT")
            self.assertGreater(row["wire_bytes"], 0)
            self.assertGreaterEqual(row["total_ms"], row["headers_ms"])

    def test_error_guards(self):
        self.assertEqual(bench.request_once(self.target, "/bad", "identity", 2)["error"], "http_503")
        self.assertEqual(bench.request_once(self.target, "/corrupt", "gzip", 2)["error"], "connection_or_decode_error")
        self.assertEqual(bench.request_once(self.target, "/", "identity", 2, "absent")["error"], "expected_marker_missing")

    def test_bounded_round_and_cache_guard(self):
        from types import SimpleNamespace
        args = SimpleNamespace(requests=10, path="/", timeout=2, max_ms=5000, p95_ms=1500)
        good = bench.run_round(args, self.target, "identity", True, 2)
        self.assertTrue(good["passed"])
        self.assertEqual(good["completed"], 10)
        self.assertEqual(good["cache_states"], {"HIT": 10})
        bad = bench.run_round(args, self.target, "identity", False, 2)
        self.assertFalse(bad["passed"])
        self.assertIn("unexpected_cache_header", bad["errors"])


if __name__ == "__main__":
    unittest.main()
