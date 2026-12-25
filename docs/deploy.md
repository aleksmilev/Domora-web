# Deploying Domora to SuperHosting.BG (SuperPro)

Step-by-step guide for the first live deployment. Companion docs: `docs/runbook.md` (cron jobs, performance), `docs/server-facts.md` (host checks), `database/prod_seed/README.md` (old-site data).

Replace `<user>` with the cPanel account name and `<domain>` with the real domain. Commands run over SSH on the host unless noted.

```bash
PHP=/opt/cpanel/ea-php85/root/usr/bin/php
APP=/home/<user>/domora
```

## 0. Decisions before you start

- **Layout.** Code lives outside the web root at `$APP`; the contents of `public/` go to `public_html`. `public/index.php` finds the app through `public/.app-path.php`, which returns the app path (the file is gitignored, so create it on the server).
- **Uploads path.** `app/bootstrap.php` fixes uploads at `APP_ROOT/public/uploads`. With the split layout that is `$APP/public/uploads`, not `public_html/uploads`, so it would not be web-accessible. Symlink `public_html/uploads` to `$APP/public/uploads` and test an image upload before launch. Do not put the whole project inside `public_html`: `storage/` (logs, sessions), `database/` and `bin/` would then be reachable from the web.
- **Backups.** The app has no backup feature. Set up cPanel backups (or a backup job) before launch and keep a copy off the server.
- **Keep the old site running** until the new one is verified. Switch DNS last.

## 1. Check the server

1. Copy the check script and run it:
   ```bash
   scp -P 1022 bin/server-check.php <user>@<host>:~/server-check.php
   ssh -p 1022 <user>@<host> "$PHP ~/server-check.php"
   ```
2. Required: PHP 8.5, extensions `pdo_mysql`, `mbstring`, `gd`, `fileinfo`, `sodium`, `openssl`, `json`, `ctype`; `upload_max_filesize` ≥ 16M, `post_max_size` ≥ 20M, `memory_limit` ≥ 256M; Argon2id available.
3. Paste the output into `docs/server-facts.md` and fill in the MariaDB and Apache sections.

## 2. Create the database

cPanel » MySQL Databases: create a database and a user, give the user all privileges, and note the credentials. They go into `config.local.php` in step 4.

## 3. Upload the code

1. Upload the project to `$APP`, leaving out `.git`, `tests`, `tmp`, `storage`, `demo` (see step 7), `config/config.local.php` and `public/uploads`:
   ```bash
   rsync -av -e "ssh -p 1022" \
     --exclude .git --exclude tests --exclude tmp --exclude storage \
     --exclude config/config.local.php --exclude public/uploads \
     ./ <user>@<host>:domora/
   ```
2. Copy the contents of `public/` into `public_html` (including `.htaccess`). `public/router.php` is for local development only and can be left out.
3. If you use the split layout, create `public_html/.app-path.php`:
   ```php
   <?php return '/home/<user>/domora';
   ```
4. Copy `database/prod_seed/` to `$APP/database/prod_seed/` and `demo/assets/images/` to `$APP/demo/assets/images/`. Both are needed in step 7. `prod_seed` is gitignored, so it will not arrive with a git checkout.

## 4. Configure

Create `$APP/config/config.local.php` (never commit it):

```php
<?php
return [
    'env' => 'production',
    'debug' => false,
    'app_url' => 'https://<domain>',
    'db' => ['host' => 'localhost', 'port' => 3306, 'name' => '<db>', 'user' => '<dbuser>', 'pass' => '<password>'],
    'security' => ['app_key' => '<key>', 'hsts' => false],
    'mail' => [
        'from' => 'noreply@<domain>',
        'orders_to' => 'orders@<domain>',
        'alerts_to' => 'info@<domain>',
        'enabled' => true,
        'transport' => 'mail',
    ],
];
```

Generate `app_key` with:

```bash
$PHP -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
```

If the site is served through a reverse proxy or CDN (check the "REMOTE_ADDR vs real client IP" row in `docs/server-facts.md`), also set the proxy's addresses and the header that carries the visitor's address. Without this every visitor shares one IP and the order and login limits hit everybody at once:

```php
'security' => [
    'app_key' => '<key>', 'hsts' => false,
    'trusted_proxies' => ['203.0.113.0/24'],   // the proxy's own addresses (IP or CIDR)
    'client_ip_header' => 'X-Forwarded-For',   // or 'CF-Connecting-IP'
],
```

Order limits (`orders.rate_per_10min`, `orders.rate_per_day`) and `mail.enabled` can also be set here. `'enabled' => false` stops real e-mail from being sent (useful for a staging copy).

