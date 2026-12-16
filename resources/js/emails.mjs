/**
 * This file is part of Perysee.
 *
 * Copyright (C) 2026 Matteo Ribardière
 * SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception
 *
 * Perysee is free software: you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3, with the
 * Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
 */

// The links of an e-mail campaign: the address of a page with UTM tags, so that the visits it brings are counted in
// Campaigns with no pixel and no consent, and matched with the opens of the pixel of the same campaign (?c=).

export const LINK_DEFAULTS = { source: "newsletter", medium: "email" };

/** The address with its UTM tags, or null while it is not a web address. Tags already in the address are replaced. */
export function campaignLink(address, { campaign = "", source = LINK_DEFAULTS.source, medium = LINK_DEFAULTS.medium, content = "" } = {}) {
    let url;
    try {
        url = new URL(String(address ?? "").trim());
    } catch {
        return null;
    }
    if (!["http:", "https:"].includes(url.protocol)) {
        return null;
    }
    for (const [key, value] of [["utm_source", source], ["utm_medium", medium], ["utm_campaign", campaign], ["utm_content", content]]) {
        const tag = String(value ?? "").trim();
        if (tag === "") {
            url.searchParams.delete(key);
        } else {
            url.searchParams.set(key, tag);
        }
    }
    return url.toString();
}

/** The share of the loads that came through a mail image proxy, as a whole percentage. */
export const proxiedShare = ({ loads, proxied }) => (loads ? Math.round((proxied / loads) * 100) : 0);
