#!/usr/bin/env bash
# End-to-end migration test between the local source (8081) and dest (8082) sites:
# seed both, migrate with short ticks and killed ticks, check the result, undo, check again.
#   dev/e2e.sh [upload_mb]     (default 40)
# Env: ENIGMIC_SOURCE_WP / ENIGMIC_DEST_WP  WordPress version per site (default dev/wp-version);
#      when they differ, core moves with the migration and is checked.
#      ENIGMIC_DEST_PHP74=1                 dest on PHP 7.4 with the PHP 7.4 build.
set -euo pipefail
cd "$(dirname "$0")/.."
mb="${1:-40}"
source_wp="${ENIGMIC_SOURCE_WP:-$(cat dev/wp-version)}"
dest_wp="${ENIGMIC_DEST_WP:-$(cat dev/wp-version)}"

compose=(docker compose -f dev/docker-compose.yml)
[ "${ENIGMIC_DEST_PHP74:-}" = 1 ] && compose+=(-f dev/docker-compose.php74.yml) # dest on PHP 7.4 with the 7.4 build
quiet() { grep -v -E ' Container |^\s*$' || true; }
wp_source() { "${compose[@]}" run --rm -T cli-source wp "$@" 2> >(quiet >&2); }
wp_dest() { "${compose[@]}" run --rm -T cli-dest wp "$@" 2> >(quiet >&2); }
step() { printf '\n== %s\n' "$*"; }
# The current dest job's emergency restore page: file name or code.
emergency() { python3 -c 'import glob,json,sys; d=glob.glob("dev/sites/dest/wp-content/enigmic-data-*/jobs")[0]; s=json.load(open(d+"/"+open(d+"/current").read().strip()+"/state.json")); print((s.get("emergency") or {}).get(sys.argv[1], ""))' "$1"; }
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

step "Reset both sites"
"${compose[@]}" rm -sf source dest >/dev/null 2>&1 || true
docker run --rm -v "$PWD/dev/sites:/sites" alpine sh -c 'rm -rf /sites/source /sites/dest && mkdir -p /sites/source/wp-content/plugins/enigmic-site-tools /sites/source/wp-content/mu-plugins /sites/source/wp-content/themes /sites/source/wp-content/uploads /sites/dest/wp-content/plugins /sites/dest/wp-content/mu-plugins /sites/dest/wp-content/themes /sites/dest/wp-content/uploads'
"${compose[@]}" up -d --wait db
"${compose[@]}" exec -T db mysql -proot -e 'DROP DATABASE IF EXISTS source; CREATE DATABASE source; DROP DATABASE IF EXISTS dest; CREATE DATABASE dest;' 2>/dev/null
"${compose[@]}" up -d --wait source dest 2>&1 | quiet
until [ -f dev/sites/source/wp-config.php ] && [ -f dev/sites/dest/wp-config.php ]; do sleep 2; done
dev/sync-dest.sh
wp_source core download --version="$source_wp" --force --quiet
wp_dest core download --version="$dest_wp" --force --quiet
wp_source core install --url=http://localhost:8081 --title=source --admin_user=admin --admin_password=admin --admin_email=source@example.com --skip-email
wp_dest core install --url=http://localhost:8082 --title=dest --admin_user=admin --admin_password=admin --admin_email=dest@example.com --skip-email
wp_source plugin activate enigmic-site-tools
wp_dest plugin activate enigmic-site-tools
wp_dest enigmic modules list --format=csv | grep -q '^migration,off' && ! wp_dest enigmic key-list >/dev/null 2>&1 && echo "PASS migration is off on a fresh install, its CLI hidden" || { echo "FAIL migration not off by default"; exit 1; }
wp_source enigmic modules enable migration
wp_dest enigmic modules enable migration
wp_dest enigmic key-list >/dev/null && echo "PASS migration CLI available once switched on" || { echo "FAIL migration CLI missing"; exit 1; }

