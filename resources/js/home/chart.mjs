// Geometry of the Home charts: plain SVG paths, so they match the mockup exactly and stay light.
import { shortDate } from "../chart-options.mjs";

const point = (values, index, width, height, max) => {
    const x = values.length === 1 ? width / 2 : (index / (values.length - 1)) * width;
    return `${x.toFixed(1)} ${(height - (values[index] / max) * height).toFixed(1)}`;
};

export function linePath(values, width, height, max) {
    let path = "";
    let drawing = false;
    values.forEach((value, index) => {
        if (value === null || value === undefined) {
            drawing = false;
            return;
        }
        path += `${drawing ? "L" : "M"}${point(values, index, width, height, max)}`;
        drawing = true;
    });
    return values.length === 1 && path ? `${path}h0.1` : path;
}

export function areaPath(values, width, height, max) {
    const known = values.map((value) => value ?? 0);
    if (known.length < 2) return "";
    const points = known.map((_, index) => point(known, index, width, height, max));
    return `M0.0 ${height.toFixed(1)}L${points.join("L")}L${width.toFixed(1)} ${height.toFixed(1)}Z`;
}

export function niceScale(highest) {
    const top = Math.max(highest, 4);
    const magnitude = 10 ** Math.floor(Math.log10(top / 4));
    const step = [1, 1.25, 1.5, 2, 2.5, 3, 4, 5, 7.5, 10]
        .map((multiple) => multiple * magnitude)
        // Counts are whole numbers: a step such as 1.25 would label the axis with fractions.
        .find((candidate) => Number.isInteger(candidate) && candidate * 4 >= top);
    return { max: step * 4, ticks: [0, 1, 2, 3, 4].map((index) => step * index) };
}

// How many points share one date label.
export const tickEvery = (count) => (count <= 7 ? 1 : count <= 24 ? 3 : Math.ceil(count / 8));

export function xTicks(labels) {
    const every = tickEvery(labels.length);
    return labels.flatMap((label, index) =>
        index % every
            ? []
            : [{
                  at: labels.length === 1 ? 0.5 : index / (labels.length - 1),
                  label: /^\d{2}:\d{2}/.test(label) ? label.slice(0, 5) : shortDate(label),
              }],
    );
}
