# Environment (machine facts)

Facts the assistant needs to build, test and run things on each machine. **No secrets.** No passwords, keys, tokens or serial numbers. Note *where* a secret lives (for example "API key is in `.env.local`, copied by the owner"), never its value.

The assistant fills this in during the bootstrap session with read-only version checks, and updates it whenever something changes.

---

## Machine: development laptop (Linux)

| Item | Value | Checked |
|---|---|---|
| Containers | Podman (no Docker); the e2e kit uses Docker-compatible shims kept outside git in `dev/bin/` | 2026-12-10 |
| PHP for tests | containers (`php:8.3-cli`); the platform is pinned to PHP 8.0.30 in `composer.json` | 2026-12-10 |

## Commands

| What | Command | Notes |
|---|---|---|
| Install | `composer install` | |
| Lint | `composer lint` | phpcs + phpstan |
| Test | `composer test` | unit + integration |
| End-to-end | `dev/e2e.sh` | needs the container kit; see `dev/` |
| Release | see [docs/RELEASING.md](../docs/RELEASING.md) | |
