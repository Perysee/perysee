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

import { test } from "node:test";
import assert from "node:assert/strict";
import { dayLabel, labelIndices, stackedOption, stepOption } from "../../resources/js/charts/step-option.mjs";
import { FALLBACK, withAlpha } from "../../resources/js/charts/theme.mjs";

test("a day is written as the month and the day", () => {
    assert.equal(dayLabel("2026-12-02"), "Dec 2");
    assert.equal(dayLabel("Mon"), "Mon");
});

test("the axis names a week apart over a month and closes on the last day", () => {
    assert.deepEqual(labelIndices(7), [0, 1, 2, 3, 4, 5, 6]);
    assert.deepEqual(labelIndices(30), [0, 7, 14, 21, 29]);
    assert.equal(labelIndices(365).length, 6);
    assert.equal(labelIndices(365)[5], 364);
});

test("the chart draws a smooth curve for both periods, the present dot at the end of the last day, from zero", () => {
    const option = stepOption({ values: [1, 4, 2], previous: [2, 2, 2], labels: ["a", "b", "c"], theme: FALLBACK });
    const [previous, current] = option.series;

    assert.equal(option.yAxis.min, 0);
    assert.equal(option.yAxis.position, "right");
    assert.deepEqual(current.data, [[0, 1], [0.5, 1], [1.5, 4], [2.5, 2], [3, 2]]);
    assert.equal(previous.id, "previous");
    assert.deepEqual(current.markPoint.data[0].coord, [3, 2]);
    assert.ok(current.smooth > 0 && current.smoothMonotone === "x", "smooth, without overshoot along the days");
    assert.equal(option.xAxis.axisLabel.formatter(0.5), "a");
    assert.equal(option.xAxis.axisLabel.formatter(2.5), "c");
});

test("a series that ends on a missing day puts the dot on the last known one", () => {
    const option = stepOption({ values: [3, 5, null], labels: ["a", "b", "c"], theme: FALLBACK });
    assert.deepEqual(option.series[0].markPoint.data[0].coord, [2, 5]);
});

test("stacked series are full-width columns that share one scale", () => {
    const option = stackedOption({ labels: ["a", "b"], theme: FALLBACK, series: [{ key: "x", label: "X", values: [3, 1] }, { key: "y", label: "Y", values: [2, null] }] });
    assert.equal(option.series[0].barWidth, "100%");
    assert.equal(option.series[0].stack, option.series[1].stack);
    assert.ok(option.yAxis.max >= 5);
    assert.equal(option.series[0].itemStyle.color, FALLBACK.m5);
});

test("a hex colour takes an alpha, anything else is left alone", () => {
    assert.equal(withAlpha("#0066CC", 0.5), "rgba(0,102,204,0.5)");
    assert.equal(withAlpha("rgb(1,2,3)", 0.5), "rgb(1,2,3)");
});
