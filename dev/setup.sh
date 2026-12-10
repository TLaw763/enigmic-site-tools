#!/usr/bin/env bash
# One-time (and idempotent) local setup: tools, Composer deps, Docker sites.
set -euo pipefail
cd "$(dirname "$0")/.."

mkdir -p dev/bin dev/sites/source dev/sites/dest dev/sites/update
[ -f dev/bin/composer.phar ] || curl -fsSL -o dev/bin/composer.phar https://getcomposer.org/download/latest-stable/composer.phar
[ -f dev/bin/wp-cli.phar ] || curl -fsSL -o dev/bin/wp-cli.phar https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar

php dev/bin/composer.phar install --no-interaction

compose=(docker compose -f dev/docker-compose.yml)
[ "${ENIGMIC_DEST_PHP74:-}" = 1 ] && compose+=(-f dev/docker-compose.php74.yml) # dest on PHP 7.4 with the 7.4 build
"${compose[@]}" up -d --wait db source dest

install_site() { # name port
	local cli="cli-$1"
	# The wordpress image copies core in on first start; wait for it.
	until "${compose[@]}" run --rm "$cli" wp core version >/dev/null 2>&1; do sleep 2; done
	"${compose[@]}" run --rm "$cli" wp core download --version="$(cat dev/wp-version)" --force --quiet
	if ! "${compose[@]}" run --rm "$cli" wp core is-installed >/dev/null 2>&1; then
		"${compose[@]}" run --rm "$cli" wp core install --url="http://localhost:$2" --title="enigmic $1" \
			--admin_user=admin --admin_password=admin --admin_email="$1@example.com" --skip-email
	fi
	"${compose[@]}" run --rm "$cli" wp plugin activate enigmic-site-tools
	"${compose[@]}" run --rm "$cli" wp enigmic modules enable migration
}
dev/sync-dest.sh
install_site source 8081
install_site dest 8082

echo
echo "source: http://localhost:8081/wp-admin  (admin / admin)"
echo "dest:   http://localhost:8082/wp-admin  (admin / admin)"
echo "tests:  vendor/bin/phpunit && vendor/bin/phpunit -c phpunit-integration.xml.dist"
