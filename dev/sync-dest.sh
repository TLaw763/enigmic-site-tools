#!/usr/bin/env bash
# Copies plugin/ (plus the root vendor/) into the dest site's plugins/ (dest can't use a mount; see docker-compose.yml).
# ENIGMIC_DEST_PHP74=1 copies the PHP 7.4 build instead.
set -euo pipefail
cd "$(dirname "$0")/.."
target=dev/sites/dest/wp-content/plugins/enigmic-site-tools
mkdir -p "$target"
if [ "${ENIGMIC_DEST_PHP74:-}" = 1 ]; then
	# The PHP 7.4 build of the working tree, exactly as its release zip would install.
	bin/build.sh WORKTREE --php74 >/dev/null
	tmp="$(mktemp -d)"
	unzip -q dist/enigmic-site-tools-php74.zip -d "$tmp"
	rsync -a --delete "$tmp/enigmic-site-tools/" "$target/"
	rm -rf "$tmp"
else
	rsync -a --delete --exclude vendor plugin/ "$target/"
	rsync -a --delete vendor/ "$target/vendor/"
fi
