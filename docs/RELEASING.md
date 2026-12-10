# Releasing

1. Bump the version in **both** places in `plugin/enigmic-site-tools.php`: the `Version:` header and `ENIGMIC_ST_VERSION`. Add the release to `CHANGELOG.md`.
2. Commit to `main` and let CI pass.
3. Tag and push: `git tag v1.0.0 && git push origin v1.0.0`.
4. The Release workflow runs the unit suite, builds `enigmic-site-tools.zip` (`bin/build.sh v1.0.0`, which fails if the tag and plugin version differ) and `enigmic-site-tools-php74.zip` (`bin/build.sh v1.0.0 --php74`, linted on PHP 7.4), and publishes a GitHub Release with both attached.

Sites see the update in **Dashboard → Updates** within 12 hours, or immediately via **Check for updates** on the Plugins screen..

## Site setup

Install the plugin from a release's `enigmic-site-tools.zip` (not GitHub's "Source code" zip, which has no `vendor/`). No token is needed: releases come from the public `TLaw763/enigmic-site-tools` repo. Optionally, a read-only token in `wp-config.php` raises GitHub's API rate limit (or reaches a private fork):

```php
define( 'ENIGMIC_GITHUB_TOKEN', 'github_pat_...' );
```

Then, for monitoring, copy the API key from **Enigmic Site Tools → Monitoring** into Enigmic Monitor. For migrations, switch the module on (**Overview**, or `wp enigmic modules enable migration`).

### Sites running the old plugins

Enigmic Audit Helper and Enigmic Migration can't update into Site Tools (WordPress ties updates to the plugin folder), so each such site gets Site Tools installed once by hand. Activating it deactivates the old plugins, keeps the monitoring key (Enigmic Monitor needs no change) and switches Migration on where Enigmic Migration was active; the old plugins can then be deleted. If the old Enigmic Migration has a migration in progress, Site Tools waits and says so: finish, undo or abort it first. Details in [SPEC §0.3](SPEC.md#03-upgrading-from-the-old-plugins-coreupgrade).

Migrations work between Site Tools and Enigmic Migration v0.1.x / v0.2.x in either direction (same transfer protocol), so sites don't have to switch at the same time.

## PHP 7.4 build

The code is written for PHP 8.0. For sites that can't leave PHP 7.4 (typically a client's old live site that a migration will replace), each release also has `enigmic-site-tools-php74.zip`: the same version, converted to PHP 7.4 by Rector at build time (`bin/downgrade-php74.sh`). It shows as **Enigmic Site Tools (PHP 7.4)** and uses the same folder, so it replaces (and is replaced by) the main build in place.

- Mixing builds is fine: e.g. main build on WP Engine (source), PHP 7.4 build on the destination. What must match is the transfer protocol (`SourceController::PROTOCOL`), which preflight checks.
- A migration keeps the destination's own copy of the plugin, so the destination still runs the 7.4 build after going live. Once the host's PHP is upgraded, install the main zip over it.
- Each build updates only from its own zip (`Updater::asset_regex()`), so a 7.4 site never auto-updates to PHP 8 code.
- Don't write PHP 7.4-specific code in `plugin/`: write PHP 8.0 and let the build convert it. Check with `bin/build.sh WORKTREE --php74`, and test with `ENIGMIC_DEST_PHP74=1 dev/e2e.sh 40` (dest on PHP 7.4 with the 7.4 build, source on 8.0 with the main build).

## Release checks

Before tagging, on top of CI:

```bash
dev/e2e.sh 40 && ENIGMIC_DEST_PHP74=1 dev/e2e.sh 40   # migration + monitoring, both builds
dev/e2e-ajax.sh                                        # the wizard's admin-ajax path
dev/compat-e2e.sh all                                  # against the Enigmic Migration v0.2.0 release, both directions
dev/update-test.sh install v0.2.0 && dev/update-test.sh takeover   # Site Tools over the real old plugin
```

## Local update test

Uses the `update` site (http://localhost:8083), where the plugin is installed from a release zip rather than mounted from this checkout.

```bash
dev/update-test.sh install v1.0.0   # install a release (v0.* tags install the old Enigmic Migration)
# publish a newer release, then:
dev/update-test.sh update           # force a check and update to the latest release
dev/update-test.sh takeover         # or: install this worktree's build over what's there
dev/update-test.sh reset            # remove the site
