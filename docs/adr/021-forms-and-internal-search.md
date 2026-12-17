# 021. Following forms and the internal search in the tracker, without reading what is typed

Status: proposed

## Context

Two questions of a site owner stay without an answer in a measurement without cookies: where visitors give up in a form, and what they look for in the search of the site. Both can be answered from the page, but a form and a search box are where people type: a name, an address, a health problem. The collector already refuses obvious identifiers in the properties of an event (ADR 008), and says plainly that it is a safety net, not a guarantee. A module cannot ship code to the tracker, so the part that runs in the page belongs to the Core, the reports to modules.

## Decision

**Two options of a site, both off by default, written like the other automatic events** (outbound links, downloads, pages not found): `track_forms` (a switch) and `search_params` (the address parameters that carry the term, at most 8 names of letters, digits, `-` and `_`), with `search_empty`, the selector of an element the search page shows only when nothing was found. They become the attributes `data-forms`, `data-search` and `data-search-empty` of the snippet (`Ui::snippetAttributes`, so the WordPress and PrestaShop plugins get them from the integration endpoint). Turning one on or off is an entry of the continuity log (`auto_forms`, `auto_search`), since the events add to the figures from that day.

**Everything goes through `track()`.** Consent, Do Not Track, Global Privacy Control, excluded paths, the batching and the limits of ADR 015 and ADR 008 apply with no second path. Five event names are added to the 100 a site may keep: `site_search`, `form_start`, `form_submit`, `form_error`, `form_abandon`.

**Forms: names, never values.**
- A form is named by `data-perysee-form`, else its `id`, else the path of its action (digits and long identifiers become `:redacted`), cut to 64 characters. A field is named by its `name` or `id`.
- `form_start` at the first field touched, once per form and page; `form_submit` at the submission; `form_error` for a field the browser refuses (once per field and page); `form_abandon` when the page is left, or the tab hidden, after a start without a submission, with the last field touched.
- The script never reads the `value` of a field. A `password` or `hidden` field is never named. A form marked `data-perysee-ignore`, with `role="search"`, with a search field or with a field named like a search parameter is left alone, as are buttons.

**Internal search: a term is data about a person.** The tracker lowers the term, folds spaces, cuts it to 48 characters and sends it as the property `term` (with `empty="1"` when the selector of the site matches). The path of the page stays without its query. The Core's own filter then masks what it can recognise (an address, a long number, an identifier), and a module that keeps terms must filter again and cap what it stores. A name or a sentence cannot be recognised by any filter: the settings page and the guide say that a term can hold personal data and that the publisher is responsible for it, and that a site whose search box invites people to type their situation should leave the option off.

**Size.** The tracker stays under its 5 KiB gzip budget (4.2 KiB with this change) and goes from 1.3.0 to 1.4.0.

## Consequences

- A site that turns on forms and search sends more events: one per form started, sent, in error or abandoned, one per search. The 100 event names and the 50 values per property a day (ADR 008) are the limits of the Core's own reports; the module `site-search` keeps its terms in a table of its own for that reason.
- An abandon is an approximation: leaving a page, or hiding the tab, after a start. A visitor who comes back and sends the form is counted in both.
- The attributes are public, like the rest of the snippet: they say which parameters and selector the site uses.
- A form inside an iframe of another origin, or built in a way that does not fire `focusin`, `submit` or `invalid`, is not seen.
- Rolling back to a Core without the options: the columns stay, the snippet no longer carries the attributes, and a script already loaded keeps sending until its cache ends (at most one hour).
