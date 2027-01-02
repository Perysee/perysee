# Changelog

All notable changes to Perysee Core, written for the people who run it. Each release lists what changed for an instance; the newest comes first.

## [Unreleased]

## [0.35.4] - 2027-01-02

> Full backup and restore, more reliable collection and reports.

### Added

- The number of events one address may send per site can be set with `PERYSEE_COLLECT_RATE_LIMIT` (120 by default) and `PERYSEE_COLLECT_RATE_SECONDS` (60 by default).
- The installation check says when requests are left out because they come from a robot.
- `php artisan perysee:backup` writes one archive with the database, the module tables, the private files, the modules, the environment file and the application key, readable by its owner only. Tables of another application sharing the database are neither saved nor touched.
- `php artisan perysee:restore <archive>` puts such an archive back, on the same server or another one: checksums, version, MariaDB series and application key are verified first, an archive of a newer Perysee is refused, and a confirmation is required.

### Changed

- Robots, headless browsers and requests without a browser name are no longer counted by the collector and the Web Vitals, as pixels and daily visitors already did. Page view figures can go down. Cubot phones are counted. AI crawler counts are unchanged.
- Tracker 1.7.0: automated browsers send nothing, and events are sent again after a 500, 502 or 504 answer.
- A hit no longer reads the site or the day's visitor salt from the database when the cache is a file, Redis or Memcached cache. A change made directly in the database is seen within five minutes.
- The salts and fingerprints of past days are now destroyed by the scheduler only: keep the cron running.
- `install.sh --mode docker --upgrade` saves the database to `<folder>/backups/` before it rebuilds, and stops if that fails.
- An update is refused before anything changes when the new release does not support the MariaDB version of the server.
- Perysee is tested on every pair of PHP 8.3 and 8.4 with MariaDB 10.11, 11.4 and 11.8, and still on PHP 8.5.
- The update adds database indexes. On a large installation it takes longer than usual.

### Fixed

- A site invitation is now accepted only while the person who sent it may still manage the members of the site. Removing or demoting a member, or their leaving, revokes the invitations they sent; sending one again makes it the sender's.
- The same send arriving twice at the same moment is stored once.
- An event sent late counts its visitor on the day it happened.
- The PHP database dump now reads all tables as they were at the same instant, and no longer rounds decimal numbers to 14 digits.
- Unusually long campaign parameters can no longer stop the statistics from being consolidated. An event the database refuses is set aside, and the others are counted.
- Expired raw events are deleted as fast as they expire: a busy site is no longer limited to 1,000 events every five minutes.
- Deleting a large site no longer pauses the other data retention while it is in progress, and can no longer leave some of the deleted site's events behind.
- Web vitals, reading, AI crawler and daily visitor figures now expire with the statistics retention even for a site that receives nothing any more, and `perysee:purge stats` includes them.
- Consolidation, purges, filtered reports, funnel calculations and the reconstruction of cross-filter statistics read much less of the database, which matters as history grows.

## [0.35.3] - 2027-01-02

> The screens match the design again, and the campaigns table fits a phone.

### Fixed

- On a phone, the campaigns table fits the screen again: the goal and change columns were cut off.
- Report tables, the modules heading, the installation steps and the width of the page match the design again.

## [0.35.2] - 2027-01-01

> Card titles in the settings match the other titles.

### Fixed

- Card titles in the settings use the same weight as other titles.

## [0.35.1] - 2027-01-01

> Titles in Manrope on every screen.

### Fixed

- Titles are now set in Manrope on every screen.

### Changed

- The Perysee name beside the logo is set in Manrope.

## [0.35.0] - 2027-01-01

> New typefaces, and Péry in the tab icon.

### Changed

- New typefaces: Manrope for titles, Rethink Sans for text.
- The setup steps of a new site are three labelled bars again, as designed.
- The tab icon is Péry. A white label instance keeps its own icon.

## [0.34.1] - 2027-01-01

> Péry shows that an answer is arriving.

### Added

- Péry has a drawing for an answer that is arriving, used by the assistant module.

## [0.34.0] - 2027-01-01

> A new design, and Péry, the cat of Perysee.

### Added

- Péry, the cat of Perysee, on the setup page, the not found page and an empty home. A white label instance never shows him.

### Changed

