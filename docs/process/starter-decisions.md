# Starter decisions

Decisions most projects face early. At bootstrap, take them one at a time in the format from [decisions.md](decisions.md), sharpen the recommendation with the interview answers, and record each in the [register](../decision-register.md). Drop any that don't apply; add ones this project needs. For an existing repo, record what's already in place as `Accepted` ("already in place, found in …") and ask only about the rest.

## D-001
**Stack: language, framework, main libraries.**
Ask what the owner already knows and what the project must integrate with. Prefer what the owner can maintain without you. Results in: everything downstream (hosting, testing, hiring, handover). Cost to reverse: high once there's real code. Write an ADR.

## D-002
**Where it runs: hosting, deployment, environments.**
Options usually include a managed platform (deploy from `main`), a server the owner runs, or local-only. Ask about budget (D-007), uptime needs and who deploys. Results in: deploy steps in `context/environment.md`, CI shape, who can ship. Cost to reverse: medium.

## D-003
**Data: what is stored, where, and who owns it.**
None, files, a database, a third-party service. Ask about personal data and backups. Results in: schema and migrations work, backup and restore steps, privacy obligations. Cost to reverse: high once real data exists. Write an ADR if anything persists.

## D-004
**Repo layout: one repo or several.**
Default: one repo with code and docs together, so a change and its docs ship in one PR. Split only when parts deploy or are owned separately. Cost to reverse: medium.

## D-005
**Testing strategy.**
Which layers exist (unit, integration, end-to-end, manual) and which ones the assistant can run alone. Results in: what "verified" means in every PR (see [testing-and-verification.md](testing-and-verification.md)). Cost to reverse: low, but expensive to add late.

## D-006
**Where work items are tracked.**
Default: `docs/tracker.md` is canonical, so every session and every tool sees the same list. GitHub Issues or another tool only if other people need to file items; then say which one wins. Cost to reverse: low.

## D-007
**Budget and paid services.**
Default: free tiers only, and the assistant names the cost and the free alternative before suggesting anything paid. Results in: hosting, CI minutes and service choices. Cost to reverse: low.

## D-008
**Visibility and licence.**
Private, public (portfolio, open source) or owned by a client. Public means checking for secrets and client names before every push, and choosing a licence. Client-owned means agreeing who holds the repo. Cost to reverse: public → private doesn't un-publish anything.

## D-009
**Who takes it over, if anyone.**
Nobody (owner keeps it), a client's team, another developer, or future assistant sessions only. Results in: how deep `docs/handover/` goes and when the clean-room check runs. Usually deferred until the shape is clear; decide before the release phase.
