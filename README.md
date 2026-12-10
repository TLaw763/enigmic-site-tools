# Enigmic Site Tools

A WordPress maintenance toolkit, installed once on every maintained site:

- **Monitoring** (always on): the read-only endpoint [Enigmic Monitor](https://github.com/TLaw763/enigmic-monitor-public) audits: plugins, themes, updates, users, content counts, security settings, and Site Tools' own state (open connection keys, snapshots left on the server, emergency restore pages). `GET enigmic/v1/health` is public; `GET enigmic/v1/audit` needs the site's API key.
- **Migration** (off until switched on): moves single-site WordPress installs between hosts (primarily WP Engine → client hosts) using wp-admin access only.
  - The destination pulls chunked files and database rows from the source over signed HTTPS: no SSH, no large uploads.
  - Everything is staged; the live site only changes at a short final swap (seconds of maintenance mode).
  - The destination's user accounts, and its own Site Tools settings (monitoring key, module switches), are kept.
  - The previous site is kept as a snapshot for **Undo**, plus an emergency restore page that works without WordPress.

Site Tools replaces two earlier plugins, **Enigmic Audit Helper** and **Enigmic Migration**: activating it on a site that has them deactivates them and keeps their settings (see [docs/SPEC.md §0](docs/SPEC.md#0-modules)).

## Requirements

| | PHP | WordPress |
|---|---|---|
| Plugin + Monitoring | 8.0+ (7.4 with the PHP 7.4 build) | 5.8+ |
| Migration | same | 6.4+, single site only |

A PHP 7.4 build is published with each release for sites that can't upgrade PHP yet (see [docs/RELEASING.md](docs/RELEASING.md#php-74-build)).

## Using it

After activation, **Enigmic Site Tools** appears in the admin menu:

- **Overview**: module switches and update status.
- **Monitoring**: the API key and endpoints to enter in Enigmic Monitor; regenerate the key here.
- **Migrate into this site / Use as source / System**: the migration screens, shown once Migration is on.

Migration is **off on a fresh install**. Switch it on from **Overview**, or with WP-CLI:

```bash
wp enigmic modules enable migration     # and: wp enigmic modules list | disable migration
wp enigmic monitor key [--regenerate]   # the monitoring API key
```

It is on automatically where Enigmic Migration was in use, and can't be switched off while a migration or its snapshot is still on the site.

## Development

Requires PHP 8.0+ and Docker locally.

```bash
dev/setup.sh                                        # tools, Composer deps, local source/dest sites
vendor/bin/phpunit                                  # unit suite
vendor/bin/phpunit -c phpunit-integration.xml.dist  # integration suite (MySQL from dev/setup.sh)
vendor/bin/phpcs && vendor/bin/phpstan analyse --memory-limit=1G
bin/build.sh                                        # dist/enigmic-site-tools.zip from HEAD
bin/build.sh HEAD --php74                           # dist/enigmic-site-tools-php74.zip (Rector-converted)
dev/e2e.sh 40                                       # end-to-end migration + monitoring checks between the local sites
dev/compat-e2e.sh all                               # against the Enigmic Migration v0.2.0 release, both directions *
dev/update-test.sh install v0.2.0 && dev/update-test.sh takeover   # upgrade from the real old plugin *
```

\* These two download the pre-merge Enigmic Migration releases, which live in a private repo: they only run with access to it.

Local sites: source http://localhost:8081, dest http://localhost:8082 (admin / admin), both PHP 8.0 with this checkout's `plugin/` as the plugin.

## Layout

`plugin/` is the WordPress plugin: everything in it ships (the release zip is `plugin/` plus production `vendor/`). Its code is in `src/Core` (boot, modules, admin shell, updater, upgrade path), `src/Monitor`, `src/Migration` and `src/Shared`. Everything else at the root is tooling: `docs/`, `tests/`, `dev/` (local sites and e2e scripts), `bin/` (build), Composer and linter configs.

## Updates and license

Sites update from GitHub Releases of `TLaw763/enigmic-site-tools`; see [docs/RELEASING.md](docs/RELEASING.md). Changes are listed in [CHANGELOG.md](CHANGELOG.md).

GPL-2.0-or-later; see [LICENSE](LICENSE).