- Buttons, menus and tabs share the same rounder shapes, and panels sit on a neutral grey.
- The menu, the page headers, the report tables, the settings and the installation steps have been redrawn with the same components as the rest of the interface; figures, charts and addresses do not change. On a phone the menu opens in a panel that closes with Escape.

### Security

- Updated PHP libraries with published security advisories, including an SMTP command injection in e-mail address checking.

## [0.33.0] - 2026-12-25

> Bounce rate and daily visitors, without cookie.

### Added

- Daily visitors, off by default per site: counted without cookie with a salt destroyed every day; a period is the sum of its days.
- The bounce rate of a site that measures sessions: on the home and the traffic report, per entry page and per source, and in the API.

## [0.32.0] - 2026-12-25

> Reading, AI crawlers, monthly goal targets and a filter for unwanted traffic.


### Added

- An AI crawlers report: which robots of AI services read your pages, counted by the WordPress plugin on the server.
- Unwanted traffic: open your site with ?perysee=ignore to stop counting your browser, and list referrers to refuse in the site settings.
- A monthly target on a goal: what is done, the gap with an even pace and where the month is heading.
- Broken links, Errors and Performance now use the same frame as the other reports: period buttons, figures strip, curve and side column.
- A Reading report: the time each page stays on screen and how far down it is read. Off by default, per site.

### Changed

- Badges are soft pills everywhere: a tint and a dot for the state, no border.
- Broken links, Errors and Performance open on a total, its change on the period before and a curve per day. A click on a line opens its detail.
- Errors: new ones are flagged, first seen is shown, and an error can be marked as resolved; it comes back if it happens again.
- Performance: the worst pages come first, each measure shows its change and a hint, and the report exports to CSV.
- The home of a site lists new errors, new broken links and slower pages of the last seven days.

## [0.31.0] - 2026-12-24

> Broken links, JavaScript errors and Web Vitals.

### Added

- A “Performance” page: Web Vitals (loading, reaction, stability) of each page on the devices of visitors, rated good, to improve or poor. Off by default, turned on in the site settings; nothing is stored as an event (also `GET /api/v1/performance`).
- An “Errors” page: the JavaScript errors visitors meet, with their place in the code, pages and browsers. Off by default, turned on in the site settings (also `GET /api/v1/errors`).
- A “Broken links” page: the addresses that are not found, and where their links are (tracker 1.5.0, with “Pages not found” turned on; also `GET /api/v1/broken-links`).
- A “WordPress” preset when creating an API token ticks what the plugin reads; the one-click connection now gives exactly that.

## [0.30.0] - 2026-12-24

> Smooth curves, a living map and tidier e-mail screens.

### Added

- The world map is alive: traces fly from the countries that visit the most to your site, the busier the country the more often. It replays the visits of the period shown, and stays still for people who ask their system for less motion.

### Changed

- Charts draw smooth curves instead of steps, without ever going below zero or inventing a peak.
- The e-mail screens are tidier: a new pixel is created in a side panel, each pixel is a line that unfolds to its code, and the link builder shows the link beside the form.

### Fixed

- With the Perysee colours, the area under a chart is a light tint again instead of a solid block.

## [0.29.0] - 2026-12-24

> WordPress in one click, and a sidebar in two columns.

### Added

- The WordPress plugin connects in one click: you sign in, pick the site and agree, and it receives a read-only token (plugin 0.3.0).
- The API gives the count, amounts and properties of one event, for sales by product or missing pages by address.

### Changed

- The sidebar has two columns: a rail of sections with search, theme and account, and beside it the pages of the section open. The logo of the instance sits above both, the switcher shows the site's icon and the current page is marked without a shadow.
- On a large screen, the assistant's “Ask” button joins the rail instead of floating over the page.
- The list of sites is one sheet with hairlines between the sites, and its summary line reads as a sentence.
- All sites: the search sits in the header, the rows have the same height and a silent site has its own column.

## [0.28.1] - 2026-12-24

> Safer sign-in, sturdier consolidation and a lighter first load.

### Security

- Third-party libraries are updated to versions without known security flaws.
- Sign-in attempts are now also limited per address and per account, without locking you out of an address you already use.
- The Health page warns when a reverse proxy is not declared and all visitors count as one.

