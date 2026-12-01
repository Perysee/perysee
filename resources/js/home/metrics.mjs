import { describeComparison } from "../comparison.mjs";

const number = new Intl.NumberFormat("en");
export const figure = (value) => (value === null || value === undefined ? "—" : number.format(value));

// A site that was never measured, as opposed to one that is quiet in this period. Demonstration sites carry synthetic data.
export const isWaiting = (site) => !site.first_collected_at && !site.is_demo;

export function siteStatus(site, summary) {
    if (summary.freshness.pending) return { label: "Pending", tone: "is-pending" };
    return isWaiting(site) ? { label: "No data", tone: "is-off" } : { label: "Consolidated", tone: "" };
}

export function siteMetrics(summary, comparison) {
    return [
        ["pageviews", "Pageviews"],
        ["sessions", "Sessions"],
        ["custom_events", "Custom events"],
    ].map(([key, label]) => ({
        key,
        label,
        value: figure(summary.totals[key]),
        variation: comparison
            ? describeComparison(summary.totals[key], comparison.totals?.[key] ?? null, comparison.reliability?.[key])
            : null,
        unavailable: key === "sessions" && summary.availability.sessions === "unavailable",
    }));
}
