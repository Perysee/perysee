# Perysee

**See what matters.** Self-hosted web analytics: PHP 8.3+ / Laravel 13 / Vue 3, MariaDB 10.11, 11.4 or 11.8.

Website: [perysee.com](https://perysee.com). Documentation: [docs.perysee.com](https://docs.perysee.com).

This folder is the root of the public repository [Perysee/perysee](https://github.com/Perysee/perysee). The landing page and the product documentation live in `../perysee-web/`.

## Installation

```sh
curl -fsSL https://get.perysee.com | bash
```

The installer asks for the mode (`--mode cpanel`, `docker` or `manual` to force one), checks every file against `SHA256SUMS` and never replaces an existing installation. A specific version installs from its own address: `https://get.perysee.com/releases/vX.Y.Z/install.sh`.

| Mode | What the installer does | Requirements |
| --- | --- | --- |
| `cpanel` | With the local `uapi` command, creates the subdomain (root `public/`), the database and its user, picks the newest PHP 8.3+ and schedules the cron. Only adds new things, and undoes what it created if a step fails. | SSH on the cPanel account |
| `docker` | Builds the image from the verified release, then starts the application, its scheduler and MariaDB. Upgrade: `--mode docker --upgrade --target <folder>`. | Docker with `compose`, `openssl`, an HTTPS reverse proxy in front of `127.0.0.1:8080` |
| `manual` | Puts the files in place; the domain, web PHP, database and cron are left to you. | PHP CLI 8.3+, an empty MariaDB database |

The administrator is created with a password you type (hidden prompt) or a generated one, shown once. It is never passed as an argument. `--finish` chooses what comes next:

- `browser` (default in manual mode): a private link `https://domain/install#secret=…` opens the wizard already unlocked;
- `terminal`: `php artisan perysee:install` does the rest (`PERYSEE_DB_PASSWORD` and `PERYSEE_ADMIN_PASSWORD` can come from the environment);
- `none`: only the files are put in place.

**Without a terminal**: download `https://get.perysee.com/perysee.zip`, extract `perysee/` outside the web root, point the domain at `perysee/public/` and open `/install`. The secret is in `storage/app/private/installation/secret`.

**Backup and restore**: `php artisan perysee:backup` writes one archive with the database, the modules, the private files, the environment file and the application key; keep it private, off the server. `php artisan perysee:restore <archive>` replaces an instance with it, on the same server or another one, after verifying it (in Docker, run both with `docker compose exec --user www-data app …`). A Docker upgrade saves the database to `<folder>/backups/` first. The steps are in [DEVELOPMENT.md](DEVELOPMENT.md#sauvegarde-complète-et-restauration-adr-023).

**Hosting**: HTTPS, the domain root on `public/`, the application folder, `storage/` and `bootstrap/cache/` writable (never `0777`), and the cron `* * * * * cd FOLDER && php artisan schedule:run`. No Node, no Composer, no Redis, no permanent worker.

## Features

- Sites with allowed domains, exclusions and a time zone; members `owner`, `analyst`, `viewer` or `client` (ADR 017).
- Team: invitation by e-mail with a role, valid for 7 days. Without mail configured, the link is shown once to the owner; role changes, removal and leaving, always with one owner left.
- Public read-only share links (`/s/{token}`): sections of your choice, optional password and expiry, revocation. The token is stored only as a fingerprint.
- Goals: up to five per site (named event or page, per-session threshold), conversions attributed to the first touch, successive versions. A goal defined afterwards only counts the raw events still kept (90 days by default).
- Comparison with the previous period: the percentage only appears when it is reliable, otherwise the reason is shown.
- Lueur, the collector: identifier-free pageviews or sessions, configurable consent, named events, and, when turned on for a site, form tracking and internal search tracking.
- Reports: pages, sessions, sources (AI included), campaigns, devices, countries, crossed filters, funnels and Sankey journeys, CSV exports.
- Health page, adjustable retention and an assisted update with backup and rollback; automatic updates at night (fixes by default) and administrators told about new versions of the Core and of the modules.
- [Modules](#modules): the Core runs them, and the catalog lists the official ones (White label, Annotations, Alerts, Forms, Site search and more).

## Local development

Requirements: PHP 8.3+, Composer 2, Node 24.21.0 / npm 11 and Apple container for MariaDB.

```sh
composer install
bash scripts/mariadb.sh up
php scripts/configure-local.php
npm ci
npm run build
php artisan serve
```

Open [localhost:8000/install](http://localhost:8000/install). The details (local MariaDB, demonstration data, update, installer) are in [DEVELOPMENT.md](DEVELOPMENT.md).

## Checks

```sh
composer test
npm run test:distribution
npm run build
```

The fast suite uses SQLite. With MariaDB (`perysee_test`, a dedicated database; CI covers 10.11, 11.4 and 11.8):

```sh
bash scripts/mariadb.sh test-db
php scripts/configure-testing.php
composer test:mariadb
```

## Recovery

Back up `.env`, the database and the private files of the installation. Never delete the lock to reinstall and never regenerate `APP_KEY`.

Reset the password of an **existing** administrator, from a trusted terminal:

```sh
php artisan perysee:recover-admin admin@example.com
```

The command creates no account and grants no extra right; earlier sessions have to sign in again.

## Modules

A module is a folder (`module.json`, `src/`, `routes.php`, `database/migrations/`, `dist/module.js`) placed in `storage/app/modules`. Enabling it installs it; disabling it keeps its data.

```sh
php artisan perysee:modules list
php artisan perysee:modules enable annotations
php artisan perysee:modules disable annotations
php artisan perysee:make-module pdf-export --name="PDF export"
```

If a module keeps the instance from starting, `PERYSEE_MODULES=false` in `.env` starts it without modules. The guide to writing one and the catalog are in the documentation (*Modules*).

## License of the paid modules

The paid modules (for example Annotations, Forms and White label) load on an instance linked to a Perysee account whose plan includes them. Create the activation key in the account, then paste it in **Settings → License**:

```sh
php artisan perysee:license activate   # asks for the key without showing it
php artisan perysee:license status
php artisan perysee:license refresh
php artisan perysee:license deactivate
```

Plans count sites, added up across every instance of the account. Beyond the limit there are 14 days of grace, then the extra instances, the most recently linked first, go back to the free features. Collection and data never depend on it.

## Outgoing connections

The instance only contacts the outside for these three purposes, each of which can be turned off:

| Purpose | Destination | What is sent | Turn off |
| --- | --- | --- | --- |
| Update check, once a day | GitHub API (`Perysee/perysee`) | The version, in the user agent | `PERYSEE_UPDATE_CHECK=false` |
| Module catalog, once a day | `api.perysee.com` | The version, in the user agent | `PERYSEE_MODULE_CATALOG=false` |
| License, once a day and when a site is added or removed | `api.perysee.com` | The instance identifier, `APP_URL`, the version and the number of sites; never their names or their audience | Do not activate a license, or deactivate it |

## Documentation

The documentation is at [docs.perysee.com](https://docs.perysee.com): [installing on shared hosting](https://docs.perysee.com/getting-started/shared-hosting), [Lueur and consent](https://docs.perysee.com/tracking/installation), [privacy](https://docs.perysee.com/tracking/privacy). Its sources are in `perysee-web/apps/docs/` (`npm run dev:docs` from `perysee-web/`).

## License

**GNU AGPL v3.0 only**, with the Perysee module exception ([LICENSE](LICENSE), [MODULE-EXCEPTION.md](MODULE-EXCEPTION.md), [LICENSING.md](LICENSING.md)). The name and the logo are not licensed ([TRADEMARKS.md](TRADEMARKS.md)). Contributions: [CONTRIBUTING.md](CONTRIBUTING.md) and [CLA.md](CLA.md).