### Fixed

- A page whose files the host refused waits a few seconds before reloading, instead of failing again at once.
- A white-label name stays on one line on the sign-in screens, and the two-factor button stays level when a code is refused.
- An event set aside no longer holds back session closing, purges, alerts or filtered reports.
- The first page loads with half the JavaScript on an instance without modules.
- Form errors are shown in red, an old invitation link explains itself, and the shared view keeps the site name on one line.
- An event that cannot be consolidated no longer stops the reports of every site: it is set aside and shown on the Health page.
- A scheduled task killed by the host no longer keeps the following ones from running.

### Changed

- Filtered reports answer much faster on a busy site (MariaDB).
- Filtered reports load with fewer database queries.

## [0.28.0] - 2026-12-23

> A calmer interface: one hairline, a quieter sidebar, pages that fit on a phone.

### Changed

- The assistant (1.5.1) has a new chat: one flat sheet like the rest of Perysee, each question as a title, stepped curves, compared figures side by side with their change in percent, one field to write in and readable dates.
- The assistant’s “Ask” button leaves the sidebar and floats in the bottom right corner of the page.
- The sidebar no longer shows a scroll bar or a line above its foot. The theme switch sits beside the search, and Settings is reached from the account menu.
- Separators, cards, buttons and badges share one hairline colour; only fields, checkboxes and switches keep a stronger edge.
- On phones, settings and health pages no longer stretch the screen, sources, campaigns and goals fit, and the session flow scrolls sideways instead of overlapping.
- The shared public view uses the new interface: one sheet with the site, the period and the light or dark switch, the figures, the stepped chart and the reports in tabs, the first of them open from the start.

### Fixed

- Module pages are laid out properly: the Annotations title, the setup buttons and, on phones, the period buttons. The theme switch moves beside the search, so a wide logo keeps its place.

## [0.27.0] - 2026-12-22

> A new interface: a sidebar, one sheet, and charts that climb by steps.

### Changed

- Goals, funnels and journeys open on the last 30 days like the other reports; the search box of the palette, the team avatars, the session flow labels and the event properties and installation check pages are tidied to match the new interface.
- The top bar gives way to a sidebar with the reports of a site, the site switcher, the search and the account, and the pages open in one sheet. The light and dark themes share the colours of the website. The theme switch sits next to the settings icon at the bottom of the sidebar.
- The funnel shows its steps as a staircase with the sessions lost at each step hatched, its conversion rate day by day, and how it does by source and by device. A journey draws its flow as proportional ribbons and lists the most common paths; both come with a "Worth knowing" card.
- The charts, the map, the bars and the “Worth knowing” card follow the accent of a white-labelled instance instead of staying blue.
- Pages, devices, sessions and recent activity use the same report frame, tabs and rankings as the other reports.
- The settings read as titled groups with their fields beside them, the account page and the installation guide follow, and the guide opens on its own, without the sidebar.
- A site without a first view shows how to install the script and what remains to do; a filtered home shows its share of all views, the pages they read and where they are. A report that takes time to load shows a grey skeleton, and the filters sit in a tinted band with a "Clear all" link. Hovering a page of the home offers to filter on it.

### Added

- Reports show the change against the previous period on each row of pages, sources, countries, campaigns and events, with a small curve per day where the screen has room for one. A new 12-month period reads 365 days, one step per day.
- Sources are grouped into channels (search, AI assistants, direct, social, referral, email), with a share, a change and a curve each, and a ranking of the sources that gained the most views.
- Traffic shows pages per session, the gap with the same day before, the views by weekday and by hour of the day (when the hourly history covers the period).
- Countries are grouped by continent, with the pages read and the sources of a country. Campaigns show their sources, medium, sessions and conversions of the first goal, and goals show their change and their rate. Each screen can carry one short sentence worth knowing, drawn from your own figures by fixed rules.

## [0.26.0] - 2026-12-17

> Modules can join the report menus of a site instead of adding tabs to the top bar.

### Added

- A module can place its page inside the Traffic, Audience or Behavior menu of a site, as it can already in Email, instead of adding a tab of its own to the top bar.

## [0.25.0] - 2026-12-17

> The tracker follows forms and internal search, and modules can answer on a short address `/l/<code>`.

### Added

