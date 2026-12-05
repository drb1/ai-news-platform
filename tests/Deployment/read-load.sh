#!/bin/bash
# Read-only benchmark; explicitly authorised disposable or staging host only.
set -Eeuo pipefail
: "${BENCHMARK_URL:?Exact HTTPS staging URL required}"
: "${CONFIRM_LOAD_TEST:?Set yes only after authorising load on this host}"
[[ "$CONFIRM_LOAD_TEST" == yes && "$BENCHMARK_URL" =~ ^https://[a-zA-Z0-9.-]+(:[0-9]+)?(/[^[:space:]]*)?$ ]] || exit 1
n="${REQUESTS:-100}"; workers="${CONCURRENCY:-5}"
[[ "$n" =~ ^[0-9]+$ && "$workers" =~ ^[0-9]+$ ]] || exit 1
(( n>=1 && n<=1000 && workers>=1 && workers<=20 )) || exit 1
tmp=$(mktemp -d);trap 'rm -rf -- "$tmp"' EXIT
export BENCHMARK_URL tmp
seq "$n" | xargs -P "$workers" -I '{}' sh -c 'curl --silent --show-error --max-time 20 --output /dev/null --write-out "%{http_code} %{time_total}\n" "$BENCHMARK_URL" >"$tmp/$1" || true' _ '{}'
cat "$tmp"/[0-9]* | awk -v expected="$n" '{n++;if($1<200||$1>=400)fail++;print $2 > "/dev/stderr"} END{printf "Responses: %d; failed: %d\n",n,fail; if(fail||n!=expected)exit 1}' 2>"$tmp/times" >"$tmp/result" || { cat "$tmp/result"; exit 1; }
cat "$tmp/result"
sort -n "$tmp/times" | awk '{v[NR]=$1;s+=$1} END{if(NR){printf "Mean: %.3fs; p50: %.3fs; p95: %.3fs; max: %.3fs\n",s/NR,v[int((NR+1)/2)],v[int((NR*95+99)/100)],v[NR]}}'
