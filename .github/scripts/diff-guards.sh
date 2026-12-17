#!/usr/bin/env bash
# Fails when the diff ADDS code that breaks Muslim Buddy's hard rules.
# Usage: diff-guards.sh <base-ref>
# Only added lines are checked, so legacy code does not block unrelated PRs.
set -euo pipefail

BASE="${1:?base ref required}"
fail=0

added() { # added <pathspec...> : prints "file:line:text" for added lines
  git diff -U0 --no-color "$BASE"...HEAD -- "$@" | awk '
    /^\+\+\+ b\// { file = substr($0, 7); next }
    /^@@/ { match($0, /\+[0-9]+/); line = substr($0, RSTART + 1, RLENGTH - 1) - 1; next }
    /^\+/ { line++; print file ":" line ":" substr($0, 2) }
  '
}

check() { # check <title> <regex> <pathspec...>
  local title="$1" regex="$2"; shift 2
  local hits
  hits="$(added "$@" | grep -E -- "$regex" || true)"
  if [ -n "$hits" ]; then
    echo "::error title=${title}::see log"
    echo "---- ${title}"
    echo "$hits"
    fail=1
  fi
}

check "Turso rule: whereBetween is forbidden (use whereRaw)" '->whereBetween\(' 'app/*.php' 'routes/*.php' 'database/*.php'
check "Turso rule: boolean where() binding (use whereRaw with 1 or 0)" '->where\([^;]*,[[:space:]]*(true|false)[[:space:]]*\)' 'app/*.php' 'routes/*.php'
check "Turso rule: whereIn binds one parameter per value" '->whereIn\(' 'app/*.php' 'routes/*.php'
check "Debug output must not be committed" '(^|[^A-Za-z_>:])(dd|dump|var_dump|print_r|ray)\(' 'app/*.php' 'routes/*.php' 'database/*.php'
check "env() is only allowed inside config/*.php" '(^|[^A-Za-z_>:])env\(' 'app/*.php' 'routes/*.php' 'database/*.php'
check "Do not expose exception internals in responses" 'getTraceAsString\(\)|->getFile\(\)|->getLine\(\)' 'app/Http/*.php'
check "Unescaped Blade output needs a reviewed justification" '\{!!' 'resources/views/*.blade.php'
check "Secrets must not be echoed" 'echo[^|;]*(TURSO_DB_TOKEN|CLIENT_SECRET|APP_KEY)' 'docker/*' 'Dockerfile' 'start.sh'

if [ "$fail" -ne 0 ]; then
  echo
  echo "One or more repo rules were violated by added lines. See AGENTS.md and .agents/rules/."
  exit 1
fi
echo "diff guards passed"
