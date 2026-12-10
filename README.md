# DevSquad Sidecar

A Laravel library that lets developers and QA test Laravel apps directly from the browser — run Tinker code, artisan commands, manipulate the fake clock, and impersonate users.

**Requirements:** PHP `^8.2`, Laravel `^11`

---

## Install

Run from inside your Laravel project root:

```bash
bash <(curl -fsSL https://raw.githubusercontent.com/elitedevsquad/sidecar-laravel/3.x/install.sh)
```

The script handles everything automatically:
- `composer require elitedevsquad/sidecar-laravel --dev`
- Publishes `config/devsquad-sidecar.php`
- Writes all `.env` variables (auto-detects APP_URL, mail server, git remote)
- Mirrors keys into `.env.example`
- Injects the CSRF meta tag into any blade layout that has `<html>`, `<body>` and `<meta>`

After running, complete the **User Mapping** step below.

### Manual Setup

If you prefer not to use the install script:

```bash
composer require elitedevsquad/sidecar-laravel --dev
php artisan vendor:publish --tag="devsquad-sidecar"
```

Then add the env variables below, configure user mapping, and ensure the CSRF meta tag is in your main layout:

```html
<meta name="csrf-token" content="{{ csrf_token() }}">
```

---

## User Mapping

In `AppServiceProvider.php`, configure Sidecar inside a `class_exists()` guard so the app does not break when the package is absent (e.g. production with `--no-dev`):

```php
public function boot(): void
{
    if (class_exists(\EliteDevSquad\SidecarLaravel\Sidecar::class)) {
        \EliteDevSquad\SidecarLaravel\Sidecar::$userMap = [
            'id'    => 'id',
            'name'  => 'first_name',
            'role'  => 'role.name',
            'email' => 'email',
        ];

        \EliteDevSquad\SidecarLaravel\Sidecar::$userBuilder = \App\Models\User::with('role');
    }
}
```

## Log in from Playwright or an AI agent

Print a signed link and open it in the browser. No CSRF token and no sidecar UI needed:

```bash
php artisan sidecar:login-url 1 --base=http://localhost:8082 --redirect=/dashboard
```

The signature does not include the host, so a link works on any host that serves the app (localhost, a worktree port, a tunnel). `--redirect` must be on the same host. Links expire after `--minutes` (default 60): ask for a new one instead of reusing an old one. A rejected link answers 403 with the reason (expired, cut at an `&`, `&` escaped as `&amp;`, changed).

Find the user to log in as with `sidecar:users`, which searches by name, email or id:

```bash
php artisan sidecar:users "jane" --role=admin --limit=20
```

`install.sh` publishes a Claude Code skill to `.claude/skills/sidecar-login` that teaches the agent this flow: open the app on `http://localhost:<port>`, never the Vite dev server, list users and ask which one, then log in. To publish or refresh it by hand:

```bash
php artisan vendor:publish --tag=devsquad-sidecar-skills --force
```

---

## Environment Variables

The install script writes these automatically. Reference for manual setup or code review:

```env
# DevSquad Sidecar
DS_SIDECAR_ENABLED=true
VITE_DS_SIDECAR_ENABLED="${DS_SIDECAR_ENABLED}"
DS_SIDECAR_TINKER_ENABLED=true
DS_SIDECAR_TINKER_USE_BATCH=true
DS_SIDECAR_TINKER_TIMEOUT=60
DS_SIDECAR_COMMANDS_ENABLED=true
DS_SIDECAR_FAKE_CLOCK_ENABLED=true
DS_SIDECAR_FAKE_CLOCK_DATABASE=false
DS_SIDECAR_PRESENCE_ENABLED=true
DS_SIDECAR_PRESENCE_REQUIRE_CONFIRM=true
DS_SIDECAR_ACTIVITY_RETENTION_DAYS=2
DS_SIDECAR_ACTIVITY_CLEANUP_SCHEDULE=true
DS_SIDECAR_ALLOWED_IPS="127.0.0.1"
DS_SIDECAR_BRANCH_URL=https://github.com/your-org/your-repo/tree/
DS_SIDECAR_LINK_MAIL=http://localhost:8025
DS_SIDECAR_LINK_ENVOYER=""
```

