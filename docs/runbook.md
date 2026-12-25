# Domora runbook

Operational notes for the SuperHosting.BG SuperPro host. Replace `<user>` with the cPanel account name. App root on the host is typically `/home/<user>/domora` (code outside `public_html`).

## Cron jobs

Install by hand in cPanel » Cron Jobs. Use these variables at the top of each command (or expand them):

```bash
PHP=/opt/cpanel/ea-php85/root/usr/bin/php
APP=/home/<user>/domora
```

| Schedule (server time) | Command |
|---|---|
| `0 * * * *` | `$PHP $APP/bin/cron/cache-midnight.php` |
| `45 3 * * *` | `$PHP $APP/bin/cron/cleanup-images.php` |
| `0 4 * * *` | `$PHP $APP/bin/cron/prune.php` |

Set the cPanel **Cron Email** address to the admin inbox. Jobs print nothing on success (only a log line). Any cron email means a problem: the runner writes one STDERR line and sends `Грешка в планирана задача: …` to `mail.alerts_to`.

| Job | Purpose |
|---|---|
| `cache-midnight.php` | Hourly; purges the page cache at most once per Sofia calendar day (discount day boundaries). |
| `cleanup-images.php` | Nightly; deletes unused / orphan image rows and files (same work as manual `bin/cleanup-images.php`). |
| `prune.php` | Nightly; login attempts, rate limits, sessions, logs, tmp, mail files, order IP clearing, order anonymisation (D4), audit log. |

Locks live under `$APP/storage/cron-<name>.lock`. A second overlapping run exits 0 without doing work.

## Before launch and after config changes

Run `$PHP $APP/bin/check-release.php`. It lists placeholder contact details, development settings (debug, non-HTTPS URL, example mail addresses) and active products with price 0. Exit code 0 means nothing is left to fix.

## Orders and e-mail

Orders are saved before the notification e-mails are sent. Each e-mail is tried twice; if both attempts fail the order is kept and `order customer mail failed after retry` or `order shop mail failed after retry` appears in `storage/logs`. Search the log for `mail failed` after any host mail problem and contact the customers of orders that did not arrive.

## Performance

1. **OPcache** — cPanel » PHP Manager (or MultiPHP INI): `opcache.enable=1`, `opcache.validate_timestamps=1`, `opcache.revalidate_freq=60`.
2. **Page cache** — After deploy, hit a public product twice and confirm the second response has `X-Cache: HIT`:
   ```bash
   curl -sI https://<domain>/product/pocket | grep -i x-cache
   curl -sI https://<domain>/product/pocket | grep -i x-cache
   ```
   Admin edits clear the file cache; the next guest request should miss and show the new content.
3. **CPU budget** — Host limit is 3,700 CPU-minutes/month. For the first month, check cPanel » **CPU and Concurrent Connection Usage** weekly. A warning appears around 70% of the monthly allowance.
4. **If usage is high** — Inspect the access log for bot traffic on `/search?q=…` (query URLs are capped in the page cache but still cost PHP on a miss). Consider `Disallow: /search` in `robots.txt` (stage 12).

## Public-id product and category URLs

Product and category pages live at `/product/<9 digits>` and `/category/<9 digits>`
(`public_id` column, random, never derived from the database id). Old slug URLs
(`/product/pocket`, `/category/mattresses`) and the legacy `*.html` URLs answer with a
301 to the new address, so the `slug` columns must be kept.

Deploying the change:

1. `php bin/migrate.php` — migration `006_public_ids.sql` adds `public_id` and gives every
   existing row a random value.
2. Purge the page cache (`bin/cron/cache-midnight.php` or empty `storage/cache`), since
   cached pages are keyed by path.
3. Resubmit `/sitemap.xml` in Search Console.
