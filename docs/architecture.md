# Architecture

The full design is in [SPEC.md](SPEC.md) (architecture §3, connection §4, endpoints §5, job engine §6, data ownership §7, rollback §11, security §14, repo layout §16). This page is the short version.

## Overview
One WordPress plugin with modules: **Monitoring** (always on, read-only `enigmic/v1` endpoints for Enigmic Monitor) and **Migration** (off until switched on). For a migration the destination site pulls chunked files and database rows from the source over signed HTTPS, stages everything, and swaps at the end.

## Components
`plugin/` (the plugin), `tests/` (unit and integration), `dev/` (container-based e2e kit: two WordPress sites, compatibility and update tests), `bin/` (build and the PHP 7.4 downgrade), `docs/` (SPEC, RELEASING).
