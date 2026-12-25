# Domora hosting facts (SuperHosting.BG SuperPro)

Host checks to complete before launch.

**Status: not done.** The SuperPro account was not available when this was written, so every value below is `pending`. Fill it in during step 1 of `docs/deploy.md`. Two results change the configuration: the `REMOTE_ADDR` row (if the host is behind a proxy, set `security.trusted_proxies`) and the PHP version (the code is tested on 8.3 and written for 8.5).

## PHP check (`bin/server-check.php`)

Run on the host (after copying the script):

```bash
scp -P 1022 bin/server-check.php <user>@<host>:~/server-check.php
ssh -p 1022 <user>@<host> '/opt/cpanel/ea-php85/root/usr/bin/php ~/server-check.php'
```

| Check | Result |
|---|---|
| php_version | pending |
| Required extensions (`pdo_mysql`, `mbstring`, `gd`, `fileinfo`, `sodium`, `openssl`, `json`, `ctype`) | pending |
| Optional extensions (`intl`, `opcache`, `curl`) | pending |
| GD WebP / AVIF | pending |
| `upload_max_filesize` ≥ 16M | pending |
| `post_max_size` ≥ 20M | pending |
| `memory_limit` ≥ 256M | pending |
| `max_execution_time` | pending |
| `session.save_path` | pending |
| `PASSWORD_ARGON2ID` | pending |
| `random_bytes(32)` | pending |
| `mail()` | pending |
| `rsync` | pending |

Paste the full script output here when available:

```
pending
```

## MariaDB (manual)

```sql
SELECT VERSION(), @@time_zone, @@character_set_server, @@collation_server, @@sql_mode;
```

| Fact | Value |
|---|---|
| VERSION() | pending |
| @@time_zone | pending |
| @@character_set_server | pending |
| @@collation_server | pending |
| @@sql_mode | pending |

## Apache / PHP runtime (manual)

| Check | Result |
|---|---|
| `.user.ini` in `public_html` is read (`upload_max_filesize=17M` then `phpinfo()`) | pending |
| `Header set X-Test 1` in `.htaccess` reaches the browser | pending |
| `Options -Indexes` accepted (no 500) | pending |
| `PUT` reaches PHP | pending (not required by design; recorded for the future) |
| `.css` / `.js` responses compressed (`Accept-Encoding: br, gzip`) | pending |
| `REMOTE_ADDR` seen by PHP vs real client IP (proxy?) | pending |

## Notes

- Expected PHP on host: 8.5 via `/opt/cpanel/ea-php85/root/usr/bin/php`.
- Local development machine: PHP 8.3 (code must run on both 8.3 and 8.5).
- Fill in this document when the SuperPro account exists, before the first deployment.
