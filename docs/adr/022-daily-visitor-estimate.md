# ADR 022 — Daily visitors without cookie

Status: accepted.

**Need.** Operators ask how many people came, not only how many pages were viewed.

**Decision.** Off by default, per site. For each pageview the collector computes HMAC-SHA256 of site, address and
browser under a random salt of the day. `visitor_seen` keeps the hash until the day is over; a new hash adds one to
`stats_visitor_daily`. The salt and the hashes of a day are destroyed once it is over everywhere by the scheduler, never
by a hit: the hourly `perysee:prune-event-values` deletes them at its first run of a UTC day, so the scheduler must
run. The salt is also kept in the application cache (not with a database cache), until the same moment; an expired
file entry is removed by `perysee:prune-cache`.

**What it does not do.** It recognises nobody from one day to the next, so a period is the sum of its days, not unique
people. Two people behind the same address with the same browser count once. It has no breakdown by page or source.

**Privacy.** The address is processed to compute the hash: this is pseudonymisation, not anonymisation, and no
exemption from consent. The same consent, excluded paths and tracker opt-outs apply as to the collection.

**Alternatives refused.** A long-lived identifier cookie (true uniques, but consent in practice); no visitor figure.
