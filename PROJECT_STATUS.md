# Project status

> One screen. The assistant updates it whenever the state changes. Details live in the linked files.

**Last updated:** 2026-12-25

| | |
|---|---|
| **Project** | Enigmic Site Tools: a WordPress maintenance plugin with always-on monitoring and an opt-in host-to-host migration module |
| **Status** | v1.0.0 released 2026-12-10 |
| **Phase** | Rollout to maintained sites ([roadmap](docs/roadmap.md)) |
| **Stack** | PHP 8.0+ (a PHP 7.4 build is published too), WordPress 6.4+, Composer, PHPUnit, PHPCS, PHPStan (D-005) |
| **Runs on / hosting** | Installed on each maintained WordPress site; releases on GitHub with a self-updater |
| **Repo** | [TLaw763/enigmic-site-tools](https://github.com/TLaw763/enigmic-site-tools) (public, GPL) |

## In flight
- _none_

## Next up (top 3; full list in [tracker](docs/tracker.md))
1. T-002: Enigmic Monitor change for Site Tools (UI strings, retire the companion plugin, mirror paths)
2. T-003: stop the self-updater's harmless 404 (it looks for the plugin header at the repo root)

Can't start yet: T-001, install Site Tools on the sites still running the two older plugins (waits on the owner, below).

## Waiting on the owner
- T-001: which sites, and access to them

## Known risks
- Migration swaps a live site; it stays off until switched on per site, and every swap keeps a snapshot for Undo plus an emergency restore page.