step "Monitoring endpoint"
api='http://localhost:8082/?rest_route=/enigmic/v1'
mkey="$(wp_dest option get enigmic_audit_api_key | tr -d '[:space:]')"
[ "${#mkey}" = 32 ] && [ "$(wp_dest enigmic monitor key | tr -d '[:space:]')" = "$mkey" ] && echo "PASS monitoring key created on activation" || { echo "FAIL monitoring key '$mkey'"; exit 1; }
curl -s "$api/health" | grep -q '"installed":true' && echo "PASS /health is public" || { echo "FAIL /health"; exit 1; }
[ "$(curl -s -o /dev/null -w '%{http_code}' "$api/audit")" = 401 ] && [ "$(curl -s -o /dev/null -w '%{http_code}' -H 'X-Enigmic-Audit-Key: wrong' "$api/audit")" = 403 ] && echo "PASS /audit refuses missing (401) and wrong (403) keys" || { echo "FAIL /audit auth"; exit 1; }
curl -s -H "X-Enigmic-Audit-Key: $mkey" "$api/audit" | grep -q '"plugins":\[' && echo "PASS /audit answers with the key" || { echo "FAIL /audit with key"; exit 1; }

step "Seed"
wp_source eval-file /e2e/seed-source.php "$mb"
wp_dest eval-file /e2e/seed-dest.php

# Things in the dest's WordPress folder that a core move must leave alone.
core_sums() { (cd "dev/sites/$1" && find wp-admin wp-includes -type f ! -path 'wp-admin/.htaccess' | LC_ALL=C sort | xargs shasum | shasum); }
printf '# host rule\n' > dev/sites/dest/wp-admin/.htaccess
printf 'host file\n' > dev/sites/dest/host-file.txt
untouched() { (cd dev/sites/dest && shasum wp-config.php index.php wp-admin/.htaccess host-file.txt); }
untouched_before="$(untouched)"
dest_core_before="$(core_sums dest)"

step "Migrate"
# The dest's own connection key must not survive the swap (a launched site is no source).
wp_dest enigmic key-create --label=dest-own >/dev/null
key="$(wp_source enigmic key-create --label=e2e)"
wp_dest enigmic start "$key" --operator=admin

# A few ticks killed mid-flight, like a host killing requests, then normal short ticks.
for i in 1 2 3 4; do
	name="enigmic-kill-$i"
	"${compose[@]}" run -d --name "$name" cli-dest wp enigmic tick --seconds=20 >/dev/null 2>&1
	sleep 3
	docker kill "$name" >/dev/null 2>&1 || true
	docker rm -f "$name" >/dev/null 2>&1 || true
	wp_dest enigmic status
done
start=$(date +%s)
wp_dest enigmic run --seconds=5 --yes
echo "Migration took $(( $(date +%s) - start ))s after the killed ticks."

