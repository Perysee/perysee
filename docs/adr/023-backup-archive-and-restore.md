# 023. Backup archive and restore

Status: proposed

## Context

An update saved a dump, the environment file and the private files, but nothing restored them: an operator replayed the dump by hand, which left the tables of newer migrations behind, and moving an instance to another server meant knowing that encrypted values (two-factor secrets, SMTP password, license token) and keyed hashes depend on `APP_KEY`. A Docker upgrade ran the migrations with no backup at all.

## Decision

- **One versioned archive.** `perysee:backup` writes a ZIP: `manifest.json` (format, Core version, schema migrations, database driver and dump method, SHA-256 and permissions of every file), the database dump (`mariadb-dump` or PHP, module tables included), `application-key`, `env`, `files/private/` (without `updates/`) and `files/modules/`.
- **As sensitive as the instance.** Mode 0600, default folder `storage/app/private/updates/archives/`, refused under `public/` or `storage/app/public`, no secret printed or logged. The archive is not encrypted: protecting the copy taken off the server is the operator's job.
- **Verify, then ask, then change.** `perysee:restore` first checks the manifest, the paths, every checksum, that the version and the migrations are known, the MariaDB series and the application key. A newer archive is refused. It then needs a confirmation (`--yes` without a terminal).
- **Replace, not merge.** In maintenance mode: every table and view is dropped, the dump imported, the private files and modules replaced, the migrations run and the caches rebuilt. A failure leaves the instance in maintenance mode.
- **The key follows the data.** When the key differs, `APP_KEY` alone is written to `.env`: the database credentials of the destination stay. A key set by the real environment (Docker) cannot be changed from inside, so the restore stops before anything and says to set it.
- **Import in PHP.** The dump is split into statements and sent through the application's connection, so both dump methods restore on a server with no client tool, as in the Docker image. Error messages give the statement number and code, never the statement.
- **Checksums are not a signature.** They detect damage. An archive brings module code: restore your own only.
- **Docker upgrade.** `install.sh --upgrade` dumps the database from its container into `<target>/backups/` before replacing anything, and stops if the dump fails or is cut short.

## Consequences

- A backup is not taken in maintenance mode: the database is read in one transaction, the files as they are at that moment.
- The archive needs free disk space for a copy of the data, and a restore for another one.
- `SESSION_DRIVER`, mail and other settings of the source `.env` are not applied: `env` is in the archive to compare by hand.
