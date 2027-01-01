#!/usr/bin/env bash
# Archives a finished task. Nothing is deleted:
#   - moves its note (docs/tasks/<ID>*.md) and plan (docs/phases/<ID>*.md) to docs/archive/
#   - fixes the links to and from those files in every Markdown file
#   - moves its row in docs/tracker.md to Done with its links and notes, and clears the pin
#     if it was pinned
#
# Usage: bash scripts/archive.sh <ID> <PR, SHA or ->     for example: archive.sh APP-IMP-02 "#34"
#        --date YYYY-MM-DD   the day it was finished (default: today)
#
# A note that says which proof the task needs ("Proof needed: tested") is archived only once it
# records that level with evidence, or the owner's waiver. Levels: docs/process/testing-and-verification.md.
#
# Before running it, put the lasting facts from the note in the decision register or
# context/gotchas.md. It doesn't commit: check `git diff HEAD`, then commit.
# If anything is wrong it stops before changing a file.
set -euo pipefail
export LC_ALL=C

usage() { awk 'NR > 1 { if (!/^#/) exit; sub(/^# ?/, ""); print }' "$0" >&2; exit 2; }
die() { echo "archive: $*" >&2; exit 1; }

id="" ref="" date="$(date +%Y-%m-%d)"
while [ $# -gt 0 ]; do
  case "$1" in
    --date) [ $# -ge 2 ] || usage; date=$2; shift ;;
    -h|--help|--*) usage ;;
    *) if [ -z "$id" ]; then id=$1; elif [ -z "$ref" ]; then ref=$1; else usage; fi ;;
  esac
  shift
done
new='[A-Z][A-Z0-9]+-[A-Z]+-[0-9][0-9]+[a-z]?([.][0-9]+[a-z]?)?'
[[ "$id" =~ ^($new|T-[0-9]+)$ ]] && [ -n "$ref" ] || usage
[[ "$date" =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}$ ]] || usage
cd "$(dirname "$0")/.."
tracker=docs/tracker.md
[ -f "$tracker" ] || die "no $tracker"

