# Domora

Domora is an online shop for a furniture and mattress retailer. It combines a public catalogue (search, filters, sorting, promotions, cart and checkout) with an admin area for managing products, categories, promotions, orders and page texts. The interface is in Bulgarian; prices are in euro.

It is a plain PHP application with no framework and no Composer dependencies. Data is stored in MariaDB.

## Requirements

- PHP 8.3 or newer (production runs 8.5) with `pdo_mysql`, `mbstring`, `gd`, `fileinfo`, `sodium`, `openssl`, `json`, `ctype`
- MariaDB 10.11 or newer
- Apache with `mod_rewrite` (production) or PHP's built-in server (development)

## Layout

| Path | Contents |
|---|---|
| `app/` | Code: `Core` (kernel, router, session, cache, mail), `Controllers`, `Models` (database access), `Services`, `Views`, `Content` (editable text registry) |
| `public/` | Web root: `index.php`, `.htaccess`, `assets/` (CSS, JS, fonts), `uploads/` (created on install, not in git) |
| `config/` | `config.php` (defaults) and `config.local.php` (per environment, not in git) |
| `database/` | `migrations/` (schema), `seed/` (demo data), `prod_seed/` (data from the old site, not in git) |
| `bin/` | Command-line tools (see below) and `cron/` jobs |
| `tests/` | Unit and integration tests |
| `docs/` | Deployment guide, runbook, host checks, accessibility review |
| `demo/` | The original static HTML prototype. Kept as a reference: the demo seed and some tests read from it. It is not deployed. |

## Local development

1. Create the config and start everything (needs Docker for MariaDB; uses host PHP if it has the extensions):

       ./bin/dev-start.sh

   This writes `config/config.local.php`, creates the storage folders, starts MariaDB on port 3307 and serves the site at <http://127.0.0.1:8000>.

2. Create the schema and demo data:

       php bin/migrate.php
       php bin/seed.php

3. Create an admin user (it asks for the password):

       php bin/create-admin.php --email=you@example.com --name="Your name"

Public pages are at `/`. The admin login is `/admin/portal`; after login the editor is at `/admin` and the management screen at `/admin/manage`.

Set `mail.transport` to `file` locally; e-mails are then written to `storage/mail/`.

## Tests

    php bin/test.php            # everything (about 7 minutes)
    php bin/test.php Cart       # only tests whose name contains "Cart"

Integration tests need the `db_test` database from `config.local.php` (created by `dev-start.sh`). It must differ from `db`, because the tests empty it.

## Command-line tools

| Command | Purpose |
|---|---|
| `bin/migrate.php [--dir=…]` | Apply schema migrations (or a data folder such as `database/prod_seed`) |
| `bin/seed.php` | Load the demo catalogue and content |
| `bin/create-admin.php` | Create an admin user |
| `bin/admin-set-active.php` | Enable or disable an admin user |
| `bin/reindex-search.php` | Rebuild the product search text |
| `bin/cleanup-images.php` | Delete unused images (also runs nightly from cron) |
| `bin/install-dirs.php` | Create `storage/*` and `public/uploads` |
| `bin/server-check.php` | Check a host for the required PHP features |
| `bin/check-release.php` | Pre-launch check: placeholder data, config and prices |
| `bin/smoke.php` | Quick request-level smoke test of a running site |

## Going live

See [docs/deploy.md](docs/deploy.md) for the step-by-step guide, [docs/runbook.md](docs/runbook.md) for cron jobs and operations, and [docs/server-facts.md](docs/server-facts.md) for host checks. Run `php bin/check-release.php` before switching DNS.
