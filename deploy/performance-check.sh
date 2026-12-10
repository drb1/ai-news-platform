#!/bin/sh
# Sequential public HTTP checks; no login credentials, redirect following or load testing.
set -eu
usage() { echo "Usage: sh deploy/performance-check.sh https://publisher.example https://admin.example [1-10 samples]" >&2; exit 2; }
[ "$#" -ge 2 ] && [ "$#" -le 3 ] || usage
publisher=${1%/}
platform=${2%/}
samples=${3:-5}
for base in "$publisher" "$platform"; do
  printf '%s\n' "$base" | grep -Eq '^https://[A-Za-z0-9.-]+(:[0-9]{1,5})?$' || usage
done
case "$samples" in 1|2|3|4|5|6|7|8|9|10) ;; *) usage ;; esac
tmp=$(mktemp)
trap 'rm -f "$tmp"' EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
bad=0
printf '%s\n' 'route sample status ttfb_seconds total_seconds bytes'
probe() {
  label=$1
  url=$2
  expected=$3
  n=1
  while [ "$n" -le "$samples" ]; do
    if result=$(curl --silent --show-error --connect-timeout 5 --max-time 20 --proto '=https' --compressed --output /dev/null --write-out '%{http_code} %{time_starttransfer} %{time_total} %{size_download}' "$url"); then
      status=${result%% *}
      case "$expected:$status" in
        public:200|protected:301|protected:302|protected:303|protected:307|protected:308|protected:401|protected:403) ;;
        *) bad=1 ;;
      esac
    else
      result='000 0 0 0'
      bad=1
    fi
    printf '%s %s %s\n' "$label" "$n" "$result" | tee -a "$tmp"
    n=$((n+1))
    sleep 1
  done
}
probe home "$publisher/" public
probe home_en "$publisher/en" public
probe login "$publisher/login" public
probe newsroom_guest "$publisher/newsroom" protected
probe platform_login "$platform/platform-admin/login" public
probe platform_guest "$platform/platform-admin" protected
printf '\n%s\n' 'Successful public samples (sample 1 excluded; warm timing, ms):'
awk '$2>1 && $3==200 {n[$1]++; s[$1]+=$4*1000; t[$1]+=$5*1000; if($4*1000>m[$1])m[$1]=$4*1000}
END {for (r in n) printf "%s n=%d avg_ttfb=%.1f max_ttfb=%.1f avg_total=%.1f\n",r,n[r],s[r]/n[r],m[r],t[r]/n[r]}' "$tmp" | sort
echo 'Guest redirects are access-control smoke checks, not authenticated admin timings.'
if [ "$bad" -ne 0 ]; then echo 'FAIL: unexpected HTTP status or transport error.' >&2; exit 1; fi
echo 'PASS: expected HTTP statuses; latency targets require separate review.'
