#!/usr/bin/env bash
# Checks that the project's context files exist and are consistent.
# Run locally before committing and in CI. Exits non-zero on any problem.
set -u
cd "$(dirname "$0")/.." || exit 1

fail=0
err() { echo "FAIL: $*"; fail=1; }
ok()  { echo "ok:   $*"; }

required=(
  AGENTS.md CLAUDE.md PROJECT_STATUS.md
  context/SESSION-HANDOFF.md context/working-rules.md context/environment.md context/gotchas.md context/lessons.md
  docs/decision-register.md docs/tracker.md docs/product-scope.md docs/architecture.md docs/roadmap.md
  docs/handover/README.md
  scripts/next-task.sh scripts/archive.sh
)
for f in "${required[@]}"; do
  [ -f "$f" ] && ok "$f exists" || err "$f is missing"
done

# Unique IDs: an ID in the first table column, e.g. "| D-001 |"
# or, for a renamed task, "| APP-PAY-05 (was T-012) |".
check_unique() {
  local file=$1 pattern=$2 dups
  dups=$(sed -nE "s/^[|] *($pattern) *([(][^|]*)?[|].*/\1/p" "$file" 2>/dev/null | sort | uniq -d)
  if [ -n "$dups" ]; then err "duplicate ids in $file: $(echo $dups)"; else ok "ids unique in $file"; fi
}
check_unique docs/decision-register.md 'D-[0-9]+'
check_unique docs/tracker.md '[A-Z][A-Z0-9]+-[A-Z]+-[0-9][0-9]+[a-z]?([.][0-9]+[a-z]?)?|T-[0-9]+'
[ ! -f docs/findings.md ] || check_unique docs/findings.md 'F-[0-9]+'
dups=$(grep -oE '^### R-[0-9]+' context/working-rules.md 2>/dev/null | sort | uniq -d)
[ -n "$dups" ] && err "duplicate rule ids: $dups" || ok "R ids unique"

# The handoff must keep its "First thing next session" section and a Last updated line.
grep -q '^## First thing next session' context/SESSION-HANDOFF.md || err "handoff lacks '## First thing next session'"
grep -q '^\*\*Last updated:\*\*' context/SESSION-HANDOFF.md || err "handoff lacks a '**Last updated:**' line"
grep -q '^\*\*Last updated:\*\*' PROJECT_STATUS.md || err "PROJECT_STATUS.md lacks a '**Last updated:**' line"

# Keep the handoff short: at most 2 session blocks (### YYYY-MM-DD ...) outside comments.
blocks=$(awk '/<!--/{c=1} /-->/{c=0; next} !c && /^### [0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]/' context/SESSION-HANDOFF.md | wc -l | tr -d ' ')
if [ "$blocks" -gt 2 ]; then err "handoff has $blocks session blocks; move older ones to docs/archive/"; else ok "handoff has $blocks session block(s)"; fi

# The tracker: every status is a known one, and done tasks are under Done.
if [ -f docs/tracker.md ] && [ -f scripts/next-task.sh ]; then
  if out="$(bash scripts/next-task.sh --check 2>&1)"; then ok "tracker statuses are known, and done tasks are under Done"; else fail=1; fi
  [ -z "$out" ] || printf '%s\n' "$out"
fi

# Notes that grow too big stop being read properly: 8 KB each, for the handoff and every open task's note.
max=8192
for f in context/SESSION-HANDOFF.md docs/tasks/*.md; do
  [ -f "$f" ] || continue
  size=$(wc -c < "$f" | tr -d ' ')
  if [ "$size" -gt $max ]; then err "$f is $size bytes (limit $max): keep what the next session needs; move lasting facts to the register or gotchas, and history to docs/archive/"; else ok "$f is $size bytes"; fi
done

# A large plan starts with the grill: the plan says when it was, or why it isn't needed.
for f in docs/phases/*.md; do
  [ -f "$f" ] && grep -qE '^- [*][*]Grill:[*][*] *(<.*)?$' "$f" || continue
  err "$f: its Grill line isn't filled in (docs/process/grill.md)"
done

# No obvious secrets in tracked text files.
if git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
  if git ls-files -z | xargs -0 grep -IlE '(-----BEGIN [A-Z ]*PRIVATE KEY-----|ghp_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{30,}|sk-ant-[A-Za-z0-9-]{20,})' 2>/dev/null | grep -v '^scripts/check-context.sh$'; then
    err "possible secret in the files above"
  else
    ok "no obvious secrets in tracked files"
  fi
fi

echo
if [ $fail -eq 0 ]; then echo "check-context: all good"; else echo "check-context: problems found"; fi
exit $fail
