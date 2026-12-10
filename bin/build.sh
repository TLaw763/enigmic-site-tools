#!/usr/bin/env bash
# Builds the release zip from plugin/, with production Composer deps (from the root composer.json/lock).
#   bin/build.sh                    dist/enigmic-site-tools.zip from HEAD
#   bin/build.sh v0.1.0             build a tag, and fail if the plugin header version differs
#   bin/build.sh <ref> --php74      dist/enigmic-site-tools-php74.zip: the same code converted to PHP 7.4
#   bin/build.sh WORKTREE [--php74] build uncommitted files (dev only; dev/sync-dest.sh uses it)
set -euo pipefail
cd "$(dirname "$0")/.."

ref="${1:-HEAD}"
php74="${2:-}"
[ -z "$php74" ] || [ "$php74" = --php74 ] || { echo "Unknown option $php74" >&2; exit 1; }
slug=enigmic-site-tools
zip_name="$slug${php74:+-php74}.zip"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

composer_bin=(composer)
command -v composer >/dev/null 2>&1 || composer_bin=(php "$PWD/dev/bin/composer.phar")

mkdir -p "$work/$slug" dist
if [ "$ref" = WORKTREE ]; then
	rsync -a --exclude vendor plugin/ "$work/$slug/"
	cp composer.json composer.lock LICENSE "$work/$slug/"
else
	git archive "$ref:plugin" | tar -x -C "$work/$slug"
	git show "$ref:composer.json" > "$work/$slug/composer.json"
	git show "$ref:composer.lock" > "$work/$slug/composer.lock"
	git show "$ref:LICENSE" > "$work/$slug/LICENSE" 2>/dev/null || rm -f "$work/$slug/LICENSE" # Refs before 1.0 have none.
fi

header_version="$(sed -n 's/^ \* Version: *//p' "$work/$slug/$slug.php" | tr -d '[:space:]')"
const_version="$(sed -n "s/^define( 'ENIGMIC_ST_VERSION', '\(.*\)' );/\1/p" "$work/$slug/$slug.php")"
if [ "$header_version" != "$const_version" ]; then
	echo "Version header ($header_version) and ENIGMIC_ST_VERSION ($const_version) differ" >&2
	exit 1
fi
if [[ "$ref" == v* ]] && [ "v$header_version" != "$ref" ]; then
	echo "Tag $ref does not match plugin version $header_version" >&2
	exit 1
fi

export COMPOSER_ROOT_VERSION="$header_version"

if [ -n "$php74" ]; then
	bin/downgrade-php74.sh "$work/$slug"
	# The lock targets PHP 8.0; Composer's runtime platform check would refuse to load on 7.4.
	# The only production dependency (plugin-update-checker) supports PHP 5.6+.
	"${composer_bin[@]}" config --working-dir="$work/$slug" platform-check false
fi

# composer.json/lock are only needed to install.
"${composer_bin[@]}" install --working-dir="$work/$slug" --no-dev --no-interaction --optimize-autoloader --quiet
rm "$work/$slug/composer.json" "$work/$slug/composer.lock"

rm -f "dist/$zip_name"
(cd "$work" && zip -qr "$OLDPWD/dist/$zip_name" "$slug")
echo "Built dist/$zip_name ($header_version${php74:+, PHP 7.4})"