step "Check migrated site"
wp_dest eval-file /e2e/assert-migrated.php
[ "$(wp_dest option get enigmic_audit_api_key | tr -d '[:space:]')" = "$mkey" ] && [ "$(curl -s -o /dev/null -w '%{http_code}' -H "X-Enigmic-Audit-Key: $mkey" "$api/audit")" = 200 ] && echo "PASS monitoring key kept through the swap; /audit 200 with it" || { echo "FAIL monitoring key lost in the swap"; exit 1; }
wp_dest option get enigmic_modules --format=json | grep -q '"migration":true' && echo "PASS module switches kept through the swap" || { echo "FAIL enigmic_modules lost in the swap"; exit 1; }
! wp_dest option get enigmic_source_keys >/dev/null 2>&1 && echo "PASS dest connection keys not carried over" || { echo "FAIL enigmic_source_keys survived the swap"; exit 1; }
facts() { curl -s -H "X-Enigmic-Audit-Key: $mkey" "$api/audit" | python3 -c 'import json,sys; f=json.load(sys.stdin)["site_tools"]; print(f["snapshots"]["count"], f["emergency_pages"]["count"], f["snapshots"]["bytes"] > 0)'; }
[ "$(facts)" = "1 1 True" ] && echo "PASS /audit reports the snapshot and the emergency page" || { echo "FAIL /audit site_tools: $(facts)"; exit 1; }
diff <(wp_source eval-file /e2e/files.php | grep -v '^$') <(wp_dest eval-file /e2e/files.php | grep -v '^$') && echo "PASS uploads identical (sha1 of every file)"
code=$(curl -s -o /dev/null -w '%{http_code}' http://localhost:8082/)
[ "$code" = 200 ] && echo "PASS front page HTTP 200" || { echo "FAIL front page HTTP $code"; exit 1; }
if [ "$source_wp" != "$dest_wp" ]; then
	now=$(wp_dest core version)
	[ "$now" = "$source_wp" ] && echo "PASS WordPress core moved: $dest_wp -> $now" || { echo "FAIL dest WordPress is $now, expected $source_wp"; exit 1; }
	[ "$(core_sums dest)" = "$(core_sums source)" ] && echo "PASS wp-admin and wp-includes identical to the source" || { echo "FAIL core files differ from the source"; exit 1; }
else
	[ "$(core_sums dest)" = "$dest_core_before" ] && echo "PASS same WordPress version: core not touched" || { echo "FAIL core changed although versions match"; exit 1; }
fi
[ "$(untouched)" = "$untouched_before" ] && echo "PASS wp-config.php, index.php, wp-admin/.htaccess, root host files untouched" || { echo "FAIL files outside core changed"; exit 1; }
if [ "${ENIGMIC_DEST_PHP74:-}" = 1 ]; then
	build=$(wp_dest eval 'echo PHP_VERSION, " ", ENIGMIC_ST_BUILD;')
	[[ "$build" == 7.4.*" php74" ]] && echo "PASS dest still runs the PHP 7.4 build ($build)" || { echo "FAIL dest build after swap: $build"; exit 1; }
fi

step "Emergency restore page (exists while the snapshot does)"
page="$(emergency file)"
[ -n "$page" ] && [ -f "dev/sites/dest/$page" ] && echo "PASS emergency page written: $page" || { echo "FAIL no emergency page"; exit 1; }
code=$(curl -s -o "$tmp/page.html" -D "$tmp/page.headers" -w '%{http_code}' "http://localhost:8082/$page")
[ "$code" = 200 ] && grep -q 'Restore the previous site' "$tmp/page.html" && echo "PASS page loads its form without WordPress" || { echo "FAIL emergency page HTTP $code"; exit 1; }
grep -qi '^cache-control: no-store' "$tmp/page.headers" && grep -qi '^x-robots-tag: noindex' "$tmp/page.headers" && echo "PASS page is no-store and noindex" || { echo "FAIL page headers"; exit 1; }
wp_dest enigmic status | grep -q "Emergency restore.*$page#" && echo "PASS wp enigmic status shows the link" || { echo "FAIL status has no emergency link"; exit 1; }

step "Undo"
wp_dest enigmic undo --yes
[ ! -f "dev/sites/dest/$page" ] && echo "PASS emergency page removed by undo" || { echo "FAIL emergency page left after undo"; exit 1; }
wp_dest eval-file /e2e/assert-undone.php
[ "$(wp_dest option get enigmic_audit_api_key | tr -d '[:space:]')" = "$mkey" ] && echo "PASS monitoring key unchanged after undo" || { echo "FAIL monitoring key changed by undo"; exit 1; }
[ "$(wp_dest core version)" = "$dest_wp" ] && [ "$(core_sums dest)" = "$dest_core_before" ] && echo "PASS WordPress core restored ($dest_wp)" || { echo "FAIL core not restored by undo"; exit 1; }
[ "$(untouched)" = "$untouched_before" ] && echo "PASS files outside core untouched after undo" || { echo "FAIL files outside core changed by undo"; exit 1; }
code=$(curl -s -o /dev/null -w '%{http_code}' http://localhost:8082/)
[ "$code" = 200 ] && echo "PASS front page HTTP 200 after undo" || { echo "FAIL front page HTTP $code after undo"; exit 1; }

step "Discard"
wp_dest enigmic discard --yes
left=$("${compose[@]}" exec -T db mysql -proot -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='dest' AND (table_name LIKE 'rb\\_%' OR table_name LIKE 'rbn\\_%' OR table_name LIKE 'emt\\_%')" 2>/dev/null)
[ "$left" = 0 ] && echo "PASS snapshot tables removed" || { echo "FAIL $left job tables left"; exit 1; }
[ "$(facts)" = "0 0 False" ] && echo "PASS /audit reports no snapshots after discard" || { echo "FAIL /audit site_tools after discard: $(facts)"; exit 1; }

step "Emergency restore when the migrated site can't load"
# A source plugin that fatals on the destination: after the swap, every WordPress request there dies,
# including the wizard's and WP-CLI's (SPEC limitation 2). Only the emergency page can restore it.
mkdir -p dev/sites/source/wp-content/plugins/e2e-broken
cat > dev/sites/source/wp-content/plugins/e2e-broken/e2e-broken.php <<'PHP'
<?php
/* Plugin Name: E2E broken on the destination */
if ( false !== strpos( (string) get_option( 'home' ), ':8082' ) ) {
	throw new Error( 'E2E: the migrated site is broken.' );
}
PHP
wp_source plugin activate e2e-broken
key="$(wp_source enigmic key-create --label=e2e-broken)"
wp_dest enigmic start "$key" --operator=admin
if wp_dest enigmic run --seconds=20 --yes > "$tmp/run.log" 2>&1; then echo "FAIL run succeeded on a broken site"; exit 1; fi
page="$(emergency file)"
grep -q "Ticks keep failing" "$tmp/run.log" && grep -q "$page#" "$tmp/run.log" && echo "PASS wp enigmic run gives up and prints the emergency link" || { cat "$tmp/run.log"; echo "FAIL run output"; exit 1; }
code=$(curl -s -o /dev/null -w '%{http_code}' http://localhost:8082/)
[ "$code" = 503 ] && echo "PASS visitors get the maintenance page meanwhile" || { echo "FAIL front page HTTP $code while broken"; exit 1; }
code=$(curl -s -o /dev/null -w '%{http_code}' -d code=wrong "http://localhost:8082/$page")
[ "$code" = 403 ] && [ -f "dev/sites/dest/$page" ] && echo "PASS wrong code refused (403)" || { echo "FAIL wrong code got HTTP $code"; exit 1; }
code=$(curl -s -o "$tmp/restore.html" -w '%{http_code}' -d "code=$(emergency token)" "http://localhost:8082/$page")
[ "$code" = 200 ] && grep -q 'back to how it was before the migration' "$tmp/restore.html" && echo "PASS emergency restore ran" || { cat "$tmp/restore.html"; echo "FAIL restore HTTP $code"; exit 1; }
[ ! -f "dev/sites/dest/$page" ] && echo "PASS page deleted itself" || { echo "FAIL page still there"; exit 1; }
code=$(curl -s -o /dev/null -w '%{http_code}' http://localhost:8082/)
[ "$code" = 200 ] && echo "PASS front page HTTP 200 after the emergency restore" || { echo "FAIL front page HTTP $code after restore"; exit 1; }
[ ! -f dev/sites/dest/wp-content/mu-plugins/enigmic-flush.php ] && echo "PASS cache-flush mu-plugin ran once and removed itself" || { echo "FAIL enigmic-flush.php left"; exit 1; }
wp_dest eval-file /e2e/assert-undone.php
wp_dest enigmic status | grep -q 'status=rolled_back' && echo "PASS wizard state: rolled back" || { echo "FAIL job state after emergency restore"; exit 1; }
wp_dest enigmic discard --yes
# dev/e2e-ajax.sh migrates from this source next. The files were written from the host, so remove them here.
wp_source plugin deactivate e2e-broken --quiet
rm -rf dev/sites/source/wp-content/plugins/e2e-broken

echo; echo "E2E PASSED"
