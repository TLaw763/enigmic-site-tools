#!/usr/bin/env bash
# Compatibility e2e: Site Tools against a released Enigmic Migration (same PROTOCOL), both ways.
#   dev/compat-e2e.sh old-dest   [tag]   Site Tools source  -> Enigmic Migration <tag> destination
#   dev/compat-e2e.sh old-source [tag]   Enigmic Migration <tag> source -> Site Tools destination
#   dev/compat-e2e.sh all        [tag]   both (default tag v0.2.0; release zip fetched with gh)
# The Enigmic Migration v0.x releases are in a private repo: this needs gh access to it.
# Each run: reset, seed, migrate, check, undo, check, discard.
set -euo pipefail
cd "$(dirname "$0")/.."
mode="${1:?usage: $0 old-dest|old-source|all [tag]}"
tag="${2:-v0.2.0}"

if [ "$mode" = all ]; then
	"$0" old-dest "$tag"
	"$0" old-source "$tag"
	exit 0
fi
[ "$mode" = old-dest ] || [ "$mode" = old-source ] || { echo "Unknown mode $mode" >&2; exit 1; }

compose=(docker compose -f dev/docker-compose.yml)
quiet() { grep -v -E ' Container |^\s*$' || true; }
wp_source() { "${compose[@]}" run --rm -T cli-source wp "$@" 2> >(quiet >&2); }
wp_dest() { "${compose[@]}" run --rm -T cli-dest wp "$@" 2> >(quiet >&2); }
step() { printf '\n== [%s %s] %s\n' "$mode" "$tag" "$*"; }
old=enigmic-migration/enigmic-migration.php
new=enigmic-site-tools/enigmic-site-tools.php

zip="dist/compat-$tag.zip"
mkdir -p dist
[ -f "$zip" ] || gh release download "$tag" -R TLaw763/enigmic-migration -p enigmic-migration.zip -O "$zip"

step "Reset both sites"
"${compose[@]}" rm -sf source dest >/dev/null 2>&1 || true
docker run --rm -v "$PWD/dev/sites:/sites" alpine sh -c 'rm -rf /sites/source /sites/dest && mkdir -p /sites/source/wp-content/plugins/enigmic-site-tools /sites/source/wp-content/mu-plugins /sites/source/wp-content/themes /sites/source/wp-content/uploads /sites/dest/wp-content/plugins /sites/dest/wp-content/mu-plugins /sites/dest/wp-content/themes /sites/dest/wp-content/uploads'
"${compose[@]}" up -d --wait db
"${compose[@]}" exec -T db mysql -proot -e 'DROP DATABASE IF EXISTS source; CREATE DATABASE source; DROP DATABASE IF EXISTS dest; CREATE DATABASE dest;' 2>/dev/null
"${compose[@]}" up -d --wait source dest 2>&1 | quiet
until [ -f dev/sites/source/wp-config.php ] && [ -f dev/sites/dest/wp-config.php ]; do sleep 2; done
wp_source core download --version="$(cat dev/wp-version)" --force --quiet
wp_dest core download --version="$(cat dev/wp-version)" --force --quiet
wp_source core install --url=http://localhost:8081 --title=source --admin_user=admin --admin_password=admin --admin_email=source@example.com --skip-email
wp_dest core install --url=http://localhost:8082 --title=dest --admin_user=admin --admin_password=admin --admin_email=dest@example.com --skip-email

if [ "$mode" = old-dest ]; then
	# Dest runs only the release; source runs this checkout (mounted).
	unzip -q -o "$zip" -d dev/sites/dest/wp-content/plugins/
	wp_dest plugin activate enigmic-migration
	wp_source plugin activate enigmic-site-tools
	wp_source enigmic modules enable migration
	dest_runs="$old"
else
	# Source runs only the release (its Site Tools mount stays inactive); dest runs this checkout.
	unzip -q -o "$zip" -d dev/sites/source/wp-content/plugins/
	wp_source plugin activate enigmic-migration
	dev/sync-dest.sh
	wp_dest plugin activate enigmic-site-tools
	wp_dest enigmic modules enable migration
	dest_runs="$new"
fi
wp_dest plugin list --fields=name,status,version | grep -E '^enigmic' || true

step "Seed"
wp_source eval-file /e2e/seed-source.php 5
wp_dest eval-file /e2e/seed-dest.php

step "Migrate"
key="$(wp_source enigmic key-create --label=compat)"
wp_dest enigmic start "$key" --operator=admin
wp_dest enigmic run --seconds=5 --yes

step "Check migrated site"
wp_dest eval-file /e2e/assert-migrated.php "$dest_runs"
code=$(curl -s -o /dev/null -w '%{http_code}' http://localhost:8082/)
[ "$code" = 200 ] && echo "PASS front page HTTP 200" || { echo "FAIL front page HTTP $code"; exit 1; }
if [ "$mode" = old-source ]; then
	# The source's active_plugins lists the old plugin, whose folder never arrives: it must not
	# count as "still active", or Site Tools would unload its Migration module (and Undo with it).
	wp_dest enigmic status >/dev/null && echo "PASS wp enigmic still available right after the swap" || { echo "FAIL Migration module unloaded after migrating from Enigmic Migration $tag"; exit 1; }
fi

step "Undo"
wp_dest enigmic undo --yes
wp_dest eval-file /e2e/assert-undone.php

step "Discard"
wp_dest enigmic discard --yes
echo "PASS compatibility: $mode against Enigmic Migration $tag"
