#!/usr/bin/env bash
# Fails if secret-bearing files are tracked or obvious credentials appear in tracked files.
# A safety net, not a replacement for review. Run in CI and before committing.
set -euo pipefail
cd "$(dirname "$0")/../.."

status=0

forbidden_files=$(git ls-files | grep -E '(^|/)(\.env|app_local\.php)$|\.pem$|\.key$|id_rsa' || true)
if [ -n "$forbidden_files" ]; then
  echo "ERROR: secret-bearing files are tracked:"; echo "$forbidden_files"; status=1
fi

# Assignments of non-empty literal values to secret-looking keys (excluding examples/docs/tests;
# frontend tests too: *.test.ts(x) and frontend/src/test/ hold fake credentials like PHP tests/).
pattern='(PASSWORD|SECRET|API_KEY|PRIVATE_KEY|ACCESS_KEY|SECURITY_SALT)["'"'"']?[[:space:]]*(=|=>|:)[[:space:]]*["'"'"'][^"'"'"'$<{_][^"'"'"']{7,}["'"'"']'
hits=$(git ls-files -z -- . ':!:*.example' ':!:*.example.php' ':!:docs/**' ':!:tests/**' ':!:*.test.ts' ':!:*.test.tsx' ':!:frontend/src/test/**' ':!:*.md' ':!:frontend/package-lock.json' ':!:composer.lock' \
  | xargs -0 grep -HniIE "$pattern" 2>/dev/null || true)
if [ -n "$hits" ]; then
  echo "ERROR: possible hard-coded secrets:"; echo "$hits"; status=1
fi

for key in 'AKIA[0-9A-Z]{16}' 'sk_live_[0-9a-zA-Z]{16,}' '-----BEGIN [A-Z ]*PRIVATE KEY-----'; do
  found=$(git ls-files -z | xargs -0 grep -HnIE -- "$key" 2>/dev/null || true)
  if [ -n "$found" ]; then echo "ERROR: credential pattern $key found:"; echo "$found"; status=1; fi
done

[ $status -eq 0 ] && echo "No secrets detected."
exit $status
