# Changelog

## 1.0.0 (2026-12-10)

**Enigmic Site Tools**: Enigmic Migration and Enigmic Audit Helper merged into one plugin.

### Added

- **Monitoring module, always on**: the Enigmic Monitor endpoint, moved from Enigmic Audit Helper 1.0 with the same routes, key and payload. `/health` is public; `/audit` needs the key (`X-Enigmic-Audit-Key` or `Authorization: Bearer`). New Monitoring tab and `wp enigmic monitor key [--regenerate]`.
- A `site_tools` section in `/audit`: module state, old plugins still active, open connection keys (count, next expiry), a migration in progress, snapshots left on the server with their size, and emergency restore pages in the web root. No key labels and no emergency page names.
- **Module switches**: Migration is off on a fresh install. Switch it on from **Overview** or with `wp enigmic modules enable migration` (`list`, `disable`). It is on where Enigmic Migration was in use, and stays on while a migration or snapshot is on the site.
- A top-level **Enigmic Site Tools** admin menu: Overview (modules, updates), Monitoring, and the migration tabs when Migration is on.
- Taking over from the old plugins: activating Site Tools deactivates Enigmic Audit Helper and Enigmic Migration (it doesn't delete them), keeps the monitoring key, and waits if the old Enigmic Migration is mid-migration. Deleting Enigmic Audit Helper afterwards no longer removes the shared key.

### Changed

- Plugin folder and file `enigmic-site-tools/enigmic-site-tools.php`; release zips `enigmic-site-tools.zip` and `enigmic-site-tools-php74.zip`; updates from the public `TLaw763/enigmic-site-tools` repo, with no token needed.
- Installs on WordPress 5.8+ (monitoring); Migration still needs WordPress 6.4+ and a single site.
- A migration keeps the destination's monitoring key and module switches, and no longer carries the source's connection keys into the launched site.
- License: GPL-2.0-or-later.

### Fixed

- Migrations between Enigmic Migration v0.x and Site Tools: the destination's own plugin stays active after the swap (each side's `active_plugins` now names both plugin files).
- The data directory was not found when the WordPress path contained glob characters such as `[`.

### Compatibility

Same transfer protocol (2) as Enigmic Migration v0.1.x / v0.2.x: either can be the source or the destination. Old installs don't update into Site Tools on their own; install it once on each site.

## Enigmic Migration (before the merge)

### 0.2.0 (2026-11-25)

- Emergency restore page: a standalone `enigmic-rollback-<random>.php` in the web root, written before the swap, that puts the previous site back without loading WordPress (for a new site that fatals). Removed on undo or discard.

### 0.1.2 (2026-11-25)

- Author headers set to Enigmic.

### 0.1.1 (2026-11-25)

- HTTP 429 from the source host: the job waits (30 s doubling to 5 min, or `Retry-After`) instead of failing, and gives up after 30 minutes asking for the destination's IP to be allowed.

### 0.1.0 (2026-11-25)

- First migration release: signed pull transfer, staged files and database import with search and replace, WordPress core moves when versions differ, atomic swap under maintenance mode, Undo and Discard, WP-CLI, PHP 7.4 build. Transfer protocol 2.
