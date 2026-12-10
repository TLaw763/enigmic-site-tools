#!/usr/bin/env bash
# Install, upgrade and self-update tests on the "update" site (http://localhost:8083), where the
# plugin comes from zips, never from this checkout's mount.
#   dev/update-test.sh install <tag>   fresh site + that release + token from `gh auth token`
#                                      (v0.x: Enigmic Migration, from a private repo, needs gh access;
#                                      v1+: Enigmic Site Tools)
#   dev/update-test.sh takeover        install this checkout's Site Tools zip over what is
#                                      installed (e.g. Enigmic Migration v0.2.0) and check the upgrade
#   dev/update-test.sh update          force an update check, then update Site Tools to the latest release
#   dev/update-test.sh reset           delete the update site
set -euo pipefail
cd "$(dirname "$0")/.."

compose=(docker compose -f dev/docker-compose.yml --profile update)
wp() { "${compose[@]}" run --rm -T cli-update wp "$@" 2> >(grep -v ' Container ' >&2); }
show() { wp plugin list --fields=name,status,version | grep -E '^(name|enigmic)'; }

case "${1:-}" in
	install)
		tag="${2:?usage: $0 install <tag>}"
		mkdir -p dev/sites/update dist
		"${compose[@]}" up -d --wait update
		until [ -f dev/sites/update/wp-config.php ]; do sleep 2; done # written by the image entrypoint
		wp core download --version="$(cat dev/wp-version)" --force --quiet
		wp core is-installed 2>/dev/null || wp core install --url=http://localhost:8083 --title=update \
			--admin_user=admin --admin_password=admin --admin_email=update@example.com --skip-email
		case "$tag" in
			v0.*) repo=TLaw763/enigmic-migration asset=enigmic-migration.zip ;;
			*) repo=TLaw763/enigmic-site-tools asset=enigmic-site-tools.zip ;; # the public repo (plan D1)
		esac
		# Start from no Enigmic plugin, so takeover sees a real activation, not one left from a previous run.
		for slug in enigmic-site-tools enigmic-migration enigmic-audit; do
			wp plugin deactivate "$slug" --quiet 2>/dev/null || true
			wp plugin delete "$slug" --quiet 2>/dev/null || true
		done
		wp option delete enigmic_modules enigmic_upgrade_notice --quiet 2>/dev/null || true
		gh release download "$tag" -R "$repo" -p "$asset" -O dist/release-test.zip --clobber
		wp plugin install /dist/release-test.zip --activate --force
		wp config set ENIGMIC_GITHUB_TOKEN "$(gh auth token)" --quiet
		show
		;;
	takeover)
		bin/build.sh WORKTREE >/dev/null
		had_migration=0
		wp plugin is-active enigmic-migration 2>/dev/null && had_migration=1
		wp option update enigmic_audit_api_key takeover-test-key-0123456789abcd --quiet
		wp plugin install /dist/enigmic-site-tools.zip --activate --force
		show
		fail=0
		check() { if eval "$2"; then echo "PASS $1"; else echo "FAIL $1"; fail=1; fi; }
		check "Site Tools active" "wp plugin is-active enigmic-site-tools"
		check "Enigmic Migration deactivated, not deleted" "! wp plugin is-active enigmic-migration 2>/dev/null && [ -d dev/sites/update/wp-content/plugins/enigmic-migration ]"
		check "monitoring key kept" "[ \"\$(wp option get enigmic_audit_api_key)\" = takeover-test-key-0123456789abcd ]"
		if [ $had_migration = 1 ]; then
			check "Migration switched on (Enigmic Migration was active)" "wp enigmic modules list --format=csv | grep -q '^migration,on'"
			check "wp enigmic migration commands available" "wp enigmic key-list >/dev/null"
		fi
		exit $fail
		;;
	update)
		wp eval '$c = \Enigmic\SiteTools\Core\Updater::checker(); if ( ! $c ) { WP_CLI::error( "Updater not registered" ); } $u = $c->checkForUpdates(); WP_CLI::log( $u ? "Update available: " . $u->version : "No update found" );'
		wp plugin update enigmic-site-tools
		show
		;;
	reset)
		"${compose[@]}" rm -sf update
		docker run --rm -v "$PWD/dev/sites:/sites" alpine rm -rf /sites/update
		docker compose -f dev/docker-compose.yml exec -T db mysql -proot -e 'DROP DATABASE IF EXISTS updatetest; CREATE DATABASE updatetest;' 2>/dev/null
		;;
	*)
		sed -n '2,10p' "$0"
		exit 1
		;;
esac
