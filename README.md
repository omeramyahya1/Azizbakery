# Aziz Bakery — QR menu

A bilingual (Arabic / English) menu page plus a password-protected Arabic editor so the
bakery can change prices, items and sections themselves. Runs on any shared hosting with
PHP 7.4+ (Plesk, cPanel, …). No database: the menu is a JSON file on the server.

| URL | What |
| --- | --- |
| `/` | Public menu (point the QR code here) |
| `/admin/` | Editor for the bakery (Arabic, works on phones) |

## Project layout

```
src/data/menu.default.json   starting menu (only used until the first save from /admin/)
src/data/ui.ts               fixed labels (e.g. «اتصل للطلب»)
src/pages/index.astro        public menu — renders whatever menu data PHP injects
src/pages/admin/index.astro  editor
src/styles/tokens.css        shared colours / fonts
public/admin/api.php         editor API (login, save, change password)
public/private/lib.php       storage, validation, auth helpers
public/private/.htaccess     blocks browser access to private/ (Apache)
public/web.config            same for Windows/IIS hosting + index.php as default page
astro.config.mjs             build step: index.html → index.php + copies the seed menu
scripts/set-password.mjs     sets the initial admin password
```

## Build

```sh
npm install
npm run set-password          # prints a random initial password (or: npm run set-password -- "my-password")
npm run build                 # → dist/
```

`npm run set-password` is only needed once per machine; it writes
`public/private/initial-password.php` (git-ignored, contains only a bcrypt hash).

## First deploy (Plesk)

Works on Plesk for Linux (Apache + nginx, the default) and Plesk for Windows (IIS):
`.htaccess` files cover Apache, `web.config` covers IIS.

1. **Zip the build:** `cd dist && zip -r ../site.zip . && cd ..`. Zip the *contents*
   of `dist/`, not the folder itself, so the hidden `.htaccess` files are included.
2. **Pick PHP:** Plesk → **Websites & Domains** → your domain → **PHP** (or
   *PHP Settings*): choose PHP **8.x** (7.4+ works) and the handler
   **FPM application served by Apache** (or *FastCGI*). Avoid *Apache module*: PHP must
   run as your subscription user to save the menu.
3. **Upload:** **Files** (File Manager) → open `httpdocs` → delete the default
   `index.html` Plesk puts there → **Upload** `site.zip` → select it →
   **Extract Files** → then delete `site.zip`.
4. **Check:** open `https://your-domain/check.php`; every line should say OK.
   Then delete `check.php`.
5. **Security check:** open `https://your-domain/private/menu.default.json`; it
   must show an error (403/404), not the data. If you see the data, the site is running
   nginx-only: go to **Apache & nginx Settings** → *Additional nginx directives*, add
   the line below, then press OK and check again.
   ```
   location ^~ /private/ { deny all; }
   ```
6. **HTTPS:** **SSL/TLS Certificates** → *Install* a free **Let's Encrypt**
   certificate, then turn on **Permanent SEO-safe 301 redirect from HTTP to HTTPS**
   in **Hosting Settings**.
7. **Password:** open `https://your-domain/admin/`, log in with the initial
   password and change it from «الحساب» at the bottom before handing over.
8. **QR code:** make it for `https://your-domain/`.

## Updating the site later (design changes)

Rebuild and upload `dist/` again. Overwriting is safe: the client's data lives in files
the build never contains:

```
private/menu.json      the live menu
private/auth.php       the changed password
private/backups/       last 30 versions of the menu
private/throttle.php   failed-login counter
```

Just don't delete the `private/` folder.

## Support tasks

All support tasks are done in Plesk → **Files** inside `httpdocs`.

- **Restore an older menu:** in `private/backups/`, copy the wanted
  `menu-YYYYMMDD-HHMMSS-xxxx.json` over `private/menu.json`.
- **Client forgot the password:** delete `private/auth.php` — the initial password
  works again. (To use a new one instead: `npm run set-password`, upload
  `dist/private/initial-password.php` after building, and delete `private/auth.php`.)
- **Locked out after 5 wrong tries:** wait 10 minutes, or delete `private/throttle.php`.
