# LinkShield — Link Redirect & Referrer Privacy Manager

A lightweight, self-hosted PHP app for cloaked `/go/{slug}` redirects. Per link you choose **No referrer** (hide the source) or **Custom referrer** (the destination sees one of your own websites). It forwards and cleans tracking params and logs anonymized clicks. Dashboard with sidebar: Overview, Links, Analytics, Click logs, Referrer bridges, Settings. Uses SQLite, with no Composer needed at runtime.

## Requirements
- PHP **8.1+** with `pdo_sqlite` (enabled by default on almost every host)
- Apache (mod_rewrite) or Nginx, or PHP's built-in server for local use

## Folder structure
```
linkshield/
├── public/              ← web root (document root should point here)
│   ├── index.php        ← front controller / router
│   └── .htaccess
├── src/
│   ├── bootstrap.php    ← loads config, db, helpers
│   ├── db.php           ← SQLite connection + auto-migrations
│   ├── helpers.php      ← validation, IP anonymizing, device detect, CSRF, views
│   ├── auth.php         ← login, lockout, sessions
│   ├── Redirector.php   ← /go and /hop logic, param merge/strip, redirect modes, logging
│   ├── Admin.php        ← dashboard, link CRUD, logs, CSV export, URL preview
│   └── views/           ← layout, login, dashboard, link_form, logs
├── bin/hash-password.php
├── storage/             ← SQLite DB lives here (auto-created)
├── config.sample.php
├── .htaccess            ← only for "upload everything to public_html" hosting
└── nginx.conf.example
```

## Quick start (local)
```bash
cd linkshield
cp config.sample.php config.php

# 1) Generate your admin password hash and paste it into config.php → admin_password_hash
php bin/hash-password.php "YourStrongPassword"

# 2) Generate an app secret and paste it into config.php → app_secret
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"

# 3) Run
php -S 127.0.0.1:8080 -t public public/index.php
```
Open http://127.0.0.1:8080/login. The database and tables are created automatically on the first request.

## Deploy on hosting

**A. VPS / CloudPanel / cPanel with a custom document root (recommended)**
1. Upload the folder, for example to `/home/user/linkshield`.
2. Point the domain or subdomain document root to `linkshield/public`.
3. Create `config.php` as shown above, and set `base_url` (for example `https://go.yourdomain.com`).
4. Make `storage/` writable by PHP: `chmod 775 storage` (owner = web user).
5. Nginx: use `nginx.conf.example`. Apache: the `public/.htaccess` already handles routing.

**B. Shared hosting (you can't change the document root)**
Upload the **whole** `linkshield` folder contents into `public_html`. The root `.htaccess` routes everything into `public/` and blocks `config.php`, `src/`, `storage/` and `bin/`. Short links stay clean (`/go/slug`).

**Behind Cloudflare?** Set `'trust_proxy' => true` so the real visitor IP and country (`CF-IPCountry`) are used. Country headers are ignored unless `trust_proxy` is on, so visitors can't spoof them.

## How it works

### Redirect modes (per link)
| Mode | What the visitor's browser gets |
|---|---|
| **302 / 307 header** | `Location` + `Referrer-Policy: no-referrer` |
| **Meta refresh bridge** | Blank page with `<meta name="referrer" content="no-referrer">` + `<meta http-equiv="refresh" content="0;url=…">` |
| **JavaScript** | Blank page with no-referrer meta + `window.location.replace()` (nonce-based CSP, `<noscript>` meta fallback) |
| **Double-hop** (toggle) | First leg goes to `/hop?d=…&s=…` (HMAC-signed, expires after `hop_ttl` seconds, tamper-proof), then a blank bridge to the destination |

All redirect responses also send `Cache-Control: no-store` and `X-Robots-Tag: noindex`.

### Parameter handling
Final URL = target URL params → **static append params** → **incoming params** (when passthrough is on). Later params override earlier ones with the same key. Then the **strip list** (per link plus `global_strip_params` in config) removes keys. `utm_*` style wildcards work. The URL fragment (`#…`) is kept at the end.

Example: link target `https://shop.com/p?aff=1`, append `utm_source=tg&clickref=c1`, strip `fbclid`
`/go/deal?subid=99&fbclid=XYZ` → `https://shop.com/p?aff=1&utm_source=tg&clickref=c1&subid=99`

Use **Preview final URL** on the link form to test this before going live.

### Logging
Each GET click stores: time, slug, **anonymized IP** (IPv4 last octet zeroed, IPv6 /48), country (from `CF-IPCountry` or similar headers if present), device (mobile/tablet/desktop/bot), mode used, and the incoming referrer host (kept internally only, never forwarded). HEAD requests (link-preview pings) are redirected but not counted. Logs older than `log_retention_days` are pruned automatically. CSV export is under **Logs**.

## Custom referrer (referrer bridges)
Browsers decide the `Referer` header themselves, so no tool can fake it to a site you don't control. LinkShield sends the visitor **through a bridge page on your website**, so the destination sees that website as the referrer:

`/go/slug` → (302, no-referrer) → `https://yoursite.com/go.php?d=…&s=…` → destination (Referer: `https://yoursite.com/`)

1. **Referrer bridges → Add website bridge**: enter the URL where the file will live (must end in `.php`).
2. Click **File** to download the generated bridge (it contains a per-bridge secret) and upload it to exactly that path.
3. Click **Test**. It should show **Verified**.
4. On a link, choose **Custom referrer** and select the bridge.

There is also a **built-in bridge** (`/b` on this LinkShield domain) that needs no setup. Policy options: *Domain only* (`origin`, recommended) or *Full bridge page URL*. Bridge links are HMAC-signed and expire after the signed-link lifetime, so a bridge can't be used as an open redirect.

## Settings
Settings → **Account** changes username and password (stored hashed in the database, signs out other sessions). **Redirect defaults** sets the default method, global strip params, signed-link lifetime and log retention. These override `config.php`.

## Updating an existing install
```bash
cd /path/to/linkshield && git pull
```
Database migrations run automatically. `config.php` and `storage/` are never touched by updates.

## Rebuilding the CSS (only if you edit views)
```bash
npx tailwindcss@3 -i resources/app.css -o public/assets/app.css --minify
```

## Security notes
- Admin login uses `password_verify` (Argon2id/bcrypt hash in config), session regeneration, a UA-bound session, and an IP lockout (5 tries in 15 min by default).
- CSRF tokens on every POST; `X-Frame-Options: DENY` on admin pages.
- **Open-redirect protection:** only absolute `http(s)` targets with a real host. Blocked: `javascript:`, `data:`, protocol-relative `//`, `user@host` tricks, whitespace/backslashes, and loops back into `/go` or `/hop`. The final URL is re-validated at redirect time, and double-hop URLs are signed, so `/hop` can't be abused as an open redirect.
- Paused or unknown slugs return a plain 404.
- Keep `config.php` and `storage/` outside the web root (option A), or rely on the provided `.htaccess` deny rules (option B).

## Changing the password
Run `php bin/hash-password.php` again and replace `admin_password_hash` in `config.php`.
