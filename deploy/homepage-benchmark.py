#!/usr/bin/env python3
"""Bounded external guest-homepage benchmark; no third-party dependencies."""
import argparse
import collections
import concurrent.futures
import gzip
import hashlib
import http.client
import io
import json
import math
import ssl
import statistics
import sys
import threading
import time
import zlib
from datetime import datetime, timezone
from pathlib import Path
from urllib.parse import urlsplit

MAX_BODY = 2 * 1024 * 1024
TLS_CONTEXT = ssl.create_default_context()
VARIANTS = {
    "A": ("identity", False),
    "B": ("identity", False),
    "C": ("identity", True),
    "D": ("gzip", True),
}


def percentile(values, percent):
    ordered = sorted(values)
    return round(ordered[max(0, math.ceil(len(ordered) * percent / 100) - 1)], 2)


def request_once(target, path, encoding, timeout, marker=None):
    start = time.monotonic()
    conn = None
    try:
        if target.scheme == "https":
            conn = http.client.HTTPSConnection(
                target.hostname, target.port or 443, timeout=timeout,
                context=TLS_CONTEXT)
        else:
            conn = http.client.HTTPConnection(target.hostname, target.port or 80, timeout=timeout)
        conn.request("GET", path, headers={
            "Accept-Encoding": encoding, "User-Agent": "LNN-staging-benchmark/1",
            "Accept": "text/html", "Connection": "close",
        })
        resp = conn.getresponse()
        headers_ms = (time.monotonic() - start) * 1000
        if resp.status != 200:
            return {"error": f"http_{resp.status}"}
        if not resp.getheader("Content-Type", "").lower().startswith("text/html"):
            return {"error": "not_html"}
        actual = resp.getheader("Content-Encoding", "identity").strip().lower()
        if actual != encoding:
            return {"error": "unexpected_content_encoding"}
        body = resp.read(MAX_BODY + 1)
        total_ms = (time.monotonic() - start) * 1000
        declared = resp.getheader('Content-Length')
        if declared is not None and (not declared.isdigit() or int(declared) != len(body)):
            return {"error": "content_length_mismatch"}
        if not body or len(body) > MAX_BODY:
            return {"error": "empty_or_oversize_body"}
        if actual == "gzip":
            with gzip.GzipFile(fileobj=io.BytesIO(body)) as archive:
                decoded = archive.read(MAX_BODY + 1)
        else:
            decoded = body
        if len(decoded) > MAX_BODY or b"<html" not in decoded[:4096].lower():
            return {"error": "invalid_html"}
        if marker and marker.encode("utf-8") not in decoded:
            return {"error": "expected_marker_missing"}
        cache = resp.getheader("X-Homepage-Cache", "NONE").upper()
        if cache not in ("HIT", "MISS", "BYPASS", "NONE"):
            cache = "UNKNOWN"
        return {"headers_ms": headers_ms, "total_ms": total_ms,
                "wire_bytes": len(body), "cache": cache}
    except (OSError, http.client.HTTPException, EOFError, ValueError, zlib.error):
        return {"error": "connection_or_decode_error"}
    finally:
        if conn is not None:
            conn.close()


def run_round(args, target, encoding, cached, concurrency):
    stop = threading.Event()
    counter_lock = threading.Lock()
    next_job = 0
    records = []
    errors = collections.Counter()

    def worker():
        nonlocal next_job
        while not stop.is_set():
            with counter_lock:
                if next_job >= args.requests or stop.is_set():
                    return
                next_job += 1
            result = request_once(target, args.path, encoding, args.timeout)
            with counter_lock:
                if "error" in result:
                    errors[result["error"]] += 1
                    stop.set()
                    continue
                records.append(result)
                allowed = ("HIT", "MISS", "BYPASS") if cached else ("NONE",)
                if result["cache"] not in allowed:
                    errors["unexpected_cache_header"] += 1
                    stop.set()
                if result["total_ms"] > args.max_ms:
                    errors["max_latency_guard"] += 1
                    stop.set()

    started = time.monotonic()
    with concurrent.futures.ThreadPoolExecutor(max_workers=concurrency) as pool:
        list(pool.map(lambda _: worker(), range(concurrency)))
    elapsed = time.monotonic() - started
    result = {"concurrency": concurrency, "planned": args.requests,
              "attempted": next_job, "completed": len(records),
              "errors": dict(errors), "elapsed_s": round(elapsed, 3)}
    if records:
        result.update({
            "requests_per_second": round(len(records) / elapsed, 2),
            "mean_wire_bytes": round(statistics.mean(x["wire_bytes"] for x in records), 2),
            "cache_states": dict(collections.Counter(x["cache"] for x in records)),
        })
        for metric in ("headers_ms", "total_ms"):
            values = [x[metric] for x in records]
            result[metric] = {f"p{p}": percentile(values, p) for p in (50, 95, 99)}
            result[metric]["max"] = round(max(values), 2)
        if result["total_ms"]["p95"] > args.p95_ms:
            result["errors"]["p95_latency_guard"] = 1
    result["passed"] = not result["errors"] and len(records) == args.requests
    return result