- The tracker can follow the forms of a site (started, sent, refused fields, abandoned) and its internal search (the term, lowered and cut, and whether nothing was found), each turned on in the settings of the site. It never reads what is typed in a field, and a term can hold personal data: leave the search off if your visitors write their situation in it.
- A module can place its page in the Email menu of a site, and draw a QR code on the instance, without sending anything to a third party.
- A module can answer on a short address, `/l/<code>`, without a session or a cookie, for the links it keeps. Only one module holds it at a time.

## [0.24.0] - 2026-12-16

> E-mails get their own section, and a pixel can carry the consent its recipients gave when they subscribed.

### Added

- An Email group in the navigation of a site, between Behavior and Live. "E-mail campaigns" shows the opens of your e-mails per campaign, the part through a mail proxy, and the page views brought by the links tagged with the same campaign, then the pixels of the site. "Campaign links" builds the links of an e-mail with their UTM tags, to measure it without a pixel.
- An e-mail pixel can carry the consent of its recipients: the sender attests that they agreed when they subscribed, and where. Its loads are then recorded with that consent, also on a site that requires consent, and the attestation is kept in the access log. It can be withdrawn at any time.
- When creating an e-mail pixel, a ready sentence for the checkbox of a signup form, in English and in French, asks subscribers for their consent.
- The code of an e-mail pixel can be copied for Brevo, Mailchimp or MailerLite, wrapped in a condition so that only the contacts who agreed load it, with the campaign of the e-mail already in its address.

### Changed

- The pixels of a site moved from the Manage menu to the Email section; their former address leads there. In the workspace, an Email link opens the list of every pixel.
- The configuration audit no longer counts the e-mail pixels whose consent is attested.

## [0.23.0] - 2026-12-16

> Reports become PDF files in the brand of each client, and tracking pixels measure where no script runs.

### Added

- Printable reports of modules (client reports, compliance attestations, scheduled reports) can be downloaded as a PDF file, drawn by Perysee itself on any host, with the logo, colour and name of the brand.
- Report e-mails of modules can carry their PDF as an attachment; when it cannot be drawn, the e-mail leaves with its link only.
- From the home page or the settings, the command palette (Ctrl+K) finds the reports of every site, those of modules included, once you type.
- Modules can give their menu entries keywords, so the command palette also finds them in other words (for example "ventes" for Sales).
- Tracking pixels, free for every site: an image to put in an e-mail, in a page for visitors without JavaScript or on another platform, that records an event or a page view at each load. Each pixel shows its loads per day, the part that came through a mail image proxy and its campaigns (`?c=`).
- The configuration audit counts the pixels placed in e-mails, a point of attention with the CNIL profile, since measuring the opening of an e-mail needs the consent of its recipient.
- The read API gives the tracking pixels of a site and the loads of each one per day and per campaign, with the part through a mail image proxy (`GET /api/v1/pixels`, a token with the new "Tracking pixels" scope).

## [0.22.2] - 2026-12-15

> The cPanel installer schedules its own cron, and introduces itself.

### Changed

- The installer opens with the Perysee logo and the addresses of the documentation, the support and the source code.

### Fixed

- On cPanel hosts without the Cron module (CloudLinux, such as o2switch), the installer adds the scheduler cron through crontab, and checks that it is there.
- When the host chooses the PHP version itself (CloudLinux PHP Selector), the installer reads it and says which version to pick when it is older than 8.3.

## [0.22.1] - 2026-12-14

> Site cards keep their state readable.

### Fixed

- A site card grows when its state runs onto two lines, instead of cutting it.

## [0.22.0] - 2026-12-13

> Updates that install themselves at night, and tell you.

- Settings › Updates can install new versions alone, in a two-hour night window: fixes only by default, or fixes and new features. Never a new major version.
- Modules installed from the catalog follow the same setting: each is disabled, updated and enabled again, and stays disabled if the new version cannot start.
- Administrators are told by e-mail, and on the channels they choose, when a new version is out and how an update went.
- An "Update available" badge appears in the bar, and the Update button of the Modules page no longer asks to disable the module first.

## [0.21.0] - 2026-12-13

> Ask the assistant from the reports.

