#!/usr/bin/env bash
# Works out which task in docs/tracker.md to do next. The score is computed here
# and never stored. Read-only.
#
# Usage: bash scripts/next-task.sh [options] [ID]
#   (nothing)       the next task, why it won, the runner-up, and what can't start
#   ID              whether that task can start, or be resumed on the branch that claimed it
#                   (exit 3 if it can't, 1 if there's no such task)
#   --brief         the next task and the runner-up only
#   --tsv           one tab-separated line per open task, best first, with a header line
#   --check         tracker problems, one per line (used by check-context.sh)
#   --root DIR      read the project in DIR instead of this one
#   --today DATE    pretend it's that date (YYYY-MM-DD; for tests)
#   --machine NAME  pretend to be that machine (for tests)
#
# What can't start is removed first: blocked, claimed by another branch, waiting on
# the owner, not due to start yet, or needing another machine. Then:
#   score = priority (P0 40, P1 30, P2 20, P3 10) + urgency (now 15, soon 5)
#           + 2 for each open task it unblocks (at most 6)
# A due date within 3 days (or past) counts as "now", within 14 days as "soon".
# Ties: unblocks most, then earliest due date, then the one listed first in the tracker: the
# rows are in the order the owner agreed (docs/process/grill.md).
# A task with open steps (APP-PAY-05 while APP-PAY-05.1 is open) waits for them.
#
# IDs look like APP-PAY-05, APP-PAY-05.3 or APP-PAY-05.3d (docs/process/naming.md). The older
# T-012 still works, also as the old number of a renamed task: "APP-PAY-05 (was T-012)".
# The task of the branch you're on comes first, then the pinned one.
set -u

mode=human root="" today="" machine="" want=""
usage() { awk 'NR > 1 { if (!/^#/) exit; sub(/^# ?/, ""); print }' "$0"; }
while [ $# -gt 0 ]; do
  case "$1" in
    --brief|--tsv|--check) mode="${1#--}" ;;
    --root|--today|--machine)
      [ $# -ge 2 ] || { echo "next-task: $1 needs a value" >&2; exit 2; }
      case "$1" in --root) root=$2 ;; --today) today=$2 ;; *) machine=$2 ;; esac
      shift ;;
    -h|--help) usage; exit 0 ;;
    *)
      id='^([A-Za-z][A-Za-z0-9]+-[A-Za-z]+-[0-9][0-9]+[A-Za-z]?([.][0-9]+[A-Za-z]?)?|[Tt]-[0-9]+)$'
      [[ "$1" =~ $id ]] || { echo "next-task: unknown option $1" >&2; usage >&2; exit 2; }
      want=$1; mode=one ;;
  esac
  shift
done
[ -n "$root" ] || root="$(dirname "$0")/.."
cd "$root" || exit 1
tracker=docs/tracker.md register=docs/decision-register.md
[ -f "$tracker" ] || { echo "next-task: no $tracker in $PWD" >&2; exit 1; }
[ -f "$register" ] || register=/dev/null

if [ -z "$machine" ]; then
  # A task can ask for a machine by hostname or by operating system.
  machine="$(hostname 2>/dev/null || uname -n)"
  case "$(uname -s)" in
    Darwin) os=macos ;; Linux) os=linux ;; MINGW*|MSYS*|CYGWIN*) os=windows ;; *) os="" ;;
  esac
  machine="$machine|${machine%%.*}|$os"
fi

in_git=0 current="" branches=""
if [ "$(git rev-parse --is-inside-work-tree 2>/dev/null)" = true ]; then
  in_git=1
  current="$(git branch --show-current 2>/dev/null)"
  # Local branches, and remote ones without the remote's name.
  branches="$(git for-each-ref --format='%(refname)' refs/heads refs/remotes 2>/dev/null |
    sed -e 's,^refs/heads/,,' -e 's,^refs/remotes/[^/]*/,,' | sort -u)"
fi

# Values go through the environment: awk -v would interpret backslashes, and some
# versions refuse newlines.
NT_MODE="$mode" NT_WANT="$want" NT_TODAY="${today:-$(date +%Y-%m-%d)}" NT_MACHINE="$machine" \
NT_GIT="$in_git" NT_CURRENT="$current" NT_BRANCHES="$branches" LC_ALL=C \
awk '
function trim(s) { gsub(/^[ \t\r]+|[ \t\r]+$/, "", s); return s }

