#!/usr/bin/env bash
# Integration test runner for the NSWebhook portal.
#
#   PHP_BIN=/path/to/php bash tests/run.sh
#
# Each scenario runs tests/integration.php in its own PHP process (the app
# calls exit() on redirects) and greps the captured output/session meta.

set -u
PHP_BIN="${PHP_BIN:-php}"
DIR="$(cd "$(dirname "$0")/.." && pwd)"
PASS=0
FAIL=0

# Fresh approval store for every run (requests are filed and consumed
# within a single suite execution).
mkdir -p "$DIR/storage"
printf '[]' > "$DIR/storage/approvals.json"

run() {
  local name="$1"; shift
  local out
  out="$("$PHP_BIN" "$DIR/tests/integration.php" "$name" 2>&1)"
  local ok=1
  local pattern
  for pattern in "$@"; do
    case "$pattern" in
      '!'* )
        if grep -qF -- "${pattern:1}" <<<"$out"; then
          echo "    unexpected: ${pattern:1}"
          ok=0
        fi
        ;;
      * )
        if ! grep -qF -- "$pattern" <<<"$out"; then
          echo "    missing: $pattern"
          ok=0
        fi
        ;;
    esac
  done
  if [ "$ok" -eq 1 ]; then
    echo "PASS  $name"
    PASS=$((PASS + 1))
  else
    echo "FAIL  $name"
    echo "$out" | sed -n '1,60p' | sed 's/^/      /'
    FAIL=$((FAIL + 1))
  fi
}

echo "== NSWebhook integration tests (PHP: $PHP_BIN) =="

# --- Authentication ---------------------------------------------------------
run login-page \
  '<h1>Sign in</h1>' \
  'name="password"' \
  'client_id' \
  '!PHP 8'

run login-success \
  '"authed": true' \
  '"mock-access-token"' \
  'Welcome back'

run login-fail \
  '"authed": false' \
  'Invalid username or password supplied'

run logout \
  '"authed": false' \
  'signed out'

run not-found \
  'Page not found' \
  '"http": 404'

# --- Subscription screens ---------------------------------------------------
run list \
  'Event subscriptions' \
  'badge-active' \
  'badge-error' \
  'webhook.example.com/event' \
  'zz99887766' \
  'Expires (ET)' \
  'data-sort' \
  'data-status-filter' \
  'data-export' \
  'href="/docs"' \
  'data-tip="View"' \
  'data-tip="Edit"' \
  'data-tip="Delete"' \
  'data-ajax-delete' \
  'data-stat="total"' \
  'data-stat-count' \
  'href="/logs"' \
  'href="/approvals"' \
  '!>View</a>'

run list-empty \
  'No subscriptions yet'

run show \
  'Scope filters' \
  'Posts attempted' \
  'abc123def456' \
  'Copy id' \
  'Created (ET)'

run create-form \
  'Event model' \
  'Post URL' \
  'name="domain"' \
  'Create subscription' \
  '!name="user-scope"' \
  '!name="preferred-server"' \
  '!name="subscription-geo-support"' \
  '!name="subscription-expires-datetime"'

run create-form-super \
  'name="domain"' \
  '!name="reseller"' \
  '!name="user-scope"'

run create-form-office \
  '!name="domain"' \
  '!name="reseller"' \
  '!name="user-scope"' \
  'name="user"' \
  '1180.DynaCloud' \
  'Office Manager' \
  '!href="/approvals"' \
  'approval request to Dynalink' \
  'Do not remind me today'

run docs \
  'Message payload' \
  'Messagesession payload' \
  'Call payload' \
  'CDR payload' \
  'Presence payload' \
  'Subscriber payload' \
  '<details' \
  'data-tip' \
  'docs/payloads.json' \
  'type-chip'

# --- Create / update / delete ------------------------------------------------
run create-valid \
  '"authed": true' \
  'Subscription created'

run create-invalid \
  'Enter a valid http(s) URL' \
  'input-error' \
  'not-a-url'

run update-ok \
  'Subscription updated'

run delete-ok \
  'Subscription deleted'

run update-api-reject \
  'The API rejected this update for your scope.' \
  '!Subscription updated'

run delete-space-id \
  'Subscription deleted'

# Approval workflow: below Super User, edit/delete must file a request
# (never hit the API directly — the mock would flash a direct success),
# then Super User reviews it on /approvals.
run request-update-office \
  'submitted for approval' \
  '!Subscription updated'

run request-delete-office \
  'submitted for approval' \
  '!Subscription deleted'

run approvals-page \
  'Approval requests' \
  'abc123def456' \
  '6001@1180.DynaCloud' \
  '1180.DynaCloud' \
  'Pending' \
  'Approve' \
  'Reject'

run approvals-approve \
  'Approved' \
  'abc123def456'

run approvals-reject \
  'rejected'

run approvals-office \
  'only available to Super User' \
  '!href="/approvals"'

run create-api-fail \
  'already exists'

# Requires the earlier scenarios to have written their events to the log:
# login failures carry (HTTP 401) + the API's own message, and the failed
# create carries (HTTP 400) + the API's rejection text.
run logs \
  'Activity log' \
  'Login success' \
  'Login failed' \
  'HTTP 401' \
  'HTTP 400' \
  'already exists' \
  'rejected this update' \
  'Created' \
  'Updated' \
  'Deleted' \
  'Requested' \
  'Approved' \
  'Rejected' \
  'Time (ET)' \
  'data-filter' \
  'href="/logs"'

run logs-office \
  'only available to Super User' \
  '"http": 403' \
  '!href="/logs"'

# --- Session security --------------------------------------------------------
run csrf-fail \
  'form session has expired'

run expired-token \
  'refreshed-access-token' \
  'Event subscriptions'

echo "== $PASS passed, $FAIL failed =="
[ "$FAIL" -eq 0 ]
