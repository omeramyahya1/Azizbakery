# Aziz Bakery — QR menu

A bilingual (Arabic / English) menu page plus a password-protected Arabic editor so the
bakery can change prices, items and sections themselves. Runs on any shared hosting with
PHP 7.4+ (cPanel). No database: the menu is a JSON file on the server.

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
public/private/.htaccess     blocks browser access to private/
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

## First deploy (cPanel)

1. cPanel → **File Manager** → `public_html`.
2. Upload the **contents** of `dist/` (including the hidden `.htaccess` files —
   enable "Show Hidden Files" in File Manager settings). Zipping `dist/`, uploading the
   zip and using **Extract** is easiest.
3. Open `https://your-domain/check.php` — everything should say OK. Then delete `check.php`.
4. Open `https://your-domain/private/menu.default.json` — it must show an error (403),
   not the data.
5. Open `https://your-domain/admin/`, log in with the initial password and change it
   from «الحساب» at the bottom.
6. Turn on HTTPS (cPanel → SSL/TLS Status → AutoSSL) and make the QR code for
   `https://your-domain/`.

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

- **Restore an older menu:** in `private/backups/`, copy the wanted
  `menu-YYYYMMDD-HHMMSS-xxxx.json` over `private/menu.json`.
- **Client forgot the password:** delete `private/auth.php` — the initial password
  works again. (To use a new one instead: `npm run set-password`, upload
  `dist/private/initial-password.php` after building, and delete `private/auth.php`.)
- **Locked out after 5 wrong tries:** wait 10 minutes, or delete `private/throttle.php`.