# Cell text without Markdown: [text](url) becomes text; bold and code marks go.
function plain(s,   m) {
  while (match(s, /\[[^][]*\]\([^()]*\)/)) {
    m = substr(s, RSTART + 1, RLENGTH - 1)
    sub(/\]\(.*$/, "", m)
    s = substr(s, 1, RSTART - 1) m substr(s, RSTART + RLENGTH)
  }
  gsub(/[*`]/, "", s); gsub(/\t/, " ", s)
  return trim(s)
}
# The same, for a value: "_none_", "none", "-" and a dash all mean empty.
function value(s) {
  s = plain(s); gsub(/^_+|_+$/, "", s)
  if (tolower(s) == "none" || s == "-" || s == "–" || s == "—") return ""
  return s
}

# Splits a table row into cell[1..n]. Escaped pipes stay inside their cell.
function split_row(line, cell,   n, i) {
  line = trim(line)
  gsub(/\\[|]/, ESC, line)
  sub(/^[|]/, "", line); sub(/[|]$/, "", line)
  n = split(line, cell, /[|]/)
  for (i = 1; i <= n; i++) { gsub(ESC, "|", cell[i]); cell[i] = trim(cell[i]) }
  return n
}
function col(cell, names,   k, n, list) {
  n = split(names, list, ",")
  for (k = 1; k <= n; k++) if (list[k] in head) return cell[head[list[k]]]
  return ""
}

function known_status(s,   k) {
  s = tolower(value(s)); sub(/^in[-_]progress/, "in progress", s)
  if (s == "") return "todo"
  for (k = 1; k <= NSTATUS; k++)
    if (index(s, STATUS[k]) == 1 && substr(s, length(STATUS[k]) + 1, 1) !~ /[a-z0-9_-]/) return STATUS[k]
  return ""
}

function leap(y) { return (y % 4 == 0 && y % 100 != 0) || y % 400 == 0 }
# Days since a fixed point, or 0 when it is not a real date.
function daynum(iso,   y, m, d, max) {
  if (iso !~ /^[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]$/) return 0
  y = substr(iso, 1, 4) + 0; m = substr(iso, 6, 2) + 0; d = substr(iso, 9, 2) + 0
  if (m < 1 || m > 12) return 0
  max = (m == 2) ? 28 + leap(y) : (m == 4 || m == 6 || m == 9 || m == 11) ? 30 : 31
  if (d < 1 || d > max) return 0
  if (m < 3) { y--; m += 12 }
  return 365 * y + int(y / 4) - int(y / 100) + int(y / 400) + int((153 * (m - 3) + 2) / 5) + d
}
function find_date(s) {
  if (!match(s, /[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]/)) return ""
  s = substr(s, RSTART, RLENGTH)
  return daynum(s) ? s : ""
}

# The first task or decision ID in the text, or "". AT and LEN say where it is.
function find_id(s,   off, prev, id, after) {
  off = 0; prev = ""
  while (match(s, IDS)) {
    id = substr(s, RSTART, RLENGTH); after = substr(s, RSTART + RLENGTH, 1)
    if (RSTART > 1) prev = substr(s, RSTART - 1, 1)
    AT = off + RSTART; LEN = RLENGTH
    if (prev !~ /[A-Za-z0-9-]/ && after !~ /[A-Za-z0-9]/) return id
    off += RSTART + RLENGTH - 1; prev = substr(id, RLENGTH, 1); s = substr(s, RSTART + RLENGTH)
  }
  AT = LEN = 0
  return ""
}
# One spelling per ID: T-5 and T-005 are the same task, and so are app-pay-05 and APP-PAY-05.
function canon(id) {
  if (id ~ /^[TtDd]-[0-9]+$/) return toupper(substr(id, 1, 1)) "-" (substr(id, 3) + 0)
  match(id, /^[^-]*-[^-]*-/)
  return toupper(substr(id, 1, RLENGTH)) tolower(substr(id, RLENGTH + 1))
}
# The task a key stands for: an old number leads to the renamed task.
function task(key) { return (key in OPEN || key in DONE || !(key in ALIAS)) ? key : ALIAS[key] }
# The task in a branch name such as feat/APP-IMP-02-csv-import, or "".
function branch_task(b,   id, n, k, part) {
  n = split(b, part, "/")
  for (k = n; k >= 1; k--) {
    b = part[k]
    # Small letters count too: feat/t-012-x, feat/app-imp-02-x.
    if (match(b, /^([a-z][a-z0-9]+-[a-z]+-[0-9]|t-[0-9])/)) b = toupper(substr(b, 1, RLENGTH)) substr(b, RLENGTH + 1)
    id = find_id(b)
    if (id != "" && AT == 1 && id !~ /^D-/) return canon(id)
  }
  return ""
}

function problem(s) { PROBLEM[++nproblem] = s }
function warn(s) { WARN[++nwarn] = s }
# Only worth saying when the tracker is checked, not in every briefing.
function hint(s) { if (MODE == "check") warn(s) }
function cannot(i, state, why) {
  if (STATE[i] == "ready") STATE[i] = state
  REASONS[i]++
  WHY[i] = WHY[i] (WHY[i] == "" ? "" : "; ") why
}

# Reads the Needs cell. pass 1 counts what each task unblocks; pass 2 applies it.
function read_needs(i, pass,   n, k, part, p, low, rest, id, num, found, d, seen) {
  n = split(NEEDS[i], part, /[,;]/)
  for (k = 1; k <= n; k++) {
    p = value(part[k]); low = tolower(p)
    if (p == "") continue
    if (low ~ /^from[ :]/ && (d = find_date(p)) != "") {
      if (pass == 2 && TODAY < d) cannot(i, "not-yet", "starts from " d)
      continue
    }
    if (low ~ /^machine[ :]/) {
      sub(/^machine[ :]+/, "", low)
      if (pass == 2 && index("|" MACHINE "|", "|" low "|") == 0) cannot(i, "other-machine", "needs machine " low)
      continue
    }
    rest = p; found = 0
    while ((id = find_id(rest)) != "") {
      rest = substr(rest, AT + LEN)
      found = 1; num = canon(id)
      if (id !~ /^D-/) num = task(num)
      if (num in seen) continue
      seen[num] = 1
      if (id !~ /^D-/) {
        if (pass == 1) { UNBLOCKS[num]++; COUNTED[i, num] = 1 }
        else if (!(num in OPEN) && !(num in DONE)) cannot(i, "blocked", "needs " id ", which is not in the tracker")
        else if (num in OPEN) { cannot(i, "blocked", "needs " (num == canon(id) ? id : num)); WAITS[i] = num }
      } else if (pass == 2 && DECISION[num] !~ /^(accepted|amended)/)
        cannot(i, "blocked", "needs " id " (" (DECISION[num] == "" ? "not in the register" : DECISION[num]) ")")
    }
    if (!found && pass == 2) cannot(i, "blocked", "needs " p)
  }
}

function better(a, b) {
  if (MINE[a] != MINE[b]) return MINE[a] > MINE[b]
  if (PINNED[a] != PINNED[b]) return PINNED[a] > PINNED[b]
  if (SCORE[a] != SCORE[b]) return SCORE[a] > SCORE[b]
  if (FREES[a] != FREES[b]) return FREES[a] > FREES[b]
  if (DUEKEY[a] != DUEKEY[b]) return DUEKEY[a] < DUEKEY[b]
  return a < b
}
function won_by(a, b) {
  if (MINE[a] != MINE[b]) return "you are on its branch"
  if (PINNED[a] != PINNED[b]) return "it is pinned"
  if (SCORE[a] != SCORE[b]) return "score " SCORE[a] " against " SCORE[b]
  if (FREES[a] != FREES[b]) return "same score, but it unblocks more (" FREES[a] " against " FREES[b] ")"
  if (DUEKEY[a] != DUEKEY[b]) return "same score, but it is due first (" DUE[a] ")"
  return "same score, so the one listed first"
}
function jumped(a, b,   s) {
  s = URGENCY[a] != "whenever" && URGENCY[a] != URGENCY[b] ? "it is urgent (" URGENCY[a] (DUE[a] == "" ? "" : ", due " DUE[a]) ")" : ""
  if (FREES[a] > FREES[b]) s = s (s == "" ? "" : ", and ") "it unblocks " FREES[a]
  return s
}
# The note of the task, which may still have its old number.
function note(i,   f, x, r, n, k, name) {
  n = split(ID[i] WAS[i], name, " ")
  for (k = 1; k <= n; k++) {
    f = "docs/tasks/" name[k] ".md"; r = (getline x < f); close(f)
    if (r >= 0) return f
  }
  return "-"
}
function label(i) { return ID[i] " " TITLE[i] (WHO[i] == "both" ? " [needs you too]" : "") }
function dash(s) { return s == "" ? "-" : s }

BEGIN {
  ESC = sprintf("%c", 1); NONE = "none yet (template: docs/templates/task-note.md)"
  NSTATUS = split("todo,in progress,blocked,review,owner-test,done", STATUS, ",")
  MODE = ENVIRON["NT_MODE"]; TODAY = ENVIRON["NT_TODAY"]; CURRENT = ENVIRON["NT_CURRENT"]
  IDS = "([A-Z][A-Z0-9]+-[A-Z]+-[0-9][0-9]+[a-z]?([.][0-9]+[a-z]?)?|[TD]-[0-9]+)"
  MACHINE = tolower(ENVIRON["NT_MACHINE"]); IN_GIT = ENVIRON["NT_GIT"] + 0
  if (!daynum(TODAY)) { print "next-task: not a date: " TODAY; bad = 1; exit 2 }
  nb = split(ENVIRON["NT_BRANCHES"], b, "\n")
  for (i = 1; i <= nb; i++) {
    HAS_BRANCH[b[i]] = 1
    BRANCHES[i] = b[i]
  }
}

FNR == 1 { section = "active"; level = 0; in_table = 0; prev = ""; comment = 0; fence = 0 }
/^[ \t]*```/ { fence = !fence; in_table = 0; prev = ""; next }
fence { next }
comment { if (/-->/) comment = 0; next }
/<!--/ && !/-->/ { comment = 1; in_table = 0; prev = ""; next }

/^#+[ \t]/ {
  match($0, /^#+/); lv = RLENGTH; h = tolower(plain(substr($0, lv + 1)))
  if (h ~ /^done/) { section = "done"; level = lv }
  else if (h ~ /^(inbox|ideas)/) { section = "ideas"; level = lv }
  else if (lv <= level || level == 0) { section = "active"; level = 0 }
}

file == "tracker" && /^[ \t]*[*][*]Pin:[*][*]/ {
  s = $0; sub(/^[ \t]*[*][*]Pin:[*][*]/, "", s); s = value(s); sub(/[ (]+was .*/, "", s)
  if ((PIN_ID = find_id(s)) != "") {
    PIN = canon(PIN_ID)
    while ((s = substr(s, AT + LEN)) != "" && (id = find_id(s)) ~ /^D-/) { }
    if (s != "" && id != "") warn("more than one task is pinned; only " PIN_ID " counts")
  } else if (s != "") warn("the pin line has no task ID: " s)
}
file == "tracker" && /^[ \t]*[*][*]Project code:[*][*]/ {
  s = $0; sub(/^[ \t]*[*][*]Project code:[*][*]/, "", s); s = value(s)
  if (match(s, /^[A-Z][A-Z0-9]+/)) PCODE = substr(s, 1, RLENGTH)
}
file == "tracker" && /^[ \t]*[*][*]Ranking agreed:[*][*]/ { has_agreed = 1; agreed = find_date($0) }

!/^[ \t]*[|]/ { in_table = 0; prev = ""; next }
!in_table && prev != "" && /^[-:| \t\r]+$/ && /-/ {
  for (k in head) delete head[k]
  n = split_row(prev, c)
  for (k = 1; k <= n; k++) { h = tolower(plain(c[k])); if (h != "" && !(h in head)) head[h] = k }
  in_table = 1; next
}
!in_table { prev = $0; next }

{
  for (k in c) delete c[k]
  split_row($0, c)
  id = ("id" in head) ? value(c[head["id"]]) : value(c[1])
}
file == "register" {
  if (id ~ /^D-[0-9]+/) {
    match(id, /[0-9]+/); num = "D-" (substr(id, RSTART, RLENGTH) + 0)   # before value(), which calls match() too
    DECISION[num] = tolower(value(col(c, "status")))
  }
  next
}
file == "tracker" && ("code" in head) && !("id" in head) {
  s = value(c[head["code"]]); if (s != "") { AREA[s] = 1; nareas++ }
  next
}
file == "tracker" && section != "ideas" && (s = find_id(id)) != "" && AT == 1 && s !~ /^D-/ {
  was = substr(id, LEN + 1); id = s; num = canon(id)
  # "APP-PAY-05 (was T-012)": old branches, notes and links still find the task.
  olds = ""
  if (was ~ /^[ (]*was /) while ((s = find_id(was)) != "") { was = substr(was, AT + LEN); ALIAS[canon(s)] = num; olds = olds " " s }
  raw = value(col(c, "status")); st = known_status(col(c, "status"))
  if (section == "done" || st == "done") {
    if (section != "done") problem(id " is done but still under Active: run scripts/archive.sh " id)
    DONE[num] = 1; next
  }
  if (num in OPEN) { warn(id " is in the tracker twice; only the first row counts"); next }
  nt++; OPEN[num] = nt
  ID[nt] = id; WAS[nt] = olds; NUM[nt] = num; TITLE[nt] = plain(col(c, "item,task,title")); STATUSTEXT[nt] = raw
  STAT[nt] = st; NEEDS[nt] = col(c, "needs,depends on"); BRANCH[nt] = value(col(c, "branch,claimed by"))
  if (st == "") problem(id " has an unknown status: " raw)

  s = tolower(value(col(c, "who")))
  WHO[nt] = (s ~ /^owner/) ? "owner" : (s ~ /^both/) ? "both" : dash(s)

  s = toupper(value(col(c, "pri,priority")))
  if (s ~ /^P[0-3]($|[^0-9])/) PRI[nt] = substr(s, 1, 2)
  else { PRI[nt] = "P3"; warn(id (s == "" ? " has no priority" : " has an unknown priority (" s ")") "; counted as P3") }

  s = tolower(value(col(c, "urgency")))
  if (s ~ /^now/) URG[nt] = 2; else if (s ~ /^soon/) URG[nt] = 1
  else { URG[nt] = 0; if (s != "" && s !~ /^whenever/) warn(id " has an unknown urgency (" s "); counted as whenever") }

  s = value(col(c, "due,due date")); DUE[nt] = find_date(s)
  if (s != "" && DUE[nt] == "") warn(id " has a due date that is not YYYY-MM-DD (" s "); ignored")
  next
}
# A mistyped ID must not make a task disappear in silence.
file == "tracker" && section == "active" && ("id" in head) && ("status" in head) && id ~ /[A-Za-z0-9]/ {
  warn("a row is skipped, because its ID is not one like APP-PAY-05 or T-012: " id)
}

END {
  if (bad) exit 2
  for (i = 1; i <= nb; i++) {
    num = branch_task(BRANCHES[i])
    if (num != "" && BRANCHES[i] != CURRENT && !(task(num) in CLAIM)) CLAIM[task(num)] = BRANCHES[i]
  }
  mynum = branch_task(CURRENT); if (mynum != "") mynum = task(mynum)
  if (PIN_ID != "") PIN = task(PIN)

  for (i = 1; i <= nt; i++) read_needs(i, 1)
  # Steps: APP-PAY-05.1 and APP-PAY-05.3d belong to APP-PAY-05.
  for (i = 1; i <= nt; i++) {
    parent = NUM[i]
    if (!sub(/[.].*$/, "", parent)) continue
    if (parent in DONE) problem(parent " is done, but its step " ID[i] " is still open")
    else if (parent in OPEN) {
      k = OPEN[parent]; STEPS[k] = STEPS[k] (STEPS[k] == "" ? "" : ", ") ID[i]; NSTEPS[k]++; STEP[k] = NUM[i]
      if (!((k, NUM[i]) in COUNTED)) UNBLOCKS[NUM[i]]++
    }
  }
  for (i = 1; i <= nt; i++) {
    if (length(TITLE[i]) > 80) long = long (long == "" ? "" : ", ") ID[i]
    if (ID[i] ~ /^T-/) { old++; continue }
    split(ID[i], part, "-")
    if (PCODE != "" && part[1] != PCODE) warn(ID[i] " does not start with the project code, " PCODE)
    if (nareas && !(part[2] in AREA)) warn(ID[i] " has an area that is not under Areas: " part[2])
  }
  if (long != "") hint("titles over 80 characters, move the detail to Notes: " long)
  if (has_agreed && agreed == "" && nt > 1) hint("the owner has not agreed the ranking yet (docs/process/grill.md)")
  if (old && nareas) hint(old " open task(s) still have a T-number; the update-project skill renames them")

  for (i = 1; i <= nt; i++) {
    num = NUM[i]; STATE[i] = "ready"; WHY[i] = ""
    MINE[i] = (mynum != "" && mynum == num) || (CURRENT != "" && BRANCH[i] == CURRENT) ? 1 : 0
    PINNED[i] = (PIN_ID != "" && PIN == num) ? 1 : 0

    if (STAT[i] == "") cannot(i, "unknown-status", "unknown status: " STATUSTEXT[i])
    read_needs(i, 2)
    if (STEPS[i] != "" && !MINE[i]) {
      cannot(i, "blocked", "has open steps: " STEPS[i])
      if (NSTEPS[i] == 1) { if (WAITS[i] == STEP[i]) REASONS[i]--; WAITS[i] = STEP[i] }
    }
    if (STAT[i] == "blocked") {
      if (STATE[i] == "ready" && value(NEEDS[i]) != "")
        warn(ID[i] " is marked blocked, but everything under Needs is met: set it to todo")
      cannot(i, "blocked", "marked " STATUSTEXT[i])
    }
    if (STAT[i] == "review") cannot(i, "waiting-owner", "in review")
    else if (STAT[i] == "owner-test") cannot(i, "waiting-owner", "waiting for the owner to test it")
    else if (WHO[i] == "owner") cannot(i, "waiting-owner", "only the owner can do it")

    if (!MINE[i]) {
      if (BRANCH[i] != "") {
        s = BRANCH[i]
        cannot(i, "claimed", "claimed by branch " s (IN_GIT && !(s in HAS_BRANCH) ? " (not in this clone)" : ""))
      } else if (num in CLAIM) { BRANCH[i] = CLAIM[num]; cannot(i, "claimed", "claimed by branch " CLAIM[num]) }
    } else if (BRANCH[i] == "" || mynum == num) BRANCH[i] = CURRENT

    u = URG[i]; DUEKEY[i] = DUE[i] == "" ? "9999-99-99" : DUE[i]
    if (DUE[i] != "") {
      left = daynum(DUE[i]) - daynum(TODAY)
      if (left <= 3) u = 2; else if (left <= 14 && u < 1) u = 1
    }
    URGENCY[i] = u == 2 ? "now" : u == 1 ? "soon" : "whenever"
    p = 40 - 10 * substr(PRI[i], 2, 1); up = u == 2 ? 15 : u == 1 ? 5 : 0
    FREES[i] = UNBLOCKS[num] + 0; fp = FREES[i] * 2; if (fp > 6) fp = 6
    SCORE[i] = p + up + fp
    SUM[i] = SCORE[i] " = " PRI[i] " (" p ") + " URGENCY[i] " (" up ") + unblocks " FREES[i] " (" fp ")"
    if (DUE[i] != "") SUM[i] = SUM[i] "; due " DUE[i]
    if (PINNED[i]) SUM[i] = SUM[i] "; pinned"
    if (MINE[i]) SUM[i] = SUM[i] "; you are on its branch"
  }

  # A task may need several others. Only when one is all that is left does finishing it free the task.
  for (i = 1; i <= nt; i++) if (REASONS[i] == 1 && WAITS[i] != "") FREESNOW[WAITS[i]]++
  for (i = 1; i <= nt; i++) if (FREES[i]) SUM[i] = SUM[i] "; frees " (FREESNOW[NUM[i]] + 0) " right away"

  if (PIN_ID != "") {
    if (PIN in DONE) warn("the pinned task " PIN_ID " is done: set the pin to _none_")
    else if (!(PIN in OPEN)) warn("the pinned task " PIN_ID " is not in the tracker")
    else if (STATE[OPEN[PIN]] != "ready") warn("the pinned task " PIN_ID " cannot start: " WHY[OPEN[PIN]])
  }

  # Best first: the ready ones, then the rest.
  nr = 0; no = 0
  for (i = 1; i <= nt; i++) if (STATE[i] == "ready") order[++nr] = i; else rest_[++no] = i
  for (i = 2; i <= nr; i++) { x = order[i]; for (j = i - 1; j >= 1 && better(x, order[j]); j--) order[j + 1] = order[j]; order[j + 1] = x }
  for (i = 2; i <= no; i++) { x = rest_[i]; for (j = i - 1; j >= 1 && better(x, rest_[j]); j--) rest_[j + 1] = rest_[j]; rest_[j + 1] = x }

  if (MODE == "check") {
    for (i = 1; i <= nproblem; i++) print("FAIL: " PROBLEM[i])
    for (i = 1; i <= nwarn; i++) print("warn: " WARN[i])
    exit (nproblem ? 1 : 0)
  }

  if (MODE == "tsv") {
    print("rank\tid\tstate\tscore\tpriority\turgency\tdue\tunblocks\twho\tpinned\tstatus\tbranch\ttitle\treason\tnote\tfrees_now")
    for (k = 1; k <= nr + no; k++) {
      i = k <= nr ? order[k] : rest_[k - nr]
      print((k <= nr ? k : "-") "\t" ID[i] "\t" STATE[i] "\t" SCORE[i] "\t" PRI[i] "\t" URGENCY[i] "\t" dash(DUE[i]) "\t" FREES[i] "\t" WHO[i] "\t" (PINNED[i] ? "yes" : "no") "\t" dash(STAT[i]) "\t" dash(BRANCH[i]) "\t" dash(TITLE[i]) "\t" (k <= nr ? SUM[i] : WHY[i]) "\t" note(i) "\t" (FREESNOW[NUM[i]] + 0))
    }
    for (i = 1; i <= nwarn; i++) print "warn: " WARN[i] | "cat 1>&2"
    exit 0
  }

  if (MODE == "one") {
    num = task(canon(ENVIRON["NT_WANT"]))
    if (!(num in OPEN)) {
      print(ENVIRON["NT_WANT"] ((num in DONE) ? " is done." : " is not in docs/tracker.md."))
      exit 1
    }
    i = OPEN[num]
    print(label(i))
    if (STATE[i] == "ready") print("  can start: " SUM[i])
    else if (STATE[i] == "claimed") print("  can be resumed on its branch, " BRANCH[i] ", if no other session is working on it")
    else print("  cannot start: " WHY[i])
    print("  note: " (note(i) == "-" ? NONE : note(i)))
    exit (STATE[i] == "ready" || STATE[i] == "claimed" ? 0 : 3)
  }

  if (nr == 0) print(nt ? "Nothing can start now." : "No open tasks in docs/tracker.md.")
  else {
    i = order[1]
    print("Next: " label(i))
    print("  score: " SUM[i])
    if (nr > 1) print("  ahead of " ID[order[2]] " because: " won_by(i, order[2]))
    else print("  the only task that can start")
    # A lower priority can win on urgency or on what it unblocks. Say so.
    if (!MINE[i] && !PINNED[i]) {
      x = i; for (k = 2; k <= nr; k++) if (PRI[order[k]] < PRI[x]) x = order[k]
      if (x != i) print("  jumps the agreed order: it is " PRI[i] ", and " ID[x] " is " PRI[x] ". Why: " jumped(i, x))
    }
    print("  note: " (note(i) == "-" ? NONE : note(i)))
    if (nr > 1) print("Runner-up: " label(order[2]) ", " SUM[order[2]])
  }
  if (MODE == "human") {
    if (nr > 2) print("Third: " label(order[3]) ", " SUM[order[3]])
    if (nr > 3) print((nr - 3) " more can start (--tsv lists them all).")
    for (k = 1; k <= no; k++) if (STATE[rest_[k]] == "claimed") {
      if (!nclaimed++) print("Claimed by another branch (resume there if no session is on it):")
      print("  " label(rest_[k]) ": " WHY[rest_[k]])
    }
    if (no > nclaimed) print("Cannot start now:")
    for (k = 1; k <= no; k++) if (STATE[rest_[k]] != "claimed") print("  " label(rest_[k]) ": " WHY[rest_[k]])
  }
  for (i = 1; i <= nwarn; i++) print("warn: " WARN[i])
}
' file=register "$register" file=tracker "$tracker"
