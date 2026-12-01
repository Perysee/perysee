import { describeComparison, describeVariation, reasonTexts, variation } from "../comparison.mjs";

const number = new Intl.NumberFormat("en");
export const figure = (value) => (value === null || value === undefined ? "—" : number.format(value));

// A site that was never measured, as opposed to one that is quiet in this period. Demonstration sites carry synthetic data.
export const isWaiting = (site) => !site.first_collected_at && !site.is_demo;

// With three sites or more, the busiest one leads the page.
export function busiestSite(sites, summaries) {
    if (sites.length < 3) return null;
    const pageviews = (site) => summaries[site.id]?.totals.pageviews ?? 0;
    const [first, second] = [...sites].sort((a, b) => pageviews(b) - pageviews(a));
    return pageviews(first) > pageviews(second) ? first : null;
}

export function siteStatus(site, summary) {
    if (summary.freshness.pending) return { label: "Pending", tone: "is-pending" };
    return isWaiting(site) ? { label: "No data", tone: "is-off" } : { label: "Consolidated", tone: "" };
}

// Home shows the change of a period that includes today, as designed, and says on hover that the day is not over.
// Every other reason for withholding a percentage stands.
function homeVariation(current, previous, reliability) {
    const described = describeComparison(current, previous, reliability);
    if (reliability?.reason !== "current_period") return described;
    const change = variation(current, previous);
    if (!change) return described;
    const { text, label } = describeVariation(change);
    return { ...described, percent: text, label, direction: change.direction, reasonText: null, note: reasonTexts.current_period };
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
            ? homeVariation(summary.totals[key], comparison.totals?.[key] ?? null, comparison.reliability?.[key])
            : null,
        unavailable: key === "sessions" && summary.availability.sessions === "unavailable",
    }));
}
