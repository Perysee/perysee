# 012. Instance license and activation

Status: proposed

## Context

Paid modules need to know whether an instance is entitled to them. Perysee is AGPL-3.0-only and runs on servers its
owners control, so no check can be tamper-proof; the aim is a fair, robust check that never harms collection or data,
and that sends Perysee nothing about the sites or their visitors. The module catalog stays anonymous (tested in
`ModuleCatalogTest`), so the license must not piggyback on it.

## Decision

- **Activation by key.** The customer creates an installation in their Perysee account, which shows a one-time
  activation key (valid 7 days). An administrator pastes it in Settings › License (or runs
  `php artisan perysee:license activate`, hidden prompt). The instance sends the key, a random instance identifier
  generated once (`analytics_state.instance_id`), `APP_URL` and its version, and receives an installation token and a
  signed license. Nothing is sent to Perysee before an activation.
- **Signed license.** The API signs a JSON document with Ed25519 and sends the exact string it signed; the instance
  verifies those bytes before reading them, with the public keys of `resources/license-keys.json` (by key id, so keys
  can rotate). The license key pair is not the module signing pair. The document carries the plan, the entitlements
  granted (as named in module manifests), the instance identifier (a license for another instance is refused), and
  `validUntil` (30 days at most, never past the paid plan).
- **Storage.** One JSON value under `license` in `analytics_state`, like the mail settings (ADR 003): the token is
  encrypted with `Crypt`, the license is verified again whenever it is read, so a row edited in the database grants
  nothing. A changed `APP_KEY` loses the token; the administrator activates again.
- **Refresh and offline rule.** `perysee:license refresh --quiet-if-none` runs daily at a time drawn from the
  application key. A failed refresh keeps the last license and records why. A license counts while it is within
  `validUntil` and was confirmed by Perysee within `perysee.licensing.offline_days` (14). A 401 means the installation
  was revoked: the license is dropped at once.
- **Deactivation** tells Perysee (which frees the place in the account) and forgets the license. A license that does
  not verify at activation is deactivated at once, so the spent key does not leave an unusable installation.
- **What it controls.** `Licensing::grants($entitlement)` says whether a valid license covers an entitlement. When
  a license lapses, paid modules stop; collection and data are never touched.

## Consequences

- An instance with no license behaves exactly as before and contacts no licensing service.
- Which modules are paid is decided by the API (the plan a module requires), not by the module manifest, where every
  module declares an entitlement. The Core learns it from the signed catalog entries (next step: the plan and the
  entitlement become part of the signed catalog payload), and only then refuses to enable or load a paid module
  without the entitlement.
- An instance whose clock is far off may see a license as expired early or late; the 30-day validity bounds the error.
- PHP running on a customer-controlled server can be changed to skip the check; the license is a commercial
  agreement, not a technical lock.
