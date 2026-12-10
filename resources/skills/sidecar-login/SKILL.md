---
name: sidecar-login
description: Open this Laravel app in a browser and log in as one of its users through DevSquad Sidecar. Use whenever a task needs the app open in a browser (built-in browser, Chrome, Playwright), a page behind login, a check "as an admin" or "as user X", or the user asks to log in or switch user. Local, sandbox and staging only.
---

# Log in to the app with Sidecar

Sidecar signs one-time login links for any user. Never type a password into the login form, and never build a login link by hand.

## 1. Find how to run artisan

Read the project's CLAUDE.md or AGENTS.md first: it may already say how. Otherwise:

- A `docker-compose.yml` / `compose.yaml` with the app service running: `docker compose exec -T <app-service> php artisan …`
- Laravel Sail: `./vendor/bin/sail artisan …`
- Otherwise: `php artisan …`

Running `php artisan` on the host of a Docker project fails or reads the wrong database. Silence compose warnings with `2>/dev/null` when you capture the output.

## 2. Find the URL to open

Open the app at **`http://localhost:<port>`**, where `<port>` is the port of `APP_URL` in `.env` (for example `APP_URL=http://myapp.test:8082` gives `http://localhost:8082`).

- Never open the Vite dev server (the URL in `public/hot`, `VITE_PORT`, or the "Local:" line of `npm run dev`). It only serves assets; the app is not there.
- Do not open the custom host of `APP_URL` (`*.test`, `*.local`) in the built-in browser: it asks for permission and its assets may not load. Use localhost with the same port.
- If `APP_URL` has no port (Herd, Valet on port 80), localhost does not reach the app: use `APP_URL` as it is.

If the page loads without CSS or JavaScript, do not switch hosts. The usual cause is a `public/hot` file left behind by a Vite dev server that is no longer running: the page asks the Vite URL in it for assets and gets nothing. Check with `curl -s -o /dev/null -w '%{http_code}' "$(cat public/hot)/@vite/client"`. If Vite is down, tell the user and offer to start `npm run dev`, or to delete `public/hot` so the built assets in `public/build` load instead. Do neither without asking.

## 3. Pick the user

If the user named someone (a name, email, id or role), search for them:

```bash
php artisan sidecar:users "jane"          # name, email or id
php artisan sidecar:users --role=admin    # a role from the "Roles:" line
```

If they did not, list users and **ask which one** before logging in. Use your question tool when you have one: up to four users as options (name, email and role in each), the rest reachable by typing a name. With many users, ask for the role first. Do not pick a user on your own, unless the user told you to.

```bash
php artisan sidecar:users --limit=20
```

## 4. Log in

```bash
php artisan sidecar:login-url <id> --base=http://localhost:<port> --redirect=/path/to/page
```

It prints one link. Open it exactly as printed, in one piece:

- Quote it in the shell. An unquoted `&` cuts the link.
- Never write it as `&amp;` (Markdown and HTML copies do that).
- It lasts 60 minutes (`--minutes=` to change). Make a new one each time instead of reusing an old one.

`--redirect` takes a path on the same host; any other host is ignored and you land on `/`.

## When the link answers 403

The page says why. Fix that and generate a new link:

- **has "&amp;" where "&" should be**: the link was HTML-escaped. Open the raw link.
- **has no signature**: the query string was cut, usually at an unquoted `&`.
- **has expired**: generate a new one.
- **was changed after it was signed**: something rewrote the link, or it was made by another app or `APP_KEY`. Generate it with this project's artisan.
- **Sidecar is disabled**: `DS_SIDECAR_ENABLED` is off, or the app runs in production. Tell the user; do not change it yourself.
