#!/usr/bin/env bash
# Rewrites a copy of plugin/ in place into the PHP 7.4 build. Never run it on plugin/ itself.
#   bin/downgrade-php74.sh <dir>     <dir> holds enigmic-site-tools.php, src/, assets/
set -euo pipefail
repo="$(cd "$(dirname "$0")/.." && pwd)"
dir="$(cd "${1:?usage: $0 <dir>}" && pwd)"
[ "$dir" != "$repo/plugin" ] || { echo "Refusing to downgrade plugin/ itself" >&2; exit 1; }
main="$dir/enigmic-site-tools.php"

"$repo/vendor/bin/rector" process "$main" "$dir/src" --config "$repo/bin/rector-php74.php" --no-progress-bar --no-diffs >/dev/null

# Each rewrite must hit exactly once, so a changed source line fails the build instead of shipping a half-converted plugin.
rewrite() { # file from to
	local count
	count="$(grep -cF -- "$2" "$1" || true)"
	[ "$count" = 1 ] || { echo "Expected one '$2' in $1, found $count" >&2; exit 1; }
	FROM="$2" TO="$3" perl -pi -e 's/\Q$ENV{FROM}\E/$ENV{TO}/' "$1"
}
rewrite "$main" " * Plugin Name:       Enigmic Site Tools" " * Plugin Name:       Enigmic Site Tools (PHP 7.4)"
rewrite "$main" " * Requires PHP:      8.0" " * Requires PHP:      7.4"
rewrite "$main" "version_compare( PHP_VERSION, '8.0', '<' )" "version_compare( PHP_VERSION, '7.4', '<' )"
rewrite "$main" "requires PHP 8.0 or newer" "requires PHP 7.4 or newer"
rewrite "$main" "define( 'ENIGMIC_ST_BUILD', 'main' );" "define( 'ENIGMIC_ST_BUILD', 'php74' );"
rewrite "$dir/src/Migration/Support/Requirements.php" "MIN_PHP    = '8.0'" "MIN_PHP    = '7.4'"