# One spelling per ID: T-5 and T-005 are the same task.
canon() { case "$1" in T-*) printf 'T-%03d\n' "$((10#${1#T-}))" ;; *) echo "$1" ;; esac; }
# The old number of a renamed task, "| APP-IMP-02 (was T-012) |", leads to its ID.
if [[ "$id" == T-* ]]; then
  now="$(sed -nE "s/^[[:space:]]*[|][ *]*($new)[ *]*[(]was ([^)|]*[^)|0-9A-Za-z-])?T-0*$((10#${id#T-}))([^0-9][^)|]*)?[)].*/\1/p" "$tracker" | head -n 1)"
  [ -z "$now" ] || id=$now
fi
id="$(canon "$id")"
# Its note, plan or pin may still have an old number.
olds=" $(sed -nE "s/^[[:space:]]*[|][ *]*${id//./[.]}[ *]*[(]was ([^)|]*)[)].*/\1/p" "$tracker" | head -n 1 | { grep -oE 'T-[0-9]+' || true; } | while IFS= read -r old; do canon "$old"; done | tr '\n' ' ')"

tmp="$(mktemp -d)"; trap 'rm -rf "$tmp"' EXIT
moves="$tmp/moves"; : > "$moves"   # old path <tab> new path
links=""
name="^($new|T-[0-9]+)(-.*)?[.]md\$"
for f in docs/tasks/*.md docs/phases/*.md; do
  [ -f "$f" ] && [[ "${f##*/}" =~ $name ]] || continue
  this="$(canon "${BASH_REMATCH[1]}")"; [[ "$this" = "$id" || "$olds" == *" $this "* ]] || continue
  kind=note; case "$f" in docs/phases/*) kind=plan ;; esac
  to="docs/archive/${f##*/}"
  if cut -f2 "$moves" | grep -qxF "$to"; then to="${to%.md}-$kind.md"; fi
  [ ! -e "$to" ] || die "$to already exists"
  printf '%s\t%s\n' "$f" "$to" >> "$moves"
  links="$links$kind"$'\t'"${f#docs/}"$'\t'"archive/${to##*/}"$'\n'
done

# A note can say which proof the task needs. Without that line, or with "none", nothing is checked.
while IFS=$'\t' read -r f to; do
  case "$f" in docs/tasks/*) ;; *) continue ;; esac
  rc=0
  why="$(awk '
# The number of the level a text starts with, or 0. LEN is the length of its name.
function rank(s,   i) {
  s = tolower(s)
  for (i = 1; i <= N; i++) if (index(s, LEVEL[i]) == 1 && substr(s, length(LEVEL[i]) + 1, 1) !~ /[a-z0-9]/) { LEN = length(LEVEL[i]); return i }
  return 0
}
# Whether the text names a level other than the one it starts with.
function several(s, r,   i) {
  s = " " tolower(s) " "
  for (i = 1; i <= N; i++) if (i != r && s ~ ("[^a-z0-9]" LEVEL[i] "[^a-z0-9]")) return 1
  return 0
}
# What is left without leading punctuation; an unfilled <placeholder> counts as nothing.
function text(s) { gsub(/–|—/, " ", s); sub(/^[ \t:;,.()-]+/, "", s); return s ~ /^</ ? "" : s }
BEGIN { N = split("built,tested,integrated,real use,accepted", LEVEL, ",") }
/^[ \t]*```/ { fence = !fence; next }
fence { next }
comment { if (/-->/) comment = 0; next }
/<!--/ && !/-->/ { comment = 1; next }
{
  s = $0; gsub(/[*_`\r]/, "", s); sub(/^[ \t>+-]+/, "", s); low = tolower(s)
  if (low !~ /^proof (needed|reached|waived)[ \t]*:/) next
  sub(/^[^:]*:[ \t]*/, "", s)
  if (low ~ /^proof needed/) {
    if (text(s) == "" && s !~ /^</ || tolower(s) ~ /^none([^a-z]|$)/) next
    r = rank(s); if (!r) unknown = s; else if (several(s, r)) many = s; else if (r > need) need = r
  } else if (low ~ /^proof reached/) {
    r = rank(s); if (!r) next
    if (text(substr(s, LEN + 1)) != "") { if (r > have) have = r } else if (r > bare) bare = r
  } else if (sub(/^[Oo]wner[ \t]*,[ \t]*[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9][ \t]*:[ \t"]*/, "", s)) {
    # Only "owner, <date>: <reason>" waives; "owner has not been asked yet" does not.
    if (text(s) ~ /[^ \t".]/) waived = 1
  }
}
END {
  if (waived) exit (unknown != "" || many != "" || need > have) ? 3 : 0
  if (unknown != "") { print "\"" unknown "\" is not a level (built, tested, integrated, real use, accepted, or none)"; exit 4 }
  if (many != "") { print "\"" many "\" names more than one level; write only the highest, it includes the ones before it"; exit 4 }
  if (need <= have) exit 0
  print "it needs \"" LEVEL[need] "\" and " (bare >= need ? "says so without evidence" : have ? "has reached \"" LEVEL[have] "\"" : "records no proof yet")
  exit 4
}' "$f")" || rc=$?
  case $rc in
    0) ;;
    3) ref="$ref · proof waived by the owner"; echo "note:    proof waived by the owner, see $to" ;;
    4) die "$id is not proven yet, $f: $why.
  Do the check and record it there as:  - **Proof reached:** <level>: <what ran, the result, date>
  Only if the owner decides to go without:  - **Proof waived:** owner, YYYY-MM-DD: <their reason>" ;;
    *) die "cannot read the proof in $f" ;;
  esac
done < "$moves"

