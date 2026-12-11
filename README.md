# NSWebhook — Webhook Subscription Management Portal

A small PHP 8.1 management portal for NetSapiens **event subscriptions** (webhooks).
Sign in with your NetSapiens credentials (OAuth 2.0), then **view, add, update and
delete** webhook subscriptions from a dark-mode-friendly dashboard.

## Features

- **Login page** — authenticates against the NetSapiens OAuth token endpoint
  (`POST /ns-api/v2/tokens`, `grant_type=password`) using the `client_id` /
  `client_secret` from the config file. Refresh tokens are handled transparently.
- **Scope-driven forms** — the user-scope dropdown is gone; the scope always
  comes from the signed-in token:
  - **Super User** → domain field shown and *required*
  - **any other scope** (e.g. Office Manager) → domain hidden; it is taken
    from the token
  - `user` left blank defaults to `*`; `subscription-geo-support` is always
    forced to `yes`; reseller, user-scope, preferred-server and expires are
    never sent
- **Subscription management**
  - **View list** — `GET /ns-api/v2/subscriptions` with separate **Domain** and
    **User** columns, **sortable headers** (click any column), status totals that
    **filter the table when clicked**, a live text filter, and **Export Excel**
    (exports exactly the rows currently shown)
  - **View one** — `GET /ns-api/v2/subscriptions/{id}`
  - **Add** — `POST /ns-api/v2/subscriptions`
  - **Update** — `PUT /ns-api/v2/subscriptions/{id}` (**Super User only** —
    the Edit action is hidden below that scope and the route answers a
    friendly 403)
  - **Delete** — `DELETE /ns-api/v2/subscriptions/{id}` with confirmation
    (Super User; below Super User it files an approval request instead)
- **Eastern-time display** — all timestamps are shown in US Eastern
  (`America/New_York`); the API's own timezone is configured with `api_timezone`
  (default `UTC`).
- **Toast notifications** — every successful add/update/delete (and every error)
  appears as an auto-dismissing toast; no raw HTTP status codes are ever shown —
  errors are plain-language messages, details go to the server log.
- **Docs tab** — a read-only payload reference (`/docs`) rendered from the
  git-tracked `docs/payloads.json` file: the JSON your endpoint receives per
  model (`message`, `messagesession` to start), values **redacted**, and a
  hover **tooltip** on every field explaining its type (string, int, float,
  datetime, null, …) and meaning. There is no UI to create/edit/delete docs —
  they are managed through the file only.
- **Activity logs** — sign-ins (success **and** failure), subscription
  create/update/delete, approval requests/decisions and errors are appended to
  `storage/logs/activity.jsonl` (auto-rotated, git-ignored). A **Logs** page in
  the nav shows them newest first with type badges, search and sorting —
  **visible and accessible only to Super User accounts** (other scopes get a
  403 and no nav link).
- **Approval workflow** — editing is Super User only; below that scope,
  **delete** files an approval request (`storage/approvals.json`) recording
  the subscription id, the current record, and the requesting **extension and
  domain** (e.g. `6001@1180.DynaCloud`). Super Users review them on the
  **Approvals** page (nav shows the pending count) with icon approve/reject
  buttons and a **Handled by** column: Approve applies the change with their
  own Super User credentials, Reject declines it — every step lands in the
  activity log. On login, non–Super User accounts see a notice explaining the
  workflow with a **“Do not remind me today”** option (stored per user, per
  day).
- **Dark mode** — toggle in the header, persisted in `localStorage`,
  defaults to the OS `prefers-color-scheme`.
- Session-hardened cookies (`HttpOnly`, `SameSite=Lax`), CSRF tokens on every
  state-changing request, and output escaping throughout.

## Requirements

- PHP **8.1+** with `json` (and preferably `curl`; streams are used as fallback)
- Outbound HTTPS access to your NetSapiens API server
- Apache with `mod_rewrite` (for the bundled `.htaccess`) or any server that can
  route unknown paths to `public/index.php`

## Setup

1. **Configure credentials** in `config/config.php`:

   ```php
   'api_base_url'  => 'https://ns-api.com',   // your server hostname
   'client_id'     => '...',
   'client_secret' => '...',
   'api_timezone'  => 'UTC',                  // timezone the API writes stamps in
   ```

   To keep real secrets out of git, create `config/config.local.php` (git-ignored)
   returning an array of overrides — it is merged over `config/config.php`.

2. **Run** (development):

   ```bash
   php -S 0.0.0.0:8080 -t public public/index.php
   ```

   Then open `http://localhost:8080`.

3. **Sign in** with the NetSapiens username/password that has rights to manage
   event subscriptions for the scope you need.

## Deployment (plain URL, no port)

Point the Apache **document root straight at `public/`** — the bundled
`public/.htaccess` routes every non-file request through `index.php`, so the
portal is simply `https://your-host/` (no `:8080` needed):

