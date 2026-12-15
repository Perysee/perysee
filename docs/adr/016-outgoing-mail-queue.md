# 016. Outgoing e-mail queue with an hourly cap

Status: proposed

## Context

`InstanceMailer::send()` delivers at once, inside the request or the task that asks (ADR 003): shared hosting has no queue worker. That suits an invitation or a test message, sent because someone is waiting for it. It does not suit alerts and periodic reports, which can leave by dozens at the same moment. Hosting plans cap outgoing mail per hour (o2switch: 30 a minute, 1 800 an hour), and a refused message was simply lost: `NotificationChannels::send()` returned false.

The idle pass of the scheduler has no query to spare (`IdleSchedulerCostTest`: 31 on SQLite, 41 on MariaDB since 0.13.0), so a queue read every minute is not affordable when nothing waits.

## Decision

- **Table `outgoing_mail`.** One row per message: recipient, type, JSON payload, module of origin, status (`pending`, `sent`, `failed`), attempts, next attempt, last error (a `MailNotSent` category only, never a server answer), optional idempotency key (unique) and sending time. A row never holds a serialized PHP object: unserializing database content opens object injection. It holds a **type**, declared by the Core (`core.notification`) or by a module (`ModuleProvider::mailType()`, key `<module>.<name>`), whose class implements `QueuedMail::fromPayload(array): Mailable`. A type whose module is disabled cannot be queued and its waiting messages fail as `unavailable`.
- **What is queued.** `Outbox::queue()` and `Outbox::queueNotification()` (module API 1, `ModuleApi::MAIL_QUEUE_SINCE` = 0.15.0). The `core.mail` notification channel now queues: `true` means "queued". Invitations and the test message stay immediate.
- **Sending.** `perysee:mail-queue --limit=20`, every minute from the tick, under a cache lock. A cache marker, set when a message is queued and cleared by the pass that empties the queue, means that something waits: without it the pass stops before any query. The hourly `perysee:prune-outbox` sets the marker again when a message waits without it (a cleared cache).
- **Cap.** At most `mail_hourly_cap` messages (100 by default, 1 to 10 000, on the Mail settings screen) in any sixty minutes, counted from `sent_at`. Reaching it is shown on the health page for an hour.
- **Retries.** `connection` and `other` are tried again after 5 minutes, 30 minutes and 2 hours, then the message fails. `authentication` and `sender_rejected` mean the settings are wrong, not the message: it stays pending without counting an attempt and the whole queue stops (`mail_queue_suspended` in `analytics_state`), with an alert on the home page and the health page, until an administrator saves the mail settings or sends a test message that leaves with the saved server.
- **Retention.** Sent messages are deleted after 7 days, failed ones after 30.
- **Delivery is at least once.** A process killed between the hand-over to the server and the update of the row sends the message again on the next pass. The idempotency key only protects against queuing twice.

## Consequences

- A notification by e-mail leaves within a minute instead of at once, and a burst is spread over the hours that follow instead of being refused.
- The idle tick costs a cache read more and no query; with a database cache store, one query.
- The home page reads the suspension flag with the heartbeat, in the same query.
- Attachments are out of scope: a report links to a short-lived download instead. Amended by ADR 019 (0.23.0): a Mailable may attach a PDF drawn when the e-mail leaves, from a reference in its payload, never stored in the queue.