# 1. The tracker: move the row to the end of the Done table.
AR_ID="$id" AR_OLDS="$olds" AR_REF="$ref" AR_LINKS="$links" AR_DATE="$date" awk '
function trim(s) { gsub(/^[ \t\r]+|[ \t\r]+$/, "", s); return s }
function split_row(line, cell,   n, i) {
  line = trim(line); gsub(/\\[|]/, ESC, line)
  sub(/^[|]/, "", line); sub(/[|]$/, "", line)
  n = split(line, cell, /[|]/)
  for (i = 1; i <= n; i++) { gsub(ESC, "\\|", cell[i]); cell[i] = trim(cell[i]) }
  return n
}
function escape(s) { gsub(/[|]/, "\\|", s); return s }
# The ID in an ID cell, which may be bold, a link or followed by "(was T-012)".
function task(s) {
  gsub(/[][*` ]/, "", s); sub(/\(.*/, "", s)
  if (s ~ /^T-[0-9]+/) return sprintf("T-%03d", substr(s, 3))
  return match(s, /^[A-Z][A-Z0-9]+-[A-Z]+-[0-9][0-9]+[a-z]?([.][0-9]+[a-z]?)?/) ? substr(s, 1, RLENGTH) : ""
}

BEGIN { ESC = sprintf("%c", 1); want = ENVIRON["AR_ID"]; section = "active"; level = 0 }
{ line[NR] = $0 }
/^[ \t]*```/ { fence = !fence; in_table = 0; prev = ""; next }
fence { next }
comment { if (/-->/) comment = 0; next }
/<!--/ && !/-->/ { comment = 1; in_table = 0; prev = ""; next }
/^#+[ \t]/ {
  match($0, /^#+/); lv = RLENGTH; h = tolower(trim(substr($0, lv + 1)))
  if (h ~ /^done/) { section = "done"; level = lv }
  else if (h ~ /^(inbox|ideas)/) { section = "ideas"; level = lv }
  else if (lv <= level || level == 0) { section = "active"; level = 0 }
}
/^[ \t]*[*][*]Pin:[*][*]/ {
  s = $0; sub(/^[ \t]*[*][*]Pin:[*][*]/, "", s)
  s = task(s); if (s != "" && (s == want || index(ENVIRON["AR_OLDS"], " " s " "))) line[NR] = "**Pin:** _none_"
}
!/^[ \t]*[|]/ { in_table = 0; prev = ""; next }
!in_table && prev != "" && /^[-:| \t\r]+$/ && /-/ {
  for (k in head) delete head[k]
  n = split_row(prev, c); idcol = 1; item = 2; linkcol = notecol = 0
  for (k = 1; k <= n; k++) {
    h = tolower(c[k]); head[k] = h
    if (h == "id") idcol = k
    if (h == "item" || h == "task" || h == "title") item = k
    if (h == "link") linkcol = k
    if (h == "notes") notecol = k
  }
  if (section == "done" && !done_at) { done_at = NR; ncol = n; for (k = 1; k <= n; k++) dhead[k] = head[k]; didcol = idcol; ditem = item }
  in_table = 1; next
}
!in_table { prev = $0; next }
{
  for (k in c) delete c[k]
  split_row($0, c)
  if (section == "done") {
    if (done_at) done_at = NR
    if (task(c[idcol]) == want) already = 1
  } else if (section == "active" && !row && task(c[idcol]) == want) {
    row = NR; name = c[idcol]; title = c[item]
    if (linkcol) oldlink = c[linkcol]
    if (notecol) oldnote = c[notecol]
  }
  if (section == "active" && index(task(c[idcol]), want ".") == 1) steps = steps " " task(c[idcol])
}
END {
  if (steps != "") { print "archive: " ENVIRON["AR_ID"] " still has open steps:" steps | "cat 1>&2"; exit 1 }
  if (row && already) { print "archive: " ENVIRON["AR_ID"] " is under both Active and Done in the tracker" | "cat 1>&2"; exit 1 }
  if (!row && !already) { print "archive: " ENVIRON["AR_ID"] " is not in the tracker" | "cat 1>&2"; exit 1 }
  if (row && !done_at) { print "archive: the tracker has no table under a Done heading" | "cat 1>&2"; exit 1 }
  if (row) {
    # The reference, links to the archived files, then what the row said under Link and Notes.
    ref = escape(ENVIRON["AR_REF"]); put = 0; new = "|"
    n = split(ENVIRON["AR_LINKS"], file, "\n")
    for (i = 1; i < n; i++) {
      split(file[i], f, "\t")
      if (!index(oldlink, "(" f[2])) ref = ref " · [" f[1] "](" f[3] ")"
    }
    if (oldlink != "" && oldlink != ENVIRON["AR_REF"]) ref = ref " · " oldlink
    if (oldnote != "") ref = ref " · " oldnote
    for (k = 1; k <= ncol; k++) {
      v = ""
      if (k == didcol) v = name
      else if (k == ditem) v = title
      else if (dhead[k] ~ /^(done|date|finished)/) v = ENVIRON["AR_DATE"]
      else if (!put && dhead[k] ~ /(^|[^a-z])(prs?|sha|links?)([^a-z]|$)/) { v = ref; put = 1 }
      new = new " " v (v == "" ? "|" : " |")
    }
    if (!put) { print "archive: the Done table has no PR, SHA or Link column" | "cat 1>&2"; exit 1 }
  }
  for (i = 1; i <= NR; i++) {
    if (i != row) print line[i]
    if (row && i == done_at) print new
  }
}
' "$tracker" > "$tmp/tracker"

# 2. Links. Every Markdown file is rewritten into $tmp first.
md_files() {
  if [ "$(git rev-parse --is-inside-work-tree 2>/dev/null)" = true ]; then
    git ls-files -z -co --exclude-standard -- '*.md'
  else
    find . \( -name .git -o -name node_modules \) -prune -o -type f -name '*.md' -print0
  fi
}
mkdir "$tmp/new"; : > "$tmp/changed"; count=0
while IFS= read -r -d '' f; do
  f="${f#./}"
  if [ ! -f "$f" ] || [ -L "$f" ]; then continue; fi
  from="$f"; [ "$f" != "$tracker" ] || from="$tmp/tracker"
  AR_FILE="$f" awk '
function dir(p) { return (p ~ /\//) ? substr(p, 1, match(p, /\/[^\/]*$/) - 1) : "" }
# "docs/tasks" + "../phases/x.md" = "docs/phases/x.md"
function resolve(d, p,   n, i, part, keep, out) {
  n = split((d == "" ? "" : d "/") p, part, "/"); keep = 0
  for (i = 1; i <= n; i++) {
    if (part[i] == "" || part[i] == ".") continue
    if (part[i] == ".." && keep > 0 && part[keep] != "..") keep--
    else part[++keep] = part[i]
  }
  out = ""
  for (i = 1; i <= keep; i++) out = out (i > 1 ? "/" : "") part[i]
  return out
}
function relative(d, p,   n, m, i, a, b, out) {
  n = split(d, a, "/"); m = split(p, b, "/"); out = ""
  for (i = 1; i <= n && i < m && a[i] == b[i]; i++) ;
  for (n = n - i + 1; n > 0; n--) out = out "../"
  for (; i <= m; i++) out = out b[i] (i < m ? "/" : "")
  return out
}
function fix_link(t,   path, tail, goal) {
  if (t ~ /^[A-Za-z][A-Za-z0-9+.-]*:/ || t ~ /^[\/#<?]/) return t
  path = t; tail = ""
  if (match(t, /[#?]/)) { path = substr(t, 1, RSTART - 1); tail = substr(t, RSTART) }
  goal = resolve(OLD, path); if (goal in MOVED) goal = MOVED[goal]
  if (resolve(NEW, path) == goal) return t
  return relative(NEW, goal) (path ~ /\/$/ ? "/" : "") tail
}
# Paths written from the repo root in plain text, such as `docs/tasks/APP-IMP-02.md`.
function fix_text(s,   old, out, at, before, after) {
  for (old in MOVED) {
    out = ""
    while ((at = index(s, old)) > 0) {
      before = at > 1 ? substr(s, at - 1, 1) : (out == "" ? "" : substr(out, length(out), 1))
      after = substr(s, at + length(old), 1)
      out = out substr(s, 1, at - 1) ((before ~ /[A-Za-z0-9_.\/-]/ || after ~ /[A-Za-z0-9_-]/) ? old : MOVED[old])
      s = substr(s, at + length(old))
    }
    s = out s
  }
  return s
}
BEGIN { me = ENVIRON["AR_FILE"]; OLD = dir(me) }
FILENAME == ARGV[1] { split($0, m, "\t"); MOVED[m[1]] = m[2]; next }
!ready { NEW = (me in MOVED) ? dir(MOVED[me]) : OLD; ready = 1 }
{
  # at and len are kept because fix_link calls match() too.
  out = ""; rest = $0
  if (match(rest, /^\[[^]]+\]:[ \t]*/)) {           # [name]: path
    out = substr(rest, 1, RLENGTH); rest = substr(rest, RLENGTH + 1)
    match(rest, /^[^ \t\r]*/); len = RLENGTH
    out = out fix_link(substr(rest, 1, len)); rest = substr(rest, len + 1)
  }
  while (match(rest, /\]\([^() \t\r]+/)) {          # [text](path
    at = RSTART; len = RLENGTH
    out = out fix_text(substr(rest, 1, at + 1)) fix_link(substr(rest, at + 2, len - 2))
    rest = substr(rest, at + len)
  }
  print out fix_text(rest)
}' "$moves" "$from" > "$tmp/out"
  # A last line without a newline gains one; only a real change counts.
  if ! awk 1 "$f" | cmp -s - "$tmp/out"; then
    count=$((count + 1)); mv "$tmp/out" "$tmp/new/$count"; printf '%s\n' "$f" >> "$tmp/changed"
  fi
done < <(md_files)

# 3. Everything worked out: write the files and move the note and plan.
n=0
while IFS= read -r f; do
  n=$((n + 1)); cat "$tmp/new/$n" > "$f"; echo "updated: $f"
done < "$tmp/changed"
while IFS=$'\t' read -r f to; do
  mkdir -p docs/archive
  if git ls-files --error-unmatch -- "$f" >/dev/null 2>&1; then git mv -- "$f" "$to"; else mv -- "$f" "$to"; fi
  echo "moved:   $f -> $to"
done < "$moves"
[ -s "$moves" ] || echo "note:    $id has no note or plan file to move"
echo "$id is archived. Check \`git diff HEAD\`, then commit."