def run(args):
    target = urlsplit(args.origin)
    if (target.scheme != "https" and not
            (target.scheme == "http" and target.hostname in ("localhost", "127.0.0.1", "::1"))):
        raise SystemExit("Use an authorized HTTPS staging origin (HTTP loopback only for fixtures).")
    if not target.hostname or target.username or target.password or target.path not in ("", "/") or target.query or target.fragment:
        raise SystemExit("Provide only a staging origin, without credentials or path.")
    try:
        target.port
    except ValueError:
        raise SystemExit("Invalid port.")
    try:
        levels = [int(x) for x in args.concurrency.split(",")]
    except ValueError:
        raise SystemExit("Invalid concurrency list.")
    if not levels or levels != sorted(set(levels)) or min(levels) < 1 or max(levels) > 50:
        raise SystemExit("Concurrency must be ascending, unique and between 1 and 50.")
    if not (max(levels) <= args.requests <= 1000 and 1 <= args.rounds <= 3
            and 5 <= args.cooldown <= 60 and 1 <= args.timeout <= 15
            and 100 <= args.p95_ms <= args.max_ms <= 10000):
        raise SystemExit("Invalid bounded benchmark settings.")
    if not args.confirm_staging:
        raise SystemExit("Confirm permission to test the isolated staging publisher using --confirm-staging.")
    if args.output and Path(args.output).exists():
        raise SystemExit("Output already exists; choose a new filename.")
    encoding, cached = VARIANTS[args.variant]
    report = {
        "schema": 1, "utc": datetime.now(timezone.utc).isoformat(),
        "origin": args.origin.rstrip("/"), "revision": args.revision,
        "variant": args.variant, "path": args.path, "encoding": encoding,
        "settings": {"levels": levels, "requests": args.requests, "rounds": args.rounds,
                     "cooldown": args.cooldown, "timeout": args.timeout,
                     "p95_ms": args.p95_ms, "max_ms": args.max_ms,
                     "marker_sha256": hashlib.sha256(args.expect_marker.encode("utf-8")).hexdigest() if args.expect_marker else None},
        "preflight": [], "runs": [], "passed": False,
    }
    # Five independent guest requests; no cookies retained, no redirect followed.
    for _ in range(5):
        row = request_once(target, args.path, encoding, args.timeout, args.expect_marker)
        report["preflight"].append(row)
        if "error" in row or row.get("total_ms", 0) > args.max_ms:
            break
    preflight = report["preflight"]
    valid = len(preflight) == 5 and all("error" not in x and x["total_ms"] <= args.max_ms for x in preflight)
    states = {x.get("cache") for x in preflight}
    valid = valid and (("HIT" in states and states <= {"HIT", "MISS"}) if cached else states == {"NONE"})
    if valid:
        passed = True
        for level in levels:
            for round_no in range(1, args.rounds + 1):
                result = run_round(args, target, encoding, cached, level)
                result["round"] = round_no
                report["runs"].append(result)
                print(f"{args.variant} c={level} round={round_no} "
                      f"rps={result.get('requests_per_second', '-')} passed={result['passed']}", file=sys.stderr)
                if not result["passed"]:
                    passed = False
                    break
                time.sleep(args.cooldown)
            if not passed:
                break
        report["passed"] = passed
    else:
        report["blocked"] = "preflight_failed_or_cache_mode_not_observed"
    output = json.dumps(report, indent=2) + "\n"
    if args.output:
        with open(args.output, "x", encoding="utf-8") as f:
            f.write(output)
    print(output, end="")
    return 0 if report["passed"] else 1


def compare(args):
    reports = [json.loads(Path(p).read_text(encoding="utf-8")) for p in args.reports]
    if len(reports) < 2 or len({r["variant"] for r in reports}) != len(reports):
        raise SystemExit("Use at least two reports with distinct variants.")
    first = reports[0]
    for report in reports:
        if not report.get("passed") or any(report[k] != first[k] for k in
                ("schema", "origin", "revision", "path", "settings")):
            raise SystemExit("Reports must pass and match origin, revision, edition and test settings.")
    print("variant concurrency median_rps median_p95_ms worst_max_ms mean_wire_bytes hit_percent")
    for report in sorted(reports, key=lambda r: r["variant"]):
        for level in first["settings"]["levels"]:
            rows = [r for r in report["runs"] if r["concurrency"] == level]
            if len(rows) != first["settings"]["rounds"]:
                raise SystemExit("Incomplete rounds.")
            hits = sum(r["cache_states"].get("HIT", 0) for r in rows)
            total = sum(r["completed"] for r in rows)
            print(f"{report['variant']:7} {level:11} "
                  f"{statistics.median(r['requests_per_second'] for r in rows):10.2f} "
                  f"{statistics.median(r['total_ms']['p95'] for r in rows):13.2f} "
                  f"{max(r['total_ms']['max'] for r in rows):12.2f} "
                  f"{statistics.mean(r['mean_wire_bytes'] for r in rows):15.2f} "
                  f"{100 * hits / total:11.1f}")
    return 0


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    sub = parser.add_subparsers(dest="command", required=True)
    bench = sub.add_parser("run")
    bench.add_argument("--origin", required=True)
    bench.add_argument("--revision", required=True, help="Same deployed application commit for all variants")
    bench.add_argument("--variant", choices=VARIANTS, required=True)
    bench.add_argument("--path", choices=("/", "/en"), default="/")
    bench.add_argument("--concurrency", default="1,5,10,20")
    bench.add_argument("--requests", type=int, default=200)
    bench.add_argument("--rounds", type=int, default=3)
    bench.add_argument("--cooldown", type=int, default=5)
    bench.add_argument("--timeout", type=int, default=10)
    bench.add_argument("--p95-ms", type=int, default=1500)
    bench.add_argument("--max-ms", type=int, default=5000)
    bench.add_argument("--expect-marker", help="Known public story text checked in preflight only")
    bench.add_argument("--output")
    bench.add_argument("--confirm-staging", action="store_true")
    cmp = sub.add_parser("compare")
    cmp.add_argument("reports", nargs="+")
    args = parser.parse_args()
    return run(args) if args.command == "run" else compare(args)


if __name__ == "__main__":
    sys.exit(main())
