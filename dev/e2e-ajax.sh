#!/usr/bin/env bash
# Drives a migration through the wizard's admin-ajax endpoints (as the browser does), with a
# logged-in cookie that must survive the swap. Run after dev/e2e.sh has seeded the source.
set -euo pipefail
cd "$(dirname "$0")/.."
dest=http://localhost:8082
jar="$(mktemp)"
trap 'rm -f "$jar"' EXIT
compose=(docker compose -f dev/docker-compose.yml)
[ "${ENIGMIC_DEST_PHP74:-}" = 1 ] && compose+=(-f dev/docker-compose.php74.yml) # dest on PHP 7.4 with the 7.4 build

curl -s -c "$jar" -b "$jar" -o /dev/null "$dest/wp-login.php"
curl -s -c "$jar" -b "$jar" -o /dev/null -d 'log=admin&pwd=admin&testcookie=1&wp-submit=Log+In' "$dest/wp-login.php"
nonce="$(curl -s -b "$jar" "$dest/wp-admin/admin.php?page=enigmic-site-tools" | grep 'var enigmicMigration' | sed -n 's/.*"nonce":"\([a-f0-9]*\)".*/\1/p')"
[ -n "$nonce" ] || { echo "FAIL could not log in / read nonce"; exit 1; }
echo "PASS logged in, nonce $nonce"

ajax() { curl -s -c "$jar" -b "$jar" --data-urlencode "action=enigmic_$1" --data-urlencode "_ajax_nonce=$nonce" "${@:2}" "$dest/wp-admin/admin-ajax.php"; }
field() { php -r '$j = json_decode(stream_get_contents(STDIN), true); echo $j["data"]["'"$1"'"] ?? ($j["data"]["message"] ?? "?");'; }

key="$("${compose[@]}" run --rm -T cli-source wp enigmic key-create --label=ajax 2>/dev/null)"
ajax start --data-urlencode "key=$key" | field status; echo

status=running
while [ "$status" = running ]; do
	out="$(ajax tick)"
	status="$(field status <<<"$out")"
	printf '.'
done
echo; echo "after ticks: $status"
[ "$status" = waiting ] || { echo "FAIL expected waiting"; echo "$out" | head -c 2000; exit 1; }

ajax confirm | field status; echo
grep -q enigmic_bypass "$jar" && echo "PASS bypass cookie set" || echo "FAIL no bypass cookie"

status=running
while [ "$status" = running ]; do
	out="$(ajax tick)"
	status="$(field status <<<"$out")"
	step="$(field step <<<"$out")"
	printf '%s ' "$step"
	if [ "$step" = postflight ] || [ "$step" = swap_files ]; then
		code=$(curl -s -o /dev/null -w '%{http_code}' "$dest/")
		echo; echo "visitor during swap: HTTP $code"
	fi
done
echo; echo "final: $status"
[ "$status" = done ] || { echo "FAIL"; echo "$out" | head -c 3000; exit 1; }
echo "PASS wizard migration done; cookie survived swap"
echo "front page HTTP $(curl -s -o /dev/null -w '%{http_code}' "$dest/") title: $(curl -s "$dest/" | sed -n 's:.*<title>\(.*\)</title>.*:\1:p' | head -1)"

ajax undo | field status; echo
echo "after undo title: $(curl -s "$dest/" | sed -n 's:.*<title>\(.*\)</title>.*:\1:p' | head -1)"
ajax discard | field status; echo
