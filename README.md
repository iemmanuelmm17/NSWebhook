# NSWebhook — Webhook Subscription Management Portal

A small PHP 8.1 management portal for NetSapiens **event subscriptions** (webhooks).
Sign in with your NetSapiens credentials (OAuth 2.0), then **view, add, update and
delete** webhook subscriptions from a dark-mode-friendly dashboard.

## Features

- **Login page** — authenticates against the NetSapiens OAuth token endpoint
  (`POST /ns-api/v2/tokens`, `grant_type=password`) using the `client_id` /
  `client_secret` from the config file. Refresh tokens are handled transparently.
- **Subscription management**
  - **View list** — `GET /ns-api/v2/subscriptions` with status/health stats and a live filter
  - **View one** — `GET /ns-api/v2/subscriptions/{id}`
  - **Add** — `POST /ns-api/v2/subscriptions`
  - **Update** — `PUT /ns-api/v2/subscriptions/{id}` (incl. resetting `error-count` / `posts-count` to `0`)
  - **Delete** — `DELETE /ns-api/v2/subscriptions/{id}` with confirmation
- **Dark mode** — toggle in the header, persisted in `localStorage`,
  defaults to the OS `prefers-color-scheme`.
- Session-hardened cookies (`HttpOnly`, `SameSite=Lax`), CSRF tokens on every
  state-changing request, and output escaping throughout.

## Requirements

- PHP **8.1+** with `json` (and preferably `curl`; streams are used as fallback)
- Outbound HTTPS access to your NetSapiens API server

## Setup

1. **Configure credentials** in `config/config.php`:

   ```php
   'api_base_url'  => 'https://ns-api.com',   // your server hostname
   'client_id'     => '...',
   'client_secret' => '...',
   ```

   To keep real secrets out of git, create `config/config.local.php` (git-ignored)
   returning an array of overrides — it is merged over `config/config.php`.

2. **Run** (development):

   ```bash
   php -S 0.0.0.0:8080 -t public public/index.php
   ```

   Then open `http://localhost:8080`. For production, point your web server's
   document root at `public/` (Apache/nginx) — no rewrite rules are required
   beyond routing unknown paths to `public/index.php`.

3. **Sign in** with the NetSapiens username/password that has rights to manage
   event subscriptions for the scope you need.

## Demo mode (no credentials required)

Setting `'demo_mode' => true` (in `config/config.local.php`, which ships
enabled for evaluation) mocks the NetSapiens API with sample subscriptions
stored in your temp directory — **any username/password logs in**, and
add/edit/delete work against the local sample data. A banner is shown while
demo mode is active.

Before going live: set `demo_mode` to `false` (or delete
`config/config.local.php`) and put your real `client_id` / `client_secret`
in the config. OAuth calls are only made when demo mode is off.

## Tests

`tests/run.sh` runs 15 end-to-end scenarios (login success/failure/logout,
list/empty/view/create/update/delete, validation errors, CSRF rejection,
token refresh, 404) against `public/index.php` with a mocked API transport:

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

## Project layout

```
config/config.php        client id/secret, API base URL, app name
public/index.php         front controller + router
public/assets/           CSS (light/dark themes) and JS
src/                     Config, HTTP client, NsApi OAuth/CRUD client,
                         Auth/Session, controllers, router
views/                   PHP templates (layout, login, subscriptions/*)
```

## Notes on the API

- Docs: [Read subscriptions](https://docs.ns-api.com/v44.4/reference/readsubscriptions),
  [Create](https://docs.ns-api.com/v44.4/reference/createsubscription),
  [Update](https://docs.ns-api.com/v44.4/reference/updatesubscription),
  [Delete](https://docs.ns-api.com/v44.4/reference/deletesubscription),
  [Token](https://docs.ns-api.com/v44.4/reference/post_tokens).
- The `PUT` endpoint documents `model`, `post-url`, `subscription-geo-support`,
  `subscription-expires-datetime`, `preferred-server`, `error-count` and
  `posts-count` as editable — the edit form mirrors exactly that. Scope filters
  (`user-scope`, `reseller`, `domain`, `user`) are set at creation time.
- Counter resets are only accepted with the value `0` (handled by the checkboxes).
- New subscriptions report `pending` until the first successful post, then
  `active`; repeated failures flip them to `error`.

## Security

- Never commit real credentials — use `config/config.local.php`.
- All forms carry a per-session CSRF token; sessions regenerate on logout.
- API errors are surfaced to the user, but unhandled errors only go to the
  server log (`error_log`).
