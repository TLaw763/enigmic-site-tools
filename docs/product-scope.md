# Product scope

> Filled in during the bootstrap session. The assistant checks new requests against **Non-goals** and pushes back (AGENTS.md §3) when a request crosses one.

## Problem
Maintained WordPress sites need monitoring and, sometimes, a move between hosts with only wp-admin access. Two separate plugins did this before; Site Tools does both.

## Users
The maintainer of a set of client WordPress sites (single-site installs), and the Enigmic Monitor service that reads each site.

## What it does (in scope)
See [README](../README.md) and [SPEC](SPEC.md): a read-only monitoring endpoint, and an opt-in migration module (signed HTTPS pull, staged, short final swap, Undo snapshot, emergency restore page).

## Non-goals
Multisite. SSH or file uploads for migration.

## Success criteria
_How we know it works and is worth it. Concrete: time saved, errors avoided, number of users, response times._

## Constraints
_Budget (free tiers?), deadline, licensing, client rules, platforms that must be supported._

## What exists already
_Code, designs, notes and older projects this builds on, with paths or links. For each older project: **feature reference only** (new code is written from scratch) or **code source** (code may be reused). Recorded as a decision._

## Open questions
_Move each one to the decision register once it's a real choice._
