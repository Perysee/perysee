# 020. Tracking pixels in the Core, free, written like collected events

Status: proposed

## Context

The tracker measures pages that run its script. Some places cannot: an e-mail, a page opened without JavaScript, a marketplace or a forum that accepts an image and no script. The collector only takes `POST /api/collect` with an `Origin` header from the allowed domains of the site (ADR 015), which an image in an e-mail never sends. The workspace and each site had an empty "Pixels" page since 0.1.

## Decision

**In the Core, for every site, without entitlement.** A pixel belongs to a site: a name, a use (`email`, `page`, `other`), what each load records (an event with its name, or a page view of a path) and a token of 32 URL-safe characters.

**The token is public and stored as is.** It is printed in every e-mail and page that carries the pixel, like the public key of a site: hashing it would protect nothing and would hide the code after its creation. Revoking a pixel stops it; its token is never reused.

**`GET /p/{token}.gif`, outside the web group.** No session, no cookie. The answer is always the same transparent GIF of 43 bytes, never cached (`no-store`), with `Referrer-Policy: no-referrer`: an unknown or revoked token, a refusal or a failure are not told apart. The query string carries one optional value, `c` (a campaign, 64 characters among letters, digits, space, `_ . : -`); anything else is ignored.

**A load is a collected event.** One read of the pixel and its site, one insert into `events` with the same dimensions and country lookup as the collector (`Dimensions`, `Geolocation`), always without a session (`tracking_mode` pageviews) and without consent, then one counter in `pixel_daily`, in one transaction. The quota of the collector applies per pixel and address (`pixel:{id}:{hmac(ip)}`), refusals go to the same log. Do Not Track and Global Privacy Control are honoured, robots (the pattern of `Device`) are not counted.

**Consent.** A pixel cannot ask for consent: on a site that requires it, a load is refused (`consent_missing`) and the page of the site says so. *Amended in 0.24.0:* the sender can attest, on an e-mail pixel, that its recipients agreed when they subscribed (`pixels.consent_basis = recipient`, with who, when and where they agreed, also written to the access log as `pixel.consent`). The loads of that pixel are then accepted on a site that requires consent, and every load carries `consent_given`. The code to copy wraps the image in a condition of the sending tool (Brevo, Mailchimp, MailerLite) on a contact attribute `TRACKING_CONSENT`, set by a checkbox of the signup form, so that only the recipients who agreed load it. Pixels used in pages or on other platforms cannot carry an attestation: a visitor there was never asked. Measuring the opening of an e-mail needs the consent of its recipient (CNIL); the sender is responsible for it. The creation form says it for e-mail pixels, and the configuration audit counts those without an attested consent (`sites.pixel_consent`), a point of attention with the CNIL profile.

**Honest numbers.** `pixel_daily` keeps the loads per pixel, local day of the site and campaign, and how many came through a known mail image proxy (Gmail, Yahoo, by their user agent). The screens say "loads", never readers or opens: a reader who opens an e-mail twice counts twice, and Apple Mail Privacy Protection loads the images ahead without any mark. The table has no foreign key, like the other statistics: it is purged with them (`RetentionPurge` target `stats`) and leaves with the site (`SiteTables`).

**Place.** *Amended in 0.24.0:* the pixels are managed from an Email group of the site navigation, between Behavior and Live, instead of the Manage menu: the section "E-mail campaigns" (`/sites/{site}/emails`) reports the opens per campaign with the page views of the links tagged with the same `utm_campaign`, then lists the pixels; "Campaign links" builds those links, the way to measure an e-mail without a pixel. `/sites/{site}/pixels` redirects there. Readers of the reports, clients included, see the report; the pixels stay with those who see the setup.

**Rights.** Those who see the setup of a site (owner, analyst, viewer) read its pixels and copy their code; those who manage its measurement (owner, analyst) create and revoke them; clients never see them. A site has at most 50 active pixels.

## Consequences

- The events of pixels appear in the reports like any event or page view: `email_open` in Events, usable in goals.
- A pixel load has no referrer and no session: it adds page views outside sessions on a site measured in sessions.
- The read API and `ModuleReports` do not expose `pixel_daily` yet; the events themselves are already there.
- A host that caches images in front of PHP (Cloudflare, LiteSpeed) must leave `/p/` alone; the `no-store` header asks for it.
