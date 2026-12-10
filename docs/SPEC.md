# Enigmic Site Tools — Technical Specification

Status: Draft v0.3 · 2026-12-10. §0 describes the plugin as a whole (Site Tools 1.0); §1–§19 are the
Migration module's specification (Phase 1 implemented; see "Phase 1 as built" notes inline).

## 0. Modules

Enigmic Site Tools merges two earlier plugins into one install per maintained site: **Enigmic
Migration** (this repo up to v0.2.0) and **Enigmic Audit Helper** (`enigmic-monitor/apps/companion
plugin`, v1.0.0). One updater, one admin screen, one release.

```
Core\       Plugin (boot), Modules (switches), Requirements, Updater, Upgrade, Admin\Shell, Cli\ModulesCommand
Monitor\    Rest (/health, /audit), Auth (key), Collector, SiteToolsFacts, Admin (tab), Cli\Command
Migration\  everything in §1–§19
Shared\     Inventory (core, theme, plugins), Disk (capped directory sizes)
```

### 0.1 Compatibility contract

Kept exactly, so existing sites, Enigmic Monitor and older plugin versions keep working:

| Thing | Who depends on it |
|---|---|
| `GET enigmic/v1/health` (public) and `GET enigmic/v1/audit` (key), same response keys | Enigmic Monitor (reads `installed`, `version`, and the audit payload's top-level keys) |
| `X-Enigmic-Audit-Key` header, `Authorization: Bearer` fallback, option `enigmic_audit_api_key` | Keys already saved in Enigmic Monitor |
| Migration REST routes, HMAC signing, `PROTOCOL = 2`, `/inventory` wire format | Sites running Enigmic Migration v0.1.x / v0.2.x, as source or destination |
| Option `enigmic_source_keys`, data dir `wp-content/enigmic-data-*`, table prefixes `emt_` / `rb_` / `rbn_`, job state and journal format | Jobs and snapshots in progress; `rollback.php` pages already written |
| `wp enigmic …` migration commands | Scripts, runbooks |

Changed: plugin folder/file `enigmic-site-tools/enigmic-site-tools.php`, namespace `Enigmic\SiteTools\…`,
constants `ENIGMIC_ST_{VERSION,FILE,DIR,BUILD}`, release zips `enigmic-site-tools{,-php74}.zip`, a
top-level **Enigmic Site Tools** admin menu. `/health` reports `plugin: "enigmic-site-tools"`. It
deliberately does not list modules: it is public, and which sites have Migration on is nobody's
business but the monitor's (that goes in `/audit`, §0.6).

`dev/compat-e2e.sh all` migrates between Site Tools and the Enigmic Migration v0.2.0 release in both
directions.

### 0.2 Module switches

- **Monitor: always on** wherever the plugin runs (WordPress 5.8+; PHP 8.0+, or 7.4 with the PHP 7.4 build).
- **Migration: a switch** (option `enigmic_modules`), on the Overview tab or
  `wp enigmic modules enable|disable migration`. Off: its source API, wizard (admin-ajax and
  admin-post handlers), screens and `wp enigmic` migration commands are not registered.
  - Off on a fresh install. With no stored choice it is on where the site has used Migration before
    (an `enigmic_source_keys` option, or job history in the data dir).
  - Forced on, and refuses to switch off, while a job or an un-discarded snapshot exists (Undo and
    the emergency page must stay reachable).
  - Needs WordPress 6.4+ and a single site (`Core\Requirements`); elsewhere it shows as Unavailable
    with the reason. The plugin header says `Requires at least: 5.8` so monitoring installs there.

### 0.3 Upgrading from the old plugins (`Core\Upgrade`)

Runs once WordPress has saved Site Tools' activation (`activated_plugin`: some WordPress versions
write back the `active_plugins` list they read before the activation hook), and on `admin_init` while
an old plugin is still active:

1. Finds `enigmic-audit/enigmic-audit.php` and `enigmic-migration/enigmic-migration.php`, active
   **and installed** (a migration can leave a dangling `active_plugins` entry).
2. Waits while the old Enigmic Migration has a job running, waiting for confirm, or failed before the
   swap: both old plugins are left alone, a notice explains, and Site Tools' Migration module stays
   unloaded so the two never answer the same requests.
3. Otherwise deactivates them (never deletes), keeps `enigmic_audit_api_key` (creates one if
   missing), switches Migration on if Enigmic Migration was active, and says once that they can be deleted.

No data conversion: options, data dir and table names are shared. `rollback.php` pages are standalone.
Deleting Enigmic Audit Helper afterwards runs its `uninstall.php`, which deletes the shared key; Site
Tools saves it on `pre_uninstall_plugin` and restores it on `delete_plugin`.

Old installs don't auto-update into Site Tools (WordPress ties updates to the folder name): each site
gets Site Tools installed once by hand. `dev/update-test.sh install v0.2.0 && dev/update-test.sh takeover`
checks this against the real old plugin.

### 0.4 What a swap keeps of the destination

On top of `users` / `usermeta` (§6.3), `keep_tables` copies the destination's own `enigmic_*` options
(monitoring key, module switches) into the staged options table, so they go live in the same RENAME.
`enigmic_source_keys` is not kept: a freshly launched site must not keep serving as a source. The
source's `enigmic_*` options are never imported (`RowTransformer`).

### 0.5 Swaps between plugin versions

After the swap the destination's `active_plugins` is the source's. When the two sides run the family
under different files (Enigmic Migration vs Site Tools), that list doesn't name the destination's own
plugin, the next request doesn't load it, and the migration can't finish. So:

- the source exports `active_plugins` with every family file added (WordPress skips active entries
  whose files are missing), which keeps an Enigmic Migration v0.x destination loaded;
- a Site Tools destination stages `active_plugins` with its own file in and family entries that
  don't exist on it out (`Migration\Db\ActivePlugins`, applied in `keep_tables`).

### 0.6 `site_tools` facts in `/audit`

