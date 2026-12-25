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

export const sectionGroups = [
    {
        label: "Traffic",
        sections: [
            { key: "overview", description: "Visitors, pageviews and trend at a glance", label: "Overview", icon: "i-tabler-chart-line", keywords: ["home", "summary", "resume", "accueil", "stats"] },
            { key: "pages", description: "The pages people read, and where they enter", label: "Pages", icon: "i-tabler-file-text", keywords: ["paths", "urls", "content", "pages vues", "contenu"] },
            { key: "sources", description: "Where visitors come from, search and AI included", label: "Sources", icon: "i-tabler-arrow-up-right", keywords: ["referrers", "traffic", "ai", "ia", "search", "origine", "trafic"] },
            { key: "campaigns", description: "UTM campaigns and what they bring in", label: "Campaigns", icon: "i-tabler-speakerphone", keywords: ["utm", "marketing", "campagnes", "newsletter"] },
        ],
    },
    {
        label: "Audience",
        sections: [
            { key: "devices", description: "Browsers, systems and screen sizes", label: "Devices", icon: "i-tabler-device-desktop", keywords: ["browser", "navigateur", "mobile", "desktop", "tablet", "appareils", "os"] },
            { key: "countries", description: "Where in the world your visitors are", label: "Countries", icon: "i-tabler-world", keywords: ["pays", "country", "map", "carte", "geo", "location"] },
            { key: "sessions", description: "Visits from first page to last", label: "Sessions", icon: "i-tabler-users", keywords: ["visits", "visiteurs", "visitors"] },
        ],
    },
    {
        label: "Behavior",
        sections: [
            { key: "events", description: "Custom events and their properties", label: "Events", icon: "i-tabler-bolt", keywords: ["conversions", "evenements", "custom", "goals"] },
            { key: "funnels", description: "Step by step conversion, with versions", label: "Funnels", icon: "i-tabler-filter", keywords: ["conversion", "entonnoirs", "steps", "etapes"] },
            { key: "goals", description: "Outcomes that matter, and their rate", label: "Goals", icon: "i-tabler-target", keywords: ["conversions", "objectifs", "targets", "signup", "taux"] },
            { key: "broken-links", description: "Pages not found, and where their links are", label: "Broken links", icon: "i-tabler-unlink", keywords: ["404", "not found", "liens", "casses", "introuvable"] },
            { key: "errors", description: "JavaScript errors your visitors met", label: "Errors", icon: "i-tabler-bug", keywords: ["javascript", "erreurs", "bugs", "exceptions", "console"] },
            { key: "performance", description: "Web Vitals on the devices of your visitors", label: "Performance", icon: "i-tabler-gauge", keywords: ["web vitals", "lcp", "inp", "cls", "vitesse", "speed", "lent"] },
            { key: "reading", description: "How long pages stay on screen and how far they are read", label: "Reading", icon: "i-tabler-book", keywords: ["lecture", "scroll", "temps", "time on page", "depth"] },
            { key: "crawlers", description: "AI robots that read your pages", label: "AI crawlers", icon: "i-tabler-robot", keywords: ["robots", "bots", "gptbot", "claudebot", "perplexity", "ia"] },
            { key: "journeys", description: "The paths visitors take through the site", label: "Journeys", icon: "i-tabler-route", keywords: ["parcours", "paths", "flow", "sankey"] },
        ],
    },
    {
        label: "Email",
        sections: [
            { key: "emails", description: "Opens of your e-mails, their pixels and the visits they bring", label: "E-mail campaigns", icon: "i-tabler-mail", keywords: ["email", "e-mail", "newsletter", "pixel", "pixels", "opens", "ouverture", "campagnes"] },
            { key: "email-links", description: "Links with UTM tags for your e-mails", label: "Campaign links", icon: "i-tabler-link", keywords: ["utm", "links", "liens", "newsletter", "email", "builder"] },
        ],
    },
    {
        label: "Live",
        sections: [
            { key: "realtime", description: "What is happening on the site right now", label: "Recent activity", icon: "i-tabler-activity", keywords: ["live", "now", "recent", "temps reel", "activity"] },
        ],
    },
];
export const sectionList = sectionGroups.flatMap(({ sections }) => sections);
export const groupedItems = (toItem) =>
    sectionGroups.flatMap(({ label, sections }) => [
        { label, type: "label" },
        ...sections.map(toItem),
    ]);
export const limitSites = (sites, max) => ({
    visible: sites.slice(0, max),
    hidden: Math.max(0, sites.length - max),
});
