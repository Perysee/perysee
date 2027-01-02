# Architecture decision records

Decisions that shape the code and that a contributor would otherwise have to rediscover. Each record is numbered, written in English and states its status: `proposed` until the code is merged into `develop`, then `accepted`; a later record can supersede it.

| No. | Decision | Status |
| --- | --- | --- |
| [001](001-public-share-links-separate-shell.md) | Public share links use a separate, minimal read-only shell | proposed |
| [002](002-invitation-tokens-and-the-no-mail-path.md) | Invitation tokens and the no-mail path | proposed |
| [003](003-instance-smtp-settings.md) | Instance-level SMTP settings and a single mail entry point | proposed |
| [004](004-tracker-installation-check.md) | Tracker installation check: typed collector refusals and a signed test | proposed |
| [005](005-module-events-and-extension-registries.md) | Module events and extension registries (notification channels, report sources) | proposed |
| [006](006-read-only-api-tokens.md) | Read-only API tokens, in-house, one token per site | proposed |
| [007](007-two-factor-authentication-open-sessions-and-the-access-log.md) | Two-factor authentication, open sessions and the access log | proposed |
| [008](008-event-values-and-bounded-properties.md) | Event values, bounded properties and order de-duplication | proposed |
| [009](009-continuity-log-and-configuration-audit.md) | Continuity log and configuration audit | proposed |
| [010](010-session-purge-beyond-statistics-retention.md) | Session purge beyond the statistics retention | proposed |
| [011](011-storage-budget-and-adaptive-retention.md) | Storage budget and adaptive retention | proposed |
| [012](012-instance-license-and-activation.md) | Instance license and activation | accepted |
| [013](013-single-process-scheduler.md) | Single-process scheduler: one Core tick, catch-up of due tasks, update in its own process | proposed |
| [014](014-framework-caches.md) | Framework caches after installation, update and rollback | proposed |
| [015](015-tracker-delivery-batching-and-backoff.md) | Tracker delivery: static script, batched sends and back-off | proposed |
| [016](016-outgoing-mail-queue.md) | Outgoing e-mail queue with an hourly cap | proposed |
| [017](017-site-roles-and-capabilities.md) | Site roles and capabilities: owner, analyst, viewer, client | proposed |
| [018](018-assistant-module-api.md) | What the Core gives an assistant module, the integration endpoint and the local network rule | proposed |
| [019](019-pdf-documents-without-a-library.md) | PDF documents drawn by the Core, without a library, and attached when an e-mail leaves | proposed |
| [020](020-tracking-pixels.md) | Tracking pixels in the Core, free, written like collected events | proposed |
| [021](021-forms-and-internal-search.md) | Following forms and the internal search in the tracker, without reading what is typed | proposed |
| [023](023-backup-archive-and-restore.md) | One backup archive, verified before a restore replaces the instance; a dump before a Docker upgrade | proposed |

To add one, copy the structure of an existing record (Context, Decision, Consequences), take the next number and update this table.