A key older monitors ignore: version and build, module state and Migration blockers, old plugins still
active, open connection keys (count, next expiry), a migration in progress (status, step, updated),
snapshots left on the server (per job: table bytes, file bytes counted up to a file cap and flagged
partial past it), and emergency restore pages in the web root (count, oldest). No key labels or
secrets and no emergency page names. Reporting never creates the data dir.

## 1. Purpose

Move single-site WordPress installs between hosts — primarily **WP Engine (staging/build) → client host (GoDaddy, Ionos, SiteGround, WHM/cPanel, others)** — when:

- We have **wp-admin access only** on the client host (no SSH, often no SFTP).
- Sites are **700 MB – 5 GB+**, mostly uploads.
- Hosts may block well-known backup/migration plugins by slug.
- The destination is usually an **existing live site being replaced** by a redesign, and real-world data on it (customers, orders, users, form entries) must survive.
- The client may ask to **roll back** after a successful launch.

### Non-goals (v1)

- Multisite (detected and refused).
- Hosts with no PHP outbound HTTP *and* no file upload access.
- Image optimisation / format conversion (we report on oversized images only).
- Managing client stores day to day.

### Requirements

- PHP **8.0+**, WordPress 6.4+, MySQL 5.7+ / MariaDB 10.3+.
- PHP `zlib`. No dependency on `exec`, `shell_exec`, `ZipArchive`, WP-CLI, or SSH.
- Destination can make outbound HTTPS requests (checked in preflight; otherwise use the standalone installer, §13).
- Operator is a developer with `manage_options` on both sites.

## 2. Terminology