```apache
<VirtualHost *:443>
    ServerName portal.example.com
    DocumentRoot /var/www/nswebhook/public
    <Directory /var/www/nswebhook/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

Alternatively keep the document root at the **repository root**: the top-level
`.htaccess` forwards everything into `public/` and blocks internal directories
(`config`, `src`, `views`, `tests`, `docs`, `.git`, …) from being served.

## Demo mode (no credentials required)

Setting `'demo_mode' => true` (in `config/config.local.php`, which ships
enabled for evaluation) mocks the NetSapiens API with sample subscriptions
stored in your temp directory — **any username/password logs in**, and
add/edit/delete work against the local sample data. A banner is shown while
demo mode is active.

Before going live: set `demo_mode` to `false` (or delete
`config/config.local.php`) and put your real `client_id` / `client_secret`
in the config. OAuth calls are only made when demo mode is off.

## Docs tab (payload reference)

`docs/payloads.json` is the single source of truth for the `/docs` page. Each
entry has a `key` (the subscription model), a `fields` map
(`type` + `note` per variable) and a redacted `payload` example. The page
renders that JSON with hover tooltips per field — **view-only in the UI**; to
change the documentation, edit the file (a PHP or JSON file both work — the
controller reads JSON).

## Tests

`tests/run.sh` runs 18 end-to-end scenarios (login success/failure/logout,
list/empty/view/create/update/delete, Super User vs Office Manager forms,
docs page, validation errors, CSRF rejection, token refresh, 404) against
`public/index.php` with a mocked API transport:

```bash
bash tests/run.sh                 # needs a PHP 8.1+ CLI
PHP_BIN=/path/to/php bash tests/run.sh
```

All PHP files can additionally be syntax-checked with `php -l`.

## Routes

| Method | Path                         | Action                |
|--------|------------------------------|-----------------------|
| GET    | `/login`                     | Login page            |
| POST   | `/login`                     | Authenticate (OAuth)  |
| POST   | `/logout`                    | Sign out              |
| GET    | `/`                          | List subscriptions    |
| GET    | `/subscriptions/create`      | Add form              |
| POST   | `/subscriptions/create`      | Create                |
| GET    | `/subscriptions/{id}`        | View one              |
| GET    | `/subscriptions/{id}/edit`   | Edit form             |
| POST   | `/subscriptions/{id}/edit`   | Update                |
| POST   | `/subscriptions/{id}/delete` | Delete                |
| GET    | `/docs`                      | Payload reference     |
| GET    | `/logs`                      | Activity log (Super User only) |
| GET    | `/approvals`                 | Approval requests (Super User only) |
| POST   | `/approvals/{id}/approve`    | Apply an approved request |
| POST   | `/approvals/{id}/reject`     | Reject a request |

## Project layout

```
config/config.php        client id/secret, API base URL, timezone, app name
docs/payloads.json       redacted per-model payload examples + field tooltips
storage/logs/            activity log (jsonl, git-ignored, auto-rotated)
storage/approvals.json   pending/resolved approval requests (git-ignored)
public/index.php         front controller + router
public/.htaccess         Apache rewrite → index.php
.htaccess                Apache rewrite → public/ (root-docroot setups)
public/assets/           CSS (light/dark themes) and JS (toasts/sort/export)
src/                     Config, HTTP client, NsApi OAuth/CRUD client,
                         Auth/Session, controllers, router
views/                   PHP templates (layout, login, docs, subscriptions/*)
tests/                   integration suite with mocked API transport
```

## Notes on the API

- Docs: [Read subscriptions](https://docs.ns-api.com/v44.4/reference/readsubscriptions),
  [Create](https://docs.ns-api.com/v44.4/reference/createsubscription),
  [Update](https://docs.ns-api.com/v44.4/reference/updatesubscription),
  [Delete](https://docs.ns-api.com/v44.4/reference/deletesubscription),
  [Token](https://docs.ns-api.com/v44.4/reference/post_tokens).
- Creating sends **exactly** these fields and nothing else: `model`,
  `post-url`, `subscription-geo-support` (always `yes`), `domain` (from the
  token's scope) and `user`.
- Updating sends the official PUT schema only: `model`, `post-url`,
  `subscription-geo-support` (always `yes`). Scope is not part of the body.
  Super User applies updates/deletes directly on
  `/ns-api/v2/subscriptions/{id}`; below Super User the plain write routes
  answer `401 Invalid Scope [APP001]` (and the `/domains/{domain}/…`
  alternatives answer `No Route Found` on current builds), so those scopes
  go through the approval workflow instead.
- New subscriptions report `pending` until the first successful post, then
  `active`; repeated failures flip them to `error`.

## Security

- Never commit real credentials — use `config/config.local.php`.
- All forms carry a per-session CSRF token; sessions regenerate on logout.
- API/HTTP error details are written to `error_log`; users only ever see
  friendly messages.
- Internal directories are never web-served (see `.htaccess` rules).
