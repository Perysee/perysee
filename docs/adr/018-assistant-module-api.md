# 018. What the Core gives an assistant module, the integration endpoint and the local network rule

Status: proposed

## Context

An assistant module answers questions about a site with a language model, prepares measurement plans and proposes goals and funnels. It runs on shared hosting as well as on a VPS: no long-lived process, no streaming, one call to the provider per HTTP request (the loop is driven by the browser). It needs to read more than the read facade gave (event names, paths, the value of sales, the tracking setup), to turn the automatic tracking on for a site, to call a provider with a longer timeout, and, on a VPS only, a model served on the machine itself. The WordPress and PrestaShop plugins need the tracker attributes of a site and should say which platform they run on. The collection path stays two queries (ADR 004, 008).

## Decision

**Reads (ModuleReports, `ModuleApi::ASSISTANT_API_SINCE = '0.17.0'`).** Read-only, consolidated statistics only, at most 50 rows (`ASSISTANT_ROWS`) and 90 days (`RECENT_DAYS`); the same scope rules as the other reads (module enabled and active for the site, site not being deleted).
- `eventNames()`: the `event` rows of `stats_dimension_daily`, largest first.
- `searchPaths($text)`: the `path` rows of the last 30 days (`SEARCH_DAYS`) containing a text, `%` and `_` taken literally (`LIKE … ESCAPE '!'`).
- `eventCounts($names)`: at most 10 names, counted in `stats_dimension_daily`, plus `pending` (events not consolidated yet), so an assistant can say "received 3 times since yesterday" and "some are still being processed".
- `eventProperty($event, $key)`: count and amount per value from `stats_event_property_daily` (best products of a shop).
- `goalReport($goalId)`: the goal page's report (amounts, series, breakdowns cut to 20 rows), for the sales of a shop by source.
- `trackingSetup()`: mode, consent, automatic options, domains, currency, time zone, snippet, and the reported platform.

**Measured cost** (MariaDB 11.4, one site with 3,000 distinct paths a day over 90 days among 515,700 rows): the primary key starts with (site, day, type), so a read of one type still walks every row of the site for the period. Searching 90 days took 662 ms, as much as the Pages report of the interface over the same 90 days (714 ms); 30 days took 172 ms, which is why the search covers 30 days. Counting two event names over 7 days is a range on the primary key: 13 ms (185 ms over 90 days). No index is added; an index (website_id, dimension_type, stat_date) would make the event reads cheap but needs a migration and is left for later.

**Platform report.** `GET /api/sites/{public_id}/integration` returns the script address, the data attributes of the snippet (`Ui::snippetAttributes`), the currency and the mode, which are all public in the pages of the site. With `platform` (wordpress or prestashop), `version` and the flags `woocommerce`, `sales`, it records them in `analytics_state` (`platform:{id}`, one row, no migration), at most 10 times an hour per site; reads are limited to 30 a minute per address. The plugins call it when they check the connection and once a day. A site deletion removes the row. What a plugin reports is not proof (anyone with the public key can report a platform): it only shapes advice, never a permission.

**Automatic tracking options.** `App\Analytics\Tracking\UpdateTrackingOptions` writes `track_outbound`, `track_downloads`, `track_404` like the settings page: under the site row lock, with the continuity log, domain events after the commit. The caller authorises with `update`.

**Outbound calls.** `OutboundHttp::withTimeout($s)` (at most 30 s, the connection still gives up after 5 s) and `getJson()`; existing signatures are unchanged. `OutboundFailed::$hint` is a short, lower-case excerpt of the provider's error with every run of 20 or more letters, digits, `-` or `_` masked, kept out of the message so no log holds it.

**Local network, VPS only.** `LocalNetwork::allowed()` is true when `perysee.install_mode` is `docker`, or when `PERYSEE_LOCAL_AI=true` states a VPS installed without Docker. `OutboundUrl::checkLocalService()` (and `OutboundHttp::toLocalService()`) accept http and private or loopback addresses only then; on a standard installation (cPanel, shared hosting) they refuse with `local_disabled`, whatever the address. The existing `allowPrivate` of `OutboundUrl::check()`, used by notify-channels for webhooks, is unchanged. A provider compatible with the OpenAI API at a public https address stays available everywhere.

**Interface.** The top bar renders the slot `app.topbar.actions` with the site on screen (or null), the modules, the capabilities and the user. `UChatMessages`, `UChatMessage`, `UChatPrompt`, `UChatPromptSubmit` and `USlideover` join the components modules may use. The client portal still loads no module script.

## Consequences

- A module asking for more than 90 days, 30 days of path search or 50 rows gets less, silently; the documentation says so.
- The search walks the site's rows for 30 days: on a very large site it costs a fraction of a second, like opening a report.
- The platform shown to the assistant can be stale (a plugin removed) or spoofed; the assistant presents it as "reported by the plugin".
- A VPS without Docker that does not set `PERYSEE_LOCAL_AI` cannot use a local model; the option tells how to enable it.
