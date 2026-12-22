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

const BAR = 14;
// Height of a label (name and figures), below which two nodes of a column would write over each other.
const LABEL_HEIGHT = 38;
const GAP = 12;
const ORDER = { step: 0, exit: 1, abandoned: 1, pending: 2 };

/** "Event: download_core" → "download_core"; the ways out read "Left". */
export function flowLabel(node) {
    if (node.kind === "exit" || node.kind === "abandoned") return "Left";
    return String(node.label ?? node.name).replace(/^Event:\s*/, "");
}

/**
 * The layout of a session flow: one column per depth, nodes as tall as their sessions, the ways out below the steps,
 * and a ribbon from every node to each of its next ones. Pure geometry; the colours belong to the page.
 * `report` is `{ entries, nodes: [{ name, label, depth, value, kind }], links: [{ source, target, value }] }`.
 */
export function flowLayout(report, { width, height }) {
    const nodes = report.nodes.map((node) => ({ ...node }));
    const columns = Math.max(1, ...nodes.map((node) => node.depth + 1));
    const columnWidth = width / columns;
    const total = Math.max(1, report.entries ?? Math.max(...nodes.map((node) => node.value)));
    // The tallest column decides the scale, so that every column fits with its gaps.
    const byDepth = Array.from({ length: columns }, (_, depth) => nodes.filter((node) => node.depth === depth).sort((a, b) => (ORDER[a.kind] ?? 1) - (ORDER[b.kind] ?? 1) || b.value - a.value));
    const scale = Math.min(...byDepth.map((column) => (height - GAP * Math.max(0, column.length - 1)) / Math.max(1, column.reduce((sum, node) => sum + node.value, 0)))) ;
    const unit = Number.isFinite(scale) && scale > 0 ? Math.min(scale, height / total) : 1;

    for (const [depth, column] of byDepth.entries()) {
        let y = 0;
        for (const node of column) {
            node.x = depth * columnWidth;
            node.h = Math.max(2, node.value * unit);
            node.y = y;
            node.share = Math.round((node.value / total) * 100);
            // A thin node still has to leave room for its two lines of label.
            y += Math.max(node.h, LABEL_HEIGHT) + GAP;
        }
    }

    const byName = Object.fromEntries(nodes.map((node) => [node.name, node]));
    const used = Object.fromEntries(nodes.map((node) => [node.name, 0]));
    const ribbons = [];
    // Outgoing ribbons leave a node in the order of their targets, so that they do not cross.
    for (const link of [...report.links].sort((a, b) => (byName[a.target]?.y ?? 0) - (byName[b.target]?.y ?? 0))) {
        const from = byName[link.source];
        const to = byName[link.target];
        if (!from || !to) continue;
        const thickness = Math.max(1, link.value * unit);
        const y0 = from.y + used[from.name];
        used[from.name] += thickness;
        const x0 = from.x;
        const x1 = to.x;
        const middle = (x0 + x1) / 2;
        const y1 = to.y;
        const path = `M${x0.toFixed(1)} ${y0.toFixed(1)}C${middle.toFixed(1)} ${y0.toFixed(1)} ${middle.toFixed(1)} ${y1.toFixed(1)} ${x1.toFixed(1)} ${y1.toFixed(1)}v${thickness.toFixed(1)}C${middle.toFixed(1)} ${(y1 + thickness).toFixed(1)} ${middle.toFixed(1)} ${(y0 + thickness).toFixed(1)} ${x0.toFixed(1)} ${(y0 + thickness).toFixed(1)}Z`;
        ribbons.push({ source: from.name, target: to.name, value: link.value, path, leaves: to.kind !== "step" });
    }

    return { columns, columnWidth, bar: BAR, nodes, ribbons, height: Math.max(...nodes.map((node) => node.y + node.h)) };
}
