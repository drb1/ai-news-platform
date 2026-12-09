"""Bounded, local-only concurrent HTTP acceptance, not a VPS capacity benchmark."""
import concurrent.futures
import http.client
import json
import math
import os
import pathlib
import random
import statistics
import time
import urllib.parse

if os.environ.get("GITHUB_ACTIONS") != "true" or os.environ.get("CONCURRENT_ACCEPTANCE_DISPOSABLE") != "true":
    raise SystemExit("Disposable GitHub acceptance runner only.")

# No configurable destination, credentials, cookies, or redirect following.
# Each request uses its own TCP connection and an explicit fixture hostname.
cases = []
for tenant, other in (("alpha", "beta"), ("beta", "alpha")):
    name = tenant.capitalize()
    foreign = other.capitalize()
    host = tenant + ".sites.example.test"
    provider = "Google" if tenant == "alpha" else "Facebook"
    other_provider = "Facebook" if tenant == "alpha" else "Google"
    cases.extend([
        (host, "/reader/login", 200, "Continue with " + provider, "Continue with " + other_provider),
        (host, "/", 200, None, foreign + " exclusive"),
        (host, "/en/news/shared-english", 200, name + " exclusive English marker", foreign + " exclusive"),
        (host, "/news/shared-nepali", 200, name + " exclusive Nepali marker", foreign + " exclusive"),
        (host, "/en/search?q=" + urllib.parse.quote(name + " exclusive English marker"), 200, name + " exclusive English marker", foreign + " exclusive"),
        (host, "/en/category/workload", 200, name + " exclusive English marker", foreign + " exclusive"),
        (host, "/en/news/" + other + "-only", 404, None, foreign + " private tenant marker"),
    ])
work = cases * 8
random.Random(20261206).shuffle(work)

def request(case):
    host, path, expected, required, forbidden = case
    started = time.perf_counter()
    connection = http.client.HTTPConnection("127.0.0.1", 18080, timeout=30)
    error = None
    status = None
    try:
        connection.request("GET", path, headers={"Host": host, "Accept": "text/html", "Connection": "close"})
        response = connection.getresponse()
        status = response.status
        raw = response.read(2_000_001)
        if len(raw) > 2_000_000:
            error = "Response exceeds fixture size limit"
        else:
            body = raw.decode("utf-8", errors="replace")
            if status != expected:
                error = f"Expected {expected}, got {status}"
            elif required and required not in body:
                error = "Missing expected tenant content"
            elif forbidden and forbidden in body:
                error = "Foreign tenant content appeared"
    except Exception as exc:
        error = f"{type(exc).__name__}: {exc}"
    finally:
        connection.close()
    return {"host": host, "path": path, "expected": expected, "status": status, "duration_ms": round((time.perf_counter() - started) * 1000, 2), "error": error}

started = time.perf_counter()
with concurrent.futures.ThreadPoolExecutor(max_workers=8) as executor:
    results = list(executor.map(request, work))
elapsed = time.perf_counter() - started
durations = sorted(row["duration_ms"] for row in results)
errors = [row for row in results if row["error"]]
report = {
    "workers": 8,
    "requests": len(results),
    "expected_404": sum(row["expected"] == 404 for row in results),
    "successful_checks": len(results) - len(errors),
    "failed_checks": len(errors),
    "elapsed_seconds": round(elapsed, 3),
    "requests_per_second": round(len(results) / elapsed, 2),
    "median_ms": round(statistics.median(durations), 2),
    "p95_ms": durations[math.ceil(len(durations) * 0.95) - 1],
    "max_ms": durations[-1],
    "errors": errors,
    "requests_detail": results,
}
output = pathlib.Path(os.environ["RUNNER_TEMP"]) / "concurrent-readers.json"
output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
print(json.dumps({key: value for key, value in report.items() if key != "requests_detail"}, indent=2))
if errors:
    raise SystemExit("Concurrent acceptance failed.")