**Back up `app_key` somewhere safe.** If it is lost, anything encrypted with it cannot be decrypted. Set `hsts` to `true` in step 9, after HTTPS works.

## 5. Create the folders

```bash
cd $APP && $PHP bin/install-dirs.php
```

Creates `storage/*`, `public/uploads` and the uploads `.htaccess` (PHP execution blocked, images only).

## 6. Create the database schema

```bash
$PHP bin/migrate.php
```

## 7. Load the data from the old site

```bash
$PHP bin/migrate.php --dir=database/prod_seed
$PHP bin/seed-prod-images.php
$PHP bin/reindex-search.php
```

All three are safe to re-run. After this, the demo images folder is no longer needed.

## 8. Create the admin user

```bash
$PHP bin/create-admin.php --email=<email> --name="<name>"
```

It prompts for a password (at least 12 characters). Do not pass it on the command line.

## 9. HTTPS

1. cPanel » SSL/TLS Status: run AutoSSL for the domain.
2. In `public_html/.htaccess`, uncomment the two lines under `# HTTPS`. The `www.` → bare-domain redirect above them is already active; if `app_url` uses `www.`, reverse it (orders and admin login are refused on any host other than `app_url`'s).
3. Set `'hsts' => true` in `config.local.php`.

Admin login does not work without HTTPS, because the session cookie is `Secure` in production.

## 10. Cron jobs

Add the three jobs from `docs/runbook.md` in cPanel » Cron Jobs and set the Cron Email to the admin inbox:

| Schedule | Command |
|---|---|
| `0 * * * *` | `$PHP $APP/bin/cron/cache-midnight.php` |
| `45 3 * * *` | `$PHP $APP/bin/cron/cleanup-images.php` |
| `0 4 * * *` | `$PHP $APP/bin/cron/prune.php` |

## 11. PHP settings

cPanel » PHP Manager (or MultiPHP INI): `opcache.enable=1`, `opcache.validate_timestamps=1`, `opcache.revalidate_freq=60`. Confirm the upload limits from step 1.

## 12. Fill in the content

- **Prices are 0.** Every variant from the old site has `regular_price_cents = 0`. Set real prices in admin.
- **Contact and company details.** In admin, check the shared texts: phone, company name and EIK, address, e-mail, shop name and opening hours. They appear in the header, footer, product pages, the stores page and the order e-mails. If they were not loaded from `prod_005_content.sql`, the site shows placeholder values (`02 000 00 00`, `ЕИК 000000000`, `info@domora.example`).
- **Home page promotion.** Check the end date and wording of the home promotion; the default date is 2027-01-31.
- **Page texts.** About, delivery, payments, returns, terms and privacy: copy the full text from `legacy.shopcity` → `pages` into the content editor.

## 13. Verify

- [ ] `$PHP bin/check-release.php` prints no `PROBLEM` lines (placeholder contact data, config, prices of 0, mail settings).
- [ ] Home page, a category and a product load over HTTPS.
- [ ] Second request to a product page shows `X-Cache: HIT`:
  ```bash
  curl -sI https://<domain>/product/<id> | grep -i x-cache
  ```
- [ ] Admin login works at `/admin/portal`.
- [ ] Image upload works and the image displays (checks the uploads path from step 0).
- [ ] Test order sends mail to `orders_to`. Delete the test order afterwards.
- [ ] Public pages are indexable; `/admin` and `/api` responses carry `noindex`.
- [ ] Security headers are present (`curl -sI https://<domain>/` shows `Content-Security-Policy`, `Strict-Transport-Security`).
- [ ] Old shopcity.bg URLs you care about redirect with a 301.
- [ ] `/sitemap.xml` loads; submit it in Search Console.
- [ ] Logs under `storage/logs` show no errors.

## 14. Switch over

1. Take a backup (database and `public/uploads`) and keep a copy off the server.
2. Point DNS at the new host. Keep the old site available until DNS has propagated.
3. After a few days, check cPanel » CPU and Concurrent Connection Usage (limit 3,700 CPU-minutes/month; a warning appears near 70%).

## Not covered yet

- Backups: no job exists in the app.
- Two-factor login: not implemented. Admin login is email and password only (12-character minimum, five failed attempts from one IP address, or five for one email from one IP address, block further tries from that address for 15 minutes; 30 failures for one email from anywhere block it for 15 minutes too). Use long, unique admin passwords.
- If a notification e-mail for a new order cannot be sent, the order is still saved and the error `order … mail failed after retry` is written to `storage/logs`. Check the orders list in admin after any mail outage.
