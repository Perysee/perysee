# ADR 022 — Daily visitors without cookie

Status: accepted.

**Need.** Operators ask how many people came, not only how many pages were viewed.

**Decision.** Off by default, per site. For each pageview the collector computes HMAC-SHA256 of site, address and
browser under a random salt of the day. `visitor_seen` keeps the hash until the day is over; a new hash adds one to
`stats_visitor_daily`. The salt and the hashes of a day are destroyed once it is over everywhere (at the first visitor
of a new day; without one, by the hourly `perysee:prune-event-values`, which knows from the cache that a salt is
out of date, so an idle run costs no query).

**What it does not do.** It recognises nobody from one day to the next, so a period is the sum of its days, not unique
people. Two people behind the same address with the same browser count once. It has no breakdown by page or source.

**Privacy.** The address is processed to compute the hash: this is pseudonymisation, not anonymisation, and no
exemption from consent. The same consent, excluded paths and tracker opt-outs apply as to the collection.

**Alternatives refused.** A long-lived identifier cookie (true uniques, but consent in practice); no visitor figure.