- The tiles of the site home carry an Ask button that opens the assistant on the question of the tile and the period on screen.
- Modules can read funnels, the visits of the last minutes and breakdowns filtered on a source, a page, a country or a device.
- A screen that fails to load is tried again before an error shows, and the reason is written to the log of the instance.
- The Modules page and the installer ask the catalog again, so a version published since shows and installs.

### Modules

- Assistant 1.5
- Annotations 1.5

## [0.20.0] - 2026-12-13

> One name for each screen, and one way to confirm.

- Each screen keeps one name in the menu, its title and the command palette: Sites, Installation check, Health, General.
- Goal and funnel reports lead back to their list, and the setup guide offers one way to skip a step.
- Removing, revoking or signing out asks in one dialog that names the action and what it changes, also for modules.
- Modules place their pages where they belong: Sales with the reports, alerts and reports under Manage.

### Modules

- Alerts 1.2
- Scheduled reports 1.2
- Client reports 1.1
- Compliance report 1.1
- Agency overview 1.1
- E-commerce 1.1
- Annotations 1.4

## [0.19.0] - 2026-12-12

> A first site in three steps, and lighter on shared hosting.

- Adding a site opens a guide: the snippet or the plugin settings for HTML, WordPress, WooCommerce and PrestaShop, then a live check that waits for the first visit.
- Health gets a "Your hosting" card: PHP, memory, scheduler interval, disk and e-mail queue, each with what to change in cPanel.
- The costly reports are kept a few minutes and renewed by every aggregation of the site, so pages open faster on a shared host.
- With APCu shared by PHP, collecting an event no longer writes to the disk.

### Modules

- Assistant 1.1

## [0.18.0] - 2026-12-11

> One place for settings, and a calmer command palette.

- Settings open from the avatar menu, with a side menu for your account, the instance and its monitoring.
- Retention, storage quota, storage budget and the country database move to Data & storage; software updates to their own page.
- Health only watches now: each warning links to the page that fixes it.
- The command palette (Ctrl+K) stays in place while you type and describes every setting it finds.

## [0.17.0] - 2026-12-11

> The assistant, sales, and a brand that holds in dark mode.

- A white-label brand keeps its colour in dark mode, from the first paint, with its dark logo.
- Modules can read sales and statistics through the Core, and reach a model on the local network of a VPS.
- An integration endpoint tells the WordPress plugin and the PrestaShop module the settings of the site.

### Modules

- Assistant 1.0 (beta)
- E-commerce 1.0 (beta)

## [0.16.0] - 2026-12-11

> Roles for agencies, and a portal for their clients.

- Two new site roles: analyst, who runs the measurement without being able to break the site, and client, who only reads.
- Clients get a lighter interface, the portal, decided again on every page from their roles.
- Modules can audit a site and produce printable documents.

### Modules

- Agency overview
- Client reports
- Compliance report

## [0.15.0] - 2026-12-10

> E-mail that keeps to the limits of your host.

- Outgoing e-mail goes through a queue with an hourly cap, so a shared host never blocks the account.
- Modules send their outgoing requests through one checked client, which refuses private addresses.
- Team changes check the right of the person again, under a lock.

### Modules

- Alerts
- Scheduled reports
- Notification channels

## [0.14.0] - 2026-12-10

> Funnel steps by pattern, and an API for modules.

- A funnel step can match a page by prefix or by pattern, not only by exact path.
- Modules can publish read-only API routes behind a site token.

## [0.13.0] - 2026-12-10

> Automatic tracking and goals by pattern.

- Per site, off by default: outbound links, file downloads and 404 pages are counted as events.
- A goal can match pages by prefix or with a wildcard, with a preview of the pages it would count.
- Modules can create goals and funnels, and read consolidated statistics.

## [0.12.0] - 2026-12-10

> Lighter on shared hosting.

- A static tracker file, events sent in batches and every scheduled task in one process.
- Framework caches built at install and update time.

## [0.11.0] - 2026-12-09

> Notes on the charts and a brand per site.

- Modules can draw notes on the charts and give a site its own brand.
- Soft corners across the interface, one empty state and one spacing rhythm.
- A readable conversion tile on funnels.

## [0.10.0] - 2026-12-08

> Licenses and paid modules.

- An instance can be linked to a Pro or Agency license, which installs its modules.
- The license page shows the plan, the modules it includes and the number of sites.
