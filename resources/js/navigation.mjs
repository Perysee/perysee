export const sectionGroups = [
    {
        label: "Traffic",
        sections: [
            { key: "overview", glyph: "~/", label: "Overview", icon: "i-tabler-chart-line", keywords: ["home", "summary", "resume", "accueil", "stats"] },
            { key: "pages", glyph: "//", label: "Pages", icon: "i-tabler-file-text", keywords: ["paths", "urls", "content", "pages vues", "contenu"] },
            { key: "sources", glyph: "<-", label: "Sources", icon: "i-tabler-arrow-up-right", keywords: ["referrers", "traffic", "ai", "ia", "search", "origine", "trafic"] },
            { key: "campaigns", glyph: "<>", label: "Campaigns", icon: "i-tabler-speakerphone", keywords: ["utm", "marketing", "campagnes", "newsletter"] },
        ],
    },
    {
        label: "Audience",
        sections: [
            { key: "devices", glyph: "[_]", label: "Devices", icon: "i-tabler-device-desktop", keywords: ["browser", "navigateur", "mobile", "desktop", "tablet", "appareils", "os"] },
            { key: "countries", glyph: "()", label: "Countries", icon: "i-tabler-world", keywords: ["pays", "country", "map", "carte", "geo", "location"] },
            { key: "sessions", glyph: "||", label: "Sessions", icon: "i-tabler-users", keywords: ["visits", "visiteurs", "visitors"] },
        ],
    },
    {
        label: "Behavior",
        sections: [
            { key: "events", glyph: "**", label: "Events", icon: "i-tabler-bolt", keywords: ["conversions", "evenements", "custom", "goals"] },
            { key: "funnels", glyph: "\\/", label: "Funnels", icon: "i-tabler-filter", keywords: ["conversion", "entonnoirs", "steps", "etapes"] },
            { key: "goals", glyph: "(o)", label: "Goals", icon: "i-tabler-target", keywords: ["conversions", "objectifs", "targets", "signup", "taux"] },
            { key: "journeys", glyph: "~>", label: "Journeys", icon: "i-tabler-route", keywords: ["parcours", "paths", "flow", "sankey"] },
        ],
    },
    {
        label: "Live",
        sections: [
            { key: "realtime", glyph: ">_", label: "Recent activity", icon: "i-tabler-activity", keywords: ["live", "now", "recent", "temps reel", "activity"] },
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
