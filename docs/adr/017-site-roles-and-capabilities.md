# 017. Site roles and capabilities

Status: proposed

## Context

`site_members.role` was an enum of two values, `owner` and `viewer`, and `WebsitePolicy` compared the role with `'owner'` in every method. An agency could not let a colleague create goals without also letting them delete the site, nor give its client an access that hides the tracking setup, the team and the tokens. Modules (annotations, alerts, scheduled reports) asked the policy for `update` to write and `view` to show their configuration pages, so the two-role model leaked into them as well.

## Decision

**Four roles.** `owner`, `analyst`, `viewer`, `client`, an enum `App\Support\SiteRole`. The column of `site_members` and of `site_invitations` becomes `string(20)` (migration `2026_12_12_100000_widen_site_roles`); values are checked by the application (`Rule::enum`). Existing rows keep their value.

**One table.** `SiteRole` holds the only table of what each role may do. Each capability is an ability of `WebsitePolicy` with the same name; no code compares a role with a literal.

| Capability | owner | analyst | viewer | client |
| --- | --- | --- | --- | --- |
| `view`: statistics, exports, goals and funnels as reports, annotations on charts | yes | yes | yes | yes |
| `seeSetup`: snippet and its check, team, continuity log, configuration pages of modules | yes | yes | yes | no |
| `manageMeasurement`: goals, funnels, annotations, scheduled reports, alerts | yes | yes | no | no |
| `share`: public share links | yes | yes | no | no |
| `update`: settings of the site and of its tracking | yes | no | no | no |
| `delete`, `manageMembers`, `manageApiTokens` | yes | no | no | no |

Owners and viewers keep exactly the rights they had. An instance administrator has no implicit right on a site: only the role there counts, so an administrator invited as a client of a site reads its statistics like any client. The instance pages stay governed by `is_admin`.

**Ranks.** owner > analyst > viewer > client. Accepting an invitation only raises a role, never lowers it. The last-owner rule of `SiteTeam` is unchanged.

**Interface.** `Ui::render` sends `can` (every capability for the site on screen) with the page, and the links of `siteLinks` a person may not follow are null. The previous `canUpdate`, `canShare` and `canManageApiTokens` stay as aliases. Without `seeSetup` the `continuity` prop is empty: the comparisons still withhold a percentage across a break, but the history of the settings is not shown.

**Module API.** `ModuleApi::SITE_ROLES_SINCE = '0.16.0'`. A module writes with `manageMeasurement` and shows its configuration pages with `seeSetup`; on an older Core it can fall back to `update` and `view`, which meant the same thing with two roles.

**A matrix test.** `SiteRoleMatrixTest` requests every Core route that names a site, for every role and for a stranger, and expects a 403 exactly where the role lacks the capability the route is classified with. A route that names a site and is not classified fails the test.

## Consequences

- The MariaDB `ALTER` rebuilds both tables; they hold one row per member or invitation and stay small. Rolling back refuses while an analyst or client row exists, since MariaDB would turn it into an empty string.
- Custom roles are out of scope: the table is code.
- Clients get a lighter interface on top of these rules (the portal, same release); the rules alone already refuse every setup page to a client, through the interface or by address.
