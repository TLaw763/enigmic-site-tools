# Roadmap

Phases run in order. A phase ends when its **exit gate** is met and the owner accepts it.

## Phase 1: 1.0 release (done 2026-12-10)
Monitoring and migration in one plugin, upgrade path from the two older plugins, compatibility tests against the older version, public release with a tokenless updater.

## Phase 2: Rollout (current)
**Goal:** every maintained site runs Site Tools instead of the older plugins, and Enigmic Monitor reads it.
- T-001 installs, T-002 Monitor change.

**Exit gate:** no maintained site runs the older plugins; Monitor shows every site through Site Tools.

## Later
- Standalone installer ([SPEC §13](SPEC.md)).