| Term | Meaning |
|---|---|
| **Source** | Site the new build comes from (usually WP Engine). |
| **Destination** | Site being replaced (usually the client's live site). |
| **Job** | One migration run, identified by a job ID. |
| **Tick** | One bounded unit of work (≤ time budget) executed per HTTP request. |
| **Domain** | A named slice of data (e.g. *Orders*, *Users*) with an owner. |
| **Owner** | `source`, `destination`, or `merge` — whose copy of a domain wins. |
| **Temp tables** | Imported source tables under prefix `emt_<jobshort>_`. |
| **Snapshot** | The pre-swap destination: tables renamed to `rb_<jobshort>_`, files moved to the snapshot dir. |
| **Reserved range** | High ID range (default 10,000,000+) given to new rows on the source build (§7). |

## 3. Architecture

One plugin, `enigmic-migration`, with two roles chosen per job:

```
SOURCE (WP Engine)                          DESTINATION (client host)
┌────────────────────────────┐  signed GET  ┌─────────────────────────────────┐
│ REST: enigmic/v1/*         │ ◄─────────── │ Wizard (wp-admin, JS tick loop) │
│  - inventory               │              │ Job engine (state machine)      │
│  - manifest (files)        │ ───────────► │ Staging dir + temp tables       │
│  - files/bundle, files/range│  gzip chunks │ Ownership/merge engine          │
│  - db/schema, db/rows      │              │ Snapshot + swap + rollback      │
└────────────────────────────┘              └─────────────────────────────────┘
```

Design rules:

1. **Destination pulls.** Inbound uploads on shared hosts hit `upload_max_filesize`, `post_max_size`, and ModSecurity rules that block SQL in POST bodies. Outbound GETs avoid all three.
2. **Nothing on the live site changes until the swap.** Everything is staged first.
3. **Every step is resumable** and bounded by a time budget, so `max_execution_time = 30` hosts work.
4. **No giant archives.** The source streams chunks on demand; the destination writes files directly into the staging tree.
5. **Low footprint**: throttled, no background CPU hogs, neutral slug.

Companion standalone scripts (not plugins, so not subject to plugin blocklists):

- `installer.php` — offline package import (§13, phase 2).
- `rollback.php` — emergency rollback when WordPress won't boot (§11.4).

## 4. Connection & authentication

1. On the **source**, *Enigmic Migration → Use as source* generates a **connection key**: `enigmic1.` + `base64url(json{u: source_url, k: key_id, s: secret, e: expires})`. `secret` is 32 random bytes. Default expiry 24 h (4 h – 7 d), revocable. Stored in the non-autoloaded `enigmic_source_keys` option.
2. The developer pastes the key into the **destination's** *Migrate into this site* tab. One paste gives the destination both the source URL and the secret.
   *(Changed in Phase 1: the original draft had the destination generate the key, which needed the source URL entered separately.)*
3. Every request from destination → source is signed:
   ```
   X-Enigmic-Key: <key_id>
   X-Enigmic-Ts:  <unix seconds>
   X-Enigmic-Nonce: <16 random bytes hex>
   X-Enigmic-Sig: hex(HMAC-SHA256(secret, METHOD \n PATH \n sorted_query \n ts \n nonce))
   ```
   Source rejects if `|now - ts| > 300`, the nonce was seen in the last 10 min (transient cache), or the signature mismatches.
4. Source endpoints are **disabled when no valid key exists** (routes return 404).
5. **WP Engine caches REST GET responses.** Every request carries the nonce as a query param (`_n=`) as well as the header, and source responses send `Cache-Control: no-store, private`. Verified in the test plan.
6. If `/wp-json/` is blocked or rewritten on a host, fall back to `?rest_route=/enigmic/v1/...`.

## 5. Source endpoints (`enigmic/v1`)

All responses are gzip-encoded where large. JSON unless noted.

| Endpoint | Returns |
|---|---|
| `GET /handshake` | Plugin version, protocol version, PHP/WP/MySQL versions, table prefix, site/home URL, abs path, multisite flag. |
| `GET /inventory` | Plugins (slug, version, active), active theme + parent, enabled WC gateways + owning plugin, WC/HPOS settings, table list with row counts + sizes + primary keys, upload stats, reserved-range status. |
| `GET /manifest/build?id=&budget=&resume=` | Builds the file list resumably (source data dir), up to `budget` seconds per call. |
| `GET /manifest?id=&offset=&lines=` | Raw NDJSON lines `[path, size, mtime]` from a byte offset (gzip). The destination stores them verbatim, so byte offsets identify files in later requests. No hashes in the manifest (Phase 1); integrity is checked per transfer. |
| `GET /files/bundle?id=&offset=&count=` | Binary bundle (§5.1) of `count` manifest entries starting at `offset`, ≤ 32 MB uncompressed. Only manifest files can be served. |
| `GET /files/range?id=&offset=&start=&length=` | Raw byte range (≤ 16 MB) of the manifest entry at `offset`, with `X-Enigmic-Sha1/Size/Mtime`. |
| `GET /db/schema?suffix=` | `SHOW CREATE TABLE` output and primary key, by table suffix (only this site's tables). |
| `GET /db/rows?suffix=&after=&limit=&max_bytes=` | Gzipped NDJSON rows, **keyset pagination** by primary key, streamed unbuffered and capped by bytes. Tables without a PK use `LIMIT/OFFSET`. |
| `GET /media/usage` | Source-side media usage scan result (§9). |

Source chunk sizes adapt: the destination reports the elapsed time of each fetch and asks for bigger/smaller chunks (target ~5 s per request).

### 5.1 Bundle format

No ZipArchive dependency. A bundle is a gzip stream of records:

```
<header-json>\n<raw bytes, exactly header.size>
```

`header = {"p": "uploads/2025/03/a.jpg", "s": 48213, "m": 1712345678, "h": "<sha1>"}`. The destination verifies `h` per file and re-requests failures individually.

### 5.2 File scope

Root is `wp-content/`. The destination always keeps its own `wp-config.php`.

**WordPress core moves with the migration when the versions differ** (in either direction): the database comes from the source, so the destination must end up on the source's WordPress. A second manifest (scope `core`, root `ABSPATH`) lists an allowlist only (`CoreFiles`): `wp-admin/`, `wp-includes/`, and the core root files (`wp-load.php`, `wp-settings.php`, `xmlrpc.php`, …). Never sent or replaced: `wp-config.php`, `index.php` (unchanged for years, the file hosts and subdirectory installs customise), `.htaccess` / `.user.ini` / `php.ini` anywhere in the root or directly in `wp-admin/` / `wp-includes/` (the destination's copies are carried into the staged core), logs, and anything else in the web root. Core is staged in `<job>/core/`, swapped in the same journaled swap as `wp-content` (old core to `snapshots/<job>/core/`), and covered by Undo and automatic rollback. Preflight refuses up front if this host's PHP or MySQL is below what the source's WordPress requires (sent in the handshake from `wp-includes/version.php`), and probes `rename()` into `ABSPATH`. Postflight's first request on the new core checks `$wp_version` matches the source, otherwise the migration rolls back. Same version: core isn't touched.

Excluded always: `cache/`, `upgrade/`, `uploads/elementor/css/` (regenerated), `uploads/wc-logs/`, backup folders (`ai1wm-backups/`, `updraft/`, `backup*`, `*.wpress`, `*.zip` > 100 MB in uploads root — flagged, not silently dropped), `enigmic-*` data dirs.

WP Engine exclusions: `mu-plugins/wpengine-*`, `mu-plugins/wpe-*`, `mu-plugins/force-strong-passwords*`, `mu-plugins/slt-force-strong-passwords*`, `object-cache.php`, `advanced-cache.php`, `_wpeprivate/`.

Kept from destination (never overwritten): its `mu-plugins/` (host plugins like GoDaddy's system plugin live here), `object-cache.php`, `advanced-cache.php`, `db.php`, its copy of `plugins/enigmic-migration/`.

## 6. Destination job engine

### 6.1 State & storage

- Data dir: `wp-content/enigmic-data-<random32>/` with `index.php`, `.htaccess` (`Require all denied`), and `web.config`. The random name protects nginx hosts where `.htaccess` is ignored.
- Job state: `<datadir>/jobs/<job_id>/state.json` — step, cursors, plan, high-water marks, timings. **State lives in files, not the DB**, because the DB gets replaced mid-job.
- Lock: `<job_id>/lock` with PID-less timestamp lease (60 s) so two ticks never run at once (e.g. two open tabs).
- Log: `<job_id>/job.log` (JSONL), viewable and downloadable in the wizard.

### 6.2 Tick loop

The wizard page calls `POST admin-ajax.php?action=enigmic_tick` (admin-ajax is less often filtered than REST on shared hosts). Each tick:

1. Acquires the lease.
2. Computes budget = `min(20s, 0.6 × max_execution_time)`; memory ceiling 70 % of `memory_limit`.
3. Runs the current step until budget/memory is exhausted or the step completes.
4. Persists state and returns progress.

Closing the tab pauses the job; reopening resumes. No WP-Cron dependency (unreliable on low-traffic sites).

### 6.3 Steps

| # | Step | Touches live site? |
|---|---|---|
| 1 | `PREFLIGHT` — §6.4 | No |
| 2 | `INVENTORY` — fetch source inventory, scan destination | No |
| 3 | `READINESS` — plugin mismatch report (§10); blocks on unresolved 🔴 | No |
| 4 | `PLAN` — choose preset, resolve domain owners, media plan (§9), forms, users; review screen with counts | No |
| 5 | `FETCH_FILES` — manifest diff → bundles/ranges into `<job>/files/` | No |
| 6 | `FETCH_DB` — create temp tables from schema, stream rows in with prefix mapping + search-replace (§8) | No (new tables only) |
| 7 | `DRY_MERGE` — collision check, row counts per domain, disk check | No |
| 8 | **Confirm screen** — explicit go/no-go, shows rollback retention and disk usage | — |
| 9 | `MAINTENANCE_ON` — write the `mu-plugins/enigmic-maintenance.php` maintenance page (bypass cookie for the operator; self-expires after 4 h). Not WordPress's `.maintenance`, which also blocks admin-ajax and would stop the migration's own requests | **Yes** |
| 10 | `MERGE` — copy destination-owned data from live tables into temp tables (§7). *Phase 1 as built: `keep_tables` copies `users` and `usermeta` whole.* | Reads only |
| 11 | `SWAP_DB` — one `RENAME TABLE` statement: live → `rb_` prefix, temp → live prefix | **Yes** |
| 12 | `SWAP_FILES` — move live `themes/`, `plugins/`, `uploads/`, etc. into the snapshot dir; move staged dirs into place; restore kept destination media and files | **Yes** |
| 13 | `POSTFLIGHT` — §6.5 | Yes |
| 14 | `MAINTENANCE_OFF` + `VERIFY` — HTTP checks | Yes |

A failure in steps 1–10 leaves the live site untouched; temp tables and staging files are cleaned up (or kept for retry, operator's choice). A failure in 11–13 triggers **automatic rollback** (§11.1).

Steps 11 and 12 use `rename()`; preflight verifies the data dir and `wp-content` are on the same filesystem (a `rename` probe), otherwise files are copied with a disk check and the step becomes resumable copy-then-switch.

### 6.4 Preflight checks

- PHP ≥ 8.0, zlib, memory, `max_execution_time`, outbound HTTPS to source, signed handshake round trip.
- Not multisite (either side).
- WP core: same version, or the source's version can run here (PHP/MySQL) and `ABSPATH` is writable — then core moves too (§5.2).
- DB privileges: `CREATE`, `DROP`, `ALTER`, `INSERT`, `SELECT`, `INDEX`; test `RENAME TABLE` on a probe table.
- Disk: free ≥ `staging size + snapshot overhead + 10 %`. Free space is often not reported on shared hosts (`disk_free_space` disabled/inaccurate) — fall back to a 256 MB write probe and warn.
- Same-filesystem rename probe (§6.3).
- Table prefix differences recorded (§8.3).
- WooCommerce: §12.5.
- Reserved range present on source if the plan merges any domain (§7.2); warn and offer remap mode otherwise.

### 6.5 Postflight

- Ensure `enigmic-migration` is active in the new `active_plugins`.
- Flush rewrite rules, clear object cache, purge known host caches (SiteGround, LiteSpeed, GoDaddy, WP Engine-style headers) where APIs exist.
- Elementor: clear generated CSS (`Elementor\Plugin::$instance->files_manager->clear_cache()`), re-sync library.
- WooCommerce: run DB update if needed, regenerate product lookup tables, queue analytics re-import, clear `wc_*` transients.
- Reassign content authored by source users that weren't carried over (§12.3).
- Write `rollback.php` (§11.4).

`VERIFY` requests `/`, `/wp-login.php`, and (if WC) shop/cart/checkout/my-account page URLs with a cache-busting param; expects 200 and no PHP fatal markers. Results go in the report; failures prompt the operator to roll back.

## 7. Data ownership & merge engine

### 7.1 Domains

A domain is declared in a PHP registry (`plugin/src/Ownership/Registry/*.php`):

```php
'orders' => [
    'label'    => 'Orders, refunds, order notes',
    'default'  => 'destination',
    'requires' => ['plugin' => 'woocommerce'],
    'tables'   => ['wc_orders', 'wc_orders_meta', 'wc_order_addresses', /* ... */],
    'rows'     => [
        'posts'    => ['post_type' => ['shop_order', 'shop_order_refund', 'shop_order_placehold']],
        'comments' => ['comment_type' => ['order_note']],
    ],
    'children' => ['posts' => ['postmeta' => 'post_id'], 'comments' => ['commentmeta' => 'comment_id']],
],
```

- `tables`: whole tables owned by the domain.
- `rows`: row selectors inside shared tables (`posts`, `comments`, `options`, `terms`…).
- `children`: dependent rows that follow their parent (meta tables, term relationships).

Built-in domains (v1): `content` (default owner: source), `design_settings` (source), `users` (destination; §12.3), `orders`, `customers`, `payment_tokens`, `subscriptions`, `store_config`, `gateway_settings`, `products` (destination by default; per-project toggle), `reviews`, `form_entries` (§9.4), `scheduled_actions` (destination), `plugin_licenses` (destination), `media` (§9).

Unknown tables (not matched by any registry entry) are listed on the PLAN screen with a heuristic owner suggestion (e.g. a table whose plugin is active only on the destination → destination) and must be confirmed.

**Presets**: *Brochure — full replace* (everything source except users), *WooCommerce relaunch* (registry defaults), *Custom*.

### 7.2 Reserved ID range

The problem: new rows created on the build and on live during the build period receive the same auto-increment IDs.

On the source build, run **Reserve ID range** once at project start (wizard step on the source, re-checked every preflight):

- **Clone builds** (source started as a copy of live): set `AUTO_INCREMENT` to `10,000,000` on referenced-entity tables. Existing rows are shared ancestors; the owner's copy wins at merge.
- **Clean builds** (fresh WP install): also **renumber** the handful of rows already present (user 1, default posts/pages, any content created so far) into the reserved range, updating all references. A fresh install is small enough that this is safe.

Referenced-entity tables (IDs that other rows point to): `posts`, `users`, `comments`, `terms`, `term_taxonomy`, `wc_orders` (HPOS IDs come from the posts sequence via placeholders, but bump anyway), `woocommerce_order_items`, `woocommerce_payment_tokens`, `e_submissions`, `links`.

Surrogate-key-only tables (`postmeta.meta_id`, `usermeta.umeta_id`, `commentmeta`, `termmeta`, `wc_orders_meta`, `woocommerce_order_itemmeta`, `woocommerce_payment_tokenmeta`, `options.option_id`, `term_relationships`): **no range needed** — rows copied during merge are inserted **without** their surrogate key and get new ones. Nothing references these IDs.

**MySQL 5.7 caveat:** InnoDB resets `AUTO_INCREMENT` to `max(id)+1` on server restart. The reserve step therefore inserts an **anchor row** at the range start in `posts` (a non-public `enigmic_anchor` post type) and `comments` (an unapproved `enigmic_anchor` comment type) and re-checks/re-bumps every table in each preflight and via a daily check. Anchors are removed on the destination during POSTFLIGHT.

**Remap mode** (projects started without a reserved range): the merge engine re-keys incoming destination rows for `users` and `orders` domains only, rewriting known references (registry declares FK-like columns, including serialized/JSON meta values for known keys). Slower; flagged as such.

### 7.3 Merge algorithm (step `MERGE`)

All operations run **inside the destination's own database server** (`INSERT … SELECT` from live tables into temp tables), so destination-owned data never crosses the network.

For each domain with owner `destination`:

1. **Whole tables**: `DROP` the temp table, `CREATE TABLE emt_x LIKE wp_x`, `INSERT INTO emt_x SELECT * FROM wp_x` (chunked by PK for large tables).
2. **Row selectors**: `DELETE` matching rows (and their children) from the temp table; `INSERT … SELECT` matching rows from live; insert children without surrogate keys.
3. **Collision check** (also run in `DRY_MERGE`): before insert, `SELECT` any PK that would collide with a remaining temp row. Any collision aborts the job with a report — never overwrite silently.

For `merge` owners (uploads, users policy) see §9 and §12.3.

Afterwards: recompute `term_taxonomy.count`, update the `<prefix>user_roles` option and capability meta keys for prefix differences, and record **high-water marks** (max PK per table) in the job state for rollback carry-forward.

Maintenance mode is on only during `MERGE → SWAP_FILES` (target: minutes). Fetching is done beforehand while the live site runs normally.

## 8. Database import

### 8.1 Streaming

Rows arrive as NDJSON (one row per line, column → value; binary columns base64-tagged). They are written with multi-row prepared `INSERT`s of ≤ 1 MB (respecting `max_allowed_packet`, read at preflight). The charset/collation comes from the source schema, downgraded if the destination doesn't support it (e.g. `utf8mb4_0900_ai_ci` → `utf8mb4_unicode_520_ci` on MariaDB).

### 8.2 Search & replace (during import)

Pairs are built automatically from source/destination `home`/`siteurl`/ABSPATH:

- `https://old.tld` → `https://new.tld`, `http://old.tld`, protocol-relative `//old.tld`
- JSON-escaped variants `https:\/\/old.tld` (Elementor `_elementor_data`)
- URL-encoded variants `https%3A%2F%2Fold.tld`
- Absolute paths `/nas/content/live/site/` → destination ABSPATH

Algorithm per value:

1. If it is a serialized string, `unserialize($v, ['allowed_classes' => false])`, walk recursively (arrays, and `__PHP_Incomplete_Class` objects via array cast), replace in strings, re-serialize. Re-serializing an incomplete class preserves its original class name.
2. If unserialize fails on a value that looks serialized (already broken data), apply replacement and **repair string lengths** with a tokenizer; log the row.
3. Otherwise plain `str_replace` over all pairs.

Skipped: `posts.guid`, `users.user_pass`, binary columns, and columns registered as hashes/tokens.

### 8.3 Table prefix mapping

If prefixes differ, tables are renamed on import and these values are rewritten: option `<prefix>user_roles`, usermeta keys `<prefix>capabilities`, `<prefix>user_level`, `<prefix>user-settings`, `<prefix>user-settings-time`, `<prefix>dashboard_quick_press_last_post_id`, and any other usermeta/options keys starting with the source prefix.

## 9. Media handling

### 9.1 Usage scanner

Runs on both sites (source via `/media/usage`, destination locally) and builds `attachment_id → [referenced_by…]` plus `file_path → [referenced_by…]`.

References scanned:

- `posts.post_content` (attachment IDs in block attributes, `wp-image-N` classes, gallery shortcodes, raw upload URLs).
- `_thumbnail_id`, `_product_image_gallery`, `_elementor_data` (JSON: `id`/`url` pairs, background images), Elementor page settings and kit settings.
- Options and theme mods (logos, site icon, customizer images), widgets, nav menu meta.
- Term meta (`thumbnail_id` for product categories).
- WooCommerce downloadable files (`_downloadable_files`), `uploads/woocommerce_uploads/`.
- Elementor form uploads (`uploads/elementor/forms/`).
- Generated image sizes are grouped with their original attachment.

Each reference is `certain` (by ID) or `uncertain` (filename/URL match only).

### 9.2 Media plan options (wizard)

| Option | Result in `uploads/` |
|---|---|
| **Fresh library** (recommended for redesigns) | All source media + destination media referenced by any destination-owned domain (products, orders/downloads, form uploads, user avatars). |
| **Merge everything** | Union of both. |
| **Review list** | Fresh library + operator-ticked extras; sortable by size, age, folder; `uncertain` items pre-ticked. |

Attachment **posts** follow the files: destination attachments kept by the plan are carried as rows with the `media` domain; the rest are not inserted.

### 9.3 Path conflicts

Same path, same hash → one copy. Same path, different hash → if referenced by destination-owned data, keep the destination file and **block** for operator decision on the source file (rare; mostly clone builds where the design team replaced a file in place). Listed on the PLAN screen.

### 9.4 Reversibility & reports

- Media not carried forward stays in the snapshot until retention expires (§11.3).
- **404 report** (CSV): public URLs of destination media and posts not carried forward, for redirect planning.
- **Oversized images report** (source only, optional): files > 500 KB or > 2560 px, sorted by size, with the pages using them.

### 9.5 Form entries

Elementor Pro tables (`e_submissions`, `e_submissions_values`, `e_submissions_actions_log`) and other known form plugins (Gravity Forms `gf_*`, WPForms `wpforms_*`, Flamingo post types) are the `form_entries` domain:

- **Keep** (default when the plugin exists on the new build): destination entries carried into the new site; source test entries dropped.
- **Archive** (default when the form plugin is being dropped): export to CSV per form into the snapshot dir + offer a download; not carried.
- **Discard.**

## 10. Plugin mismatch / launch readiness

Runs as part of every job (step `READINESS`) and on demand from the source ("Check against live" — read-only connection). Output: an on-screen report plus Markdown/JSON export.

Signals:

- `get_plugins()` + active plugins with versions on both sides.
- Enabled WooCommerce gateways on the destination (`WC()->payment_gateways()->payment_gateways()`, `enabled === 'yes'`), mapped to the owning plugin via `ReflectionClass::getFileName()`.
- Custom tables with rows, mapped to plugins (registry + prefix heuristics).
- Pending Action Scheduler actions grouped by hook prefix → plugin.
- Gateway account identifiers (Stripe account ID / publishable key prefix, PayPal merchant ID) compared between sides.
- Premium license options (registry of known license option keys: Elementor Pro, Gravity Forms, WC extensions, etc.).

| Level | Condition | Resolutions |
|---|---|---|
| 🔴 Blocking | Destination-only plugin that is a gateway, subscriptions/memberships/bookings, shipping, tax, or invoicing plugin | *Carry from destination* (plugin files + its options + tables become destination-owned) · *Install on source & re-check* · *Acknowledge drop* (typed confirmation) |
| 🔴 Blocking | Destination-only plugin with data (tables with rows / pending actions) | Same, plus *Export data then drop* |
| 🟠 Warn | Version mismatch (strict: WooCommerce and WC extensions must match major.minor) | Update one side · *Proceed anyway* (not allowed for WC DB version mismatch) |
| 🟠 Warn | Gateway account mismatch | Keep destination settings (default) |
| 🟠 Warn | License mismatch | Keep destination license (default) |
| ⚪ Info | Other differences | — |

## 11. Rollback

### 11.1 Automatic (failed swap)

`SWAP_DB` is a single multi-table `RENAME TABLE` (atomic in MySQL/MariaDB). If `SWAP_FILES` or `POSTFLIGHT` fails, the engine reverses the file moves (recorded in a move journal in the job state) and runs the reverse `RENAME TABLE`. The maintenance file stays until reversal finishes.

### 11.2 Manual rollback (after a successful launch)

Available from *Enigmic → Snapshots* for any snapshot within retention.

Rollback is **the same merge with roles reversed**:

- Design/content domains come from the **snapshot** (old site).
- Destination-owned domains come from the **current live tables** (orders, customers, users, payment tokens, subscriptions, reviews, form entries, scheduled actions) — including rows created and *updated* since launch.

ID safety: after launch, new rows get IDs above the source's reserved range (the merged tables' `AUTO_INCREMENT` is ≥ 10M), so they never collide with the old site's rows.

Before running, the wizard shows exactly what carries back and what is lost (e.g. "3 pages edited since launch will revert; 41 orders, 12 new customers carry back"). The current site is itself snapshotted first, so a rollback can be rolled back.

### 11.3 Snapshot storage & retention

- Tables: `rb_<jobshort>_*` in the same DB. Files: `<datadir>/snapshots/<job_id>/` (moved, not copied).
- `snapshot.json`: job ID, timestamps, table list, file move journal, high-water marks, plugin list, domain plan.
- Retention per job (default 30 days). Dashboard notice shows snapshots and disk used. Expiry purges after a 7-day warning notice; manual purge any time.
- Snapshots are stored on the client host. Preflight warns when disk can't hold staging + snapshot.

### 11.4 Emergency rollback (`rollback.php`)

- Written to ABSPATH as `enigmic-rollback-<random>.php` at **MAINTENANCE_ON**, before anything on the live site changes and before the first request that runs the migrated site's code (writing it at POSTFLIGHT would miss exactly the case it exists for: postflight is the first request that loads the new code). The link is created when the job reaches CONFIRM, so the wizard shows it on "Ready to go live" for the operator to save, and again after launch. `wp enigmic status` prints it too.
- The link is `<siteurl>/enigmic-rollback-<random>.php#<code>`. The page only acts on a POST of the code (the fragment fills the form and is never sent to the server, so the code stays out of access logs, and link scanners can't trigger a restore). The page holds only `password_hash(code)`; the code itself is kept in the job state so the wizard can show the link again.
- Standalone: built by copying `Rollback/Emergency.php` (no WordPress, shared with Undo) and `Db/TableNames.php` into one file. Reads the job state and journal from the data dir, and DB credentials by parsing `wp-config.php` with the PHP tokenizer (without executing it); if that doesn't reproduce this site's `DB_*` constants (getenv(), includes), the page stores the login itself. It takes the job lock, reverses the move journal, runs the reverse `RENAME TABLE` for the **immediate** snapshot (a plain restore, no carry-forward — for "the site is down" emergencies only; orders since launch end up in the `rbn_` tables and can be carried later via 11.2), turns maintenance off, and drops a one-shot mu-plugin that flushes the object cache and page caches on the restored site's first request. It then deletes itself.
- Removed with its snapshot: on undo (wizard, CLI, automatic rollback), discard, and cancel.

## 12. WooCommerce specifics

### 12.1 Domains & tables

- **orders**: HPOS tables `wc_orders`, `wc_orders_meta`, `wc_order_addresses`, `wc_order_operational_data`; legacy posts `shop_order`, `shop_order_refund`, `shop_order_placehold` + postmeta; `woocommerce_order_items`, `woocommerce_order_itemmeta`; comments `order_note`; `woocommerce_downloadable_product_permissions`, `wc_download_log`; analytics `wc_order_stats`, `wc_order_product_lookup`, `wc_order_tax_lookup`, `wc_order_coupon_lookup` (copied, then re-imported in postflight).
- **customers**: `wc_customer_lookup` (+ users domain).
- **payment_tokens**: `woocommerce_payment_tokens`, `woocommerce_payment_tokenmeta`.
- **subscriptions** (WC Subscriptions): posts/HPOS rows of type `shop_subscription` and their meta, related order links.
- **scheduled_actions**: `actionscheduler_actions`, `actionscheduler_claims`, `actionscheduler_groups`, `actionscheduler_logs` — whole tables from destination (renewal schedules live here; plugins re-register their recurring actions on init).
- **store_config**: tax rates (`woocommerce_tax_rates`, `woocommerce_tax_rate_locations`), shipping zones (`woocommerce_shipping_zones`, `_zone_locations`, `_zone_methods`), store email options, `wc_webhooks`, `woocommerce_api_keys`.
- **gateway_settings**: gateway option rows (registry: Stripe, PayPal Payments, legacy PayPal Standard; exact option keys verified against current plugin versions during phase 3).
- **products** (default destination, toggle): `product`, `product_variation`, `shop_coupon` posts + meta; product taxonomies (`product_cat`, `product_tag`, `product_type`, `product_visibility`, `product_shipping_class`, `pa_*`) terms/term_taxonomy/termmeta/relationships; `wc_product_meta_lookup`, `wc_product_attributes_lookup`, `woocommerce_attribute_taxonomies`, `wc_reserved_stock`.
- **Dropped**: `woocommerce_sessions`, `wc_rate_limits` (emptied).
- **Source-owned but validated**: WC page options (`woocommerce_shop_page_id`, `_cart_page_id`, `_checkout_page_id`, `_myaccount_page_id`, `_terms_page_id`) must point to existing pages in the merged result.

### 12.2 Stripe & PayPal

Saved methods are gateway references, not card data. They keep working only if the merged site uses the **same gateway account** — hence `gateway_settings` is destination-owned and the readiness check compares account identifiers. Stripe customer IDs are usermeta and come with the users domain. Test plan includes a live-mode-equivalent check in Stripe test mode: saved card checkout + subscription renewal after migration.

### 12.3 Users

- All destination users and usermeta are kept (passwords, roles, 2FA, application passwords, gateway customer IDs). The destination keeps its `wp-config.php` salts; users are logged out once due to session tokens resetting.
- Source users: matched by `user_email`.
  - Email exists on destination → destination row wins.
  - Otherwise, per job: **don't carry** · **carry** · **carry and expire after N days** (usermeta `_enigmic_expires`; a daily check deletes them, reassigning content to a chosen user).
- Content authored by source users that aren't carried is reassigned to a chosen destination user (default: the operator's matching account, else the first administrator).

### 12.4 Staging sanitizer (live → WP Engine copies)

Available as a button on any site ("Make this a safe staging copy") — usable after WP Engine's own migrator too — and automatic for live → source clones in phase 3:

- Disable or switch WC gateways to test mode (Stripe, PayPal).
- Force WC Subscriptions staging mode (site URL lock mismatch) so renewals are not processed.
- Pause pending store-related Action Scheduler actions.
- Pause `wc_webhooks`.
- Block outgoing mail via a `pre_wp_mail` filter in a small mu-plugin, logging suppressed messages.
- Optional: copy only administrator/editor users from live (no customer PII on staging).

### 12.5 WooCommerce preflight

- WC versions match major.minor; WC DB version matches.
- HPOS enabled on both or neither; sync mode settings match.
- Gateway and extension plugins present on both (else readiness 🔴).
- Products owner choice made explicitly when both sides have products.

## 13. Standalone installer (phase 2)

For hosts where the plugin can't run (blocked, or a fresh account with no WordPress) but file upload exists.

1. Source: *Export package* → `package-<id>-partNN.emp` (≤ 256 MB parts, same bundle format + NDJSON DB chunks) and `enigmic-installer-<random>.php`.
2. Upload both via cPanel File Manager/SFTP; open the installer URL; enter the package password shown on export.
3. Installer runs the same tick engine (bundled copy of the job engine with a minimal bootstrap) and the same staging/snapshot/swap logic. If WordPress is absent, it installs core from the package and writes `wp-config.php` from entered DB credentials.
4. Self-deletes on completion.

## 14. Security

- All admin actions: `manage_options` + nonce; Migration is unavailable on multisite.
- Monitoring endpoint: `/health` is public and reveals only that Site Tools is installed and its
  version. `/audit` is read-only, needs the site's 32-character key (`hash_equals`, header or Bearer;
  401 without one, 403 for a wrong one), and returns no secrets (§0.6). The key is regenerated from the
  Monitoring tab or `wp enigmic monitor key --regenerate`; it survives migrations (§0.4) and the
  deletion of the old Audit Helper (§0.3).
- A monitored-only site carries the migration code on disk, but with Migration off nothing of it is
  registered (§0.2), and even with it on the source API answers only while a connection key is active.
- Source endpoints: HMAC (§4); disabled without an active key; rate limited.
- Data dir random-named and deny-protected; temp tables and staging files deleted after success (snapshots retained per policy).
- No secrets in `state.json` beyond the connection key, which is deleted when the job completes.
- `rollback.php` and the installer require tokens and self-delete.
- Packages (phase 2) are encrypted with libsodium (`sodium_crypto_secretstream`, PHP built-in) using a password-derived key.

## 15. Host compatibility notes

| Host | Notes to verify |
|---|---|
| WP Engine (source) | REST GET caching (§4), 60 s request limit, `_wpeprivate`, mu-plugin exclusions. |
| GoDaddy (managed WP & cPanel) | System mu-plugin (keep), aggressive caching, low `max_execution_time`. |
| Ionos | Low memory limits, `disk_free_space` sometimes disabled. |
| SiteGround | SG Optimizer caches (purge in postflight), SG Security may block REST/admin-ajax patterns. |
| WHM/cPanel | ModSecurity variants; LiteSpeed cache. |
| Web Hosting Canada | Reported to block plugin settings pages — test admin-ajax and our admin page slug. |

## 16. Repository layout

```
enigmic-site-tools/
├── plugin/                       # everything that ships (the release zip is this folder + vendor/)
│   ├── enigmic-site-tools.php    # plugin header, bootstrap, PHP version guard
│   ├── src/
│   │   ├── Core/                 # boot, modules, requirements, updater, upgrade path, admin shell (§0)
│   │   ├── Monitor/              # /health, /audit, key, collector, site_tools facts (§0)
│   │   ├── Shared/               # inventory, disk sizes (§0)
│   │   └── Migration/            # this spec's §1–§19; planned subfolders below are as in Phase 1+
│   │       ├── Plugin.php        # the module's boot (only when switched on)
│   │       ├── Admin/            # wizard, snapshots, readiness, connections screens
│   │       ├── Api/              # source REST endpoints, HMAC auth
│   │       ├── Transport/        # HTTP client, bundle codec, adaptive chunking
│   │       ├── Job/              # state, lease lock, tick runner, steps/*
│   │       ├── Db/               # schema, row streamer, importer, search-replace, prefix map
│   │       ├── Ownership/        # registry/*, planner, merge engine, collision check, id range
│   │       ├── Media/            # usage scanner, plan, 404/oversize reports
│   │       ├── Readiness/        # plugin mismatch checks
│   │       ├── Rollback/         # snapshots, carry-forward, retention
│   │       └── Woo/              # WC-specific preflight, postflight, sanitizer
│   ├── standalone/               # rollback.php, installer.php templates
│   └── assets/                   # wizard JS/CSS (no build step for v1; vanilla JS)
├── tests/                        # PHPUnit (unit + integration)
├── dev/                          # local Docker sites, e2e scripts
├── bin/build.sh                  # release zip
├── docs/
├── composer.json                 # runtime + dev deps (build installs --no-dev into the zip)
└── .github/workflows/            # lint, test, release zip
```

Namespace `Enigmic\SiteTools\` (own PSR-4 autoloader in `src/autoload.php`; Composer supplies only the update checker, shipped in the release zip), prefix `enigmic_`. Coding standard: WPCS via PHPCS, PHPStan level 6. License GPL-2.0-or-later.

### Updates from GitHub

- [YahnisElsts/plugin-update-checker](https://github.com/YahnisElsts/plugin-update-checker) against **GitHub Releases** of `TLaw763/enigmic-site-tools`, using the release zip asset built by CI (each build updates only from its own zip).
- Site Tools goes on every maintained site, so its release repo is **public** and sites need no token. `ENIGMIC_GITHUB_TOKEN` in `wp-config.php` is optional (GitHub's API rate limit, or a private fork).
- Release flow: tag `vX.Y.Z` → CI builds `enigmic-site-tools.zip` and `enigmic-site-tools-php74.zip` (composer `--no-dev`, excludes tests/docs) → attaches both to the release.

## 17. Build order

| Phase | Scope | Exit criteria |
|---|---|---|
| **0. Scaffold** | Plugin skeleton, autoload, admin menu, CI (lint, PHPUnit, release zip), GitHub updater | Installs and self-updates from a test release |
| **1. Transport + full replace** | Connection/HMAC, source endpoints, job engine, files + DB fetch, search-replace, prefix mapping, staging, swap, automatic rollback, WPE exclusions, postflight, verify | 5 GB brochure site WPE → GoDaddy/SiteGround/Ionos with `max_execution_time=30`, resumes after killed tab |
| **2. Snapshots & rollback UI** | Snapshot retention, manual rollback (no carry-forward yet), `rollback.php` | Rollback a launched site to the previous one |
| **3. Ownership engine + Woo + users** | Registry, reserved ID range (clone + clean), merge, collision check, users policy, WC domains, Stripe/PayPal, readiness report, carry-forward rollback, sanitizer | WooCommerce relaunch test (§18) passes |
| **4. Media & forms** | Usage scanner, media plans, 404/oversize reports, form entries keep/archive/discard | Fresh-library migration of a 5-year-bloat site, nothing referenced is lost |
| **5. Standalone installer** | Package export, `installer.php`, fresh-host install | Install on a host with the plugin blocked |
| **6. Reverse direction** | Client host → WPE using the same pair | WHC-style host → WPE |

Phases 3 and 4 can swap order if media cleanup is needed sooner than WooCommerce merges.

## 18. Test plan

**Fixtures** (scripted, reproducible):

1. Brochure, clean build, Elementor, ~200 MB → synthetic 5 GB uploads.
2. Elementor clone build with prefix mismatch (`wp_` → `wpx_`).
3. WooCommerce HPOS + Stripe (test mode) with saved cards, 500 orders.
4. WooCommerce legacy storage + PayPal Payments + WC Subscriptions.
5. Five-year media bloat: 20k attachments, 10 % referenced.

**Scenarios**:

- Orders placed on live *during* the fetch phase are present after launch.
- Saved Stripe card checkout and subscription renewal work after migration and after rollback.
- Client admin logs in with their existing password after launch; agency user expires on schedule.
- Kill the tab / PHP process mid-step at every step → resume succeeds.
- Inject failures in SWAP_FILES and POSTFLIGHT → automatic rollback leaves the original site intact.
- Disk fills during fetch → clean abort, live untouched.
- `max_execution_time=30`, `memory_limit=128M`, `upload_max_filesize=2M`, ModSecurity CRS enabled.
- WP Engine REST cache doesn't serve stale chunks.
- Readiness flags a missing gateway plugin and blocks.
- Fresh-library media plan keeps all product images, downloads, and form uploads.
- Manual rollback after 1 week with new orders/customers → carried back, nothing lost.

**Verification** after every scenario: row counts per domain, checksum of owned tables, file manifest diff, HTTP checks, PHP error log scan.

## 19. Open risks

- **Host-level blocking** beyond slug lists (e.g. WAF rules on admin-ajax). Mitigation: standalone installer; per-host notes in §15.
- **Third-party plugins with undeclared tables/relations** — unknown tables require explicit owner choice; remap mode is limited to users/orders.
- **Gateway option keys change** between plugin versions — registry is versioned and verified in CI fixtures.
- **Disk quotas** on shared hosts for 5 GB + snapshot — preflight warning; fresh-library media plan reduces size significantly.
- **Token on client servers** for private updates — scoped read-only token, rotation.