**`DS_SIDECAR_ALLOWED_IPS`** supports exact IPs, CIDR ranges, and prefix matching:
```env
DS_SIDECAR_ALLOWED_IPS="127.0.0.1,192.168.1.0/24,10.0.0"
```

**`DS_SIDECAR_PRESENCE_*`** — who is testing a shared environment and the timeline of what they ran. Off on local, on everywhere else unless set to `false`. Stored in `storage/app/sidecar/`; `php artisan sidecar:activity:clear` removes old activity (`--days=N`, `--all`, `--dry-run`) and runs daily when the schedule switch is on.

**`HEADER_BRANCH_NAME`** — on servers without git (e.g. Envoyer), inject via release hook:
```bash
cd {{ release }}
sed -i '/HEADER_BRANCH_NAME/d' .env
echo HEADER_BRANCH_NAME="{{ branch }}" >> .env
```

---

## Frontend

**Laravel apps (auto-inject enabled):** no action needed. The Sidecar JS is injected automatically before `</body>` on every non-production HTML response.

**Laravel apps with Vite (auto-inject disabled):** if you set `DS_SIDECAR_AUTO_INJECT_ASSETS=false` in your `.env`, load Sidecar manually in your JavaScript entry point:

```bash
touch resources/js/devsquad-sidecar.js
```

```javascript
// resources/js/devsquad-sidecar.js
import { Sidecar } from "../../vendor/elitedevsquad/sidecar-laravel/resources/js/index.js";

if (import.meta.env.VITE_DS_SIDECAR_ENABLED === "true") {
    document.addEventListener("DOMContentLoaded", () => new Sidecar());
}
```

```javascript
// resources/js/app.js
import "./devsquad-sidecar";
```

Then build your assets:

```bash
npm run build
```

**External apps (Next.js, Nuxt, etc.):** the bundle is served by the Laravel route `GET /__devsquad-sidecar/assets/js` and reads `window.__sidecarBaseUrl` at runtime to prefix all API calls.

```javascript
// e.g. pages/_app.js, app/layout.js, plugins/sidecar.js
if (process.env.NODE_ENV !== 'production') {
    window.__sidecarBaseUrl = process.env.NEXT_PUBLIC_APP_URL ?? 'https://your-laravel-app.com';
    const s = document.createElement('script');
    s.src = window.__sidecarBaseUrl + '/__devsquad-sidecar/assets/js';
    s.defer = true;
    document.head.appendChild(s);
}
```

**Fake Clock:**
- Setting a clock anchors "now" at the chosen instant and **keeps ticking** in real time (it no longer freezes time).
- Web requests are scoped to your **browser session**, so a clock you set never leaks to other users or guests — normal app pages keep real time for everyone else.
- The clock is also mirrored to the shared **cache**, so **CLI processes** such as `php artisan schedule:run` pick it up. Each scheduler tick is a fresh process that re-reads the clock, so changing or resetting it takes effect without restarting anything.
- It is disabled in production and can be toggled with `DS_SIDECAR_FAKE_CLOCK_ENABLED`.
- A clock can be set for a while (`ttl`, in seconds): it then returns to real time on its own, in the browser, the scheduler and the workers. Without a `ttl` it stays until it is reset.
- Queue workers (`queue:work`, Horizon) read the clock again before each job, so a change takes effect without restarting them. Octane still captures it at boot.
- With `DS_SIDECAR_FAKE_CLOCK_DATABASE` (on by default when `APP_ENV=sandbox`), the database's `NOW()` and `CURRENT_TIMESTAMP` move with the clock, on MySQL and MariaDB. `SYSDATE()` does not.
