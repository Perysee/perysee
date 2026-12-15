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

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { lineOption } from '../../resources/js/chart-options.mjs';
test('sessions retain unavailable gaps and exact chart values', () => {
    const option = lineOption([{label:'00:00 CEST',sessions:4},{label:'02:00 CET',sessions:null},{label:'03:00 CET',sessions:2}], 'sessions');
    assert.deepEqual(option.series[0].data, [4,null,2]);
    assert.equal(option.series[0].connectNulls, false);
    assert.deepEqual(option.xAxis.data, ['00:00 CEST','02:00 CET','03:00 CET']);
});
test('chart keeps integer metrics without smoothing or changing totals', () => {
    const option = lineOption([{label:'2026-10-24',pageviews:2},{label:'2026-10-25',pageviews:8}], 'pageviews');
    assert.deepEqual(option.series[0].data,[2,8]);
    assert.equal(option.series[0].smooth,false);
    assert.equal(option.yAxis.minInterval,1);
    assert.equal(option.tooltip.renderMode,'richText');
});

for (const [mode, background, text] of [['light', '#FBFBFD', '#1D1D1F'], ['dark', '#080E18', '#F2F2F4']]) {
    test(`chart tooltips and labels follow the ${mode} theme`, () => {
        const option = lineOption([{label:'Today',pageviews:8}], 'pageviews', {background, text});
        assert.equal(option.tooltip.backgroundColor, background);
        assert.equal(option.tooltip.textStyle.color, text);
        assert.equal(option.xAxis.axisLabel.color, text);
        assert.equal(option.series[0].lineStyle.color, '#0066CC');
    });
}

test("daily labels read as short dates on the axis and stay complete in the tooltip", () => {
    const option = lineOption([{label:'2026-11-03',pageviews:2},{label:'2026-11-04',pageviews:8}], 'pageviews');

    assert.equal(option.xAxis.axisLabel.formatter('2026-11-03'), 'Nov 3');
    assert.equal(option.xAxis.axisLabel.formatter('00:00 CET'), '00:00 CET', 'hour labels are left alone');
    assert.deepEqual(option.xAxis.data, ['2026-11-03', '2026-11-04'], 'the data keeps the full date for the tooltip');
});

const month = Array.from({ length: 30 }, (_, index) => ({ label: `2026-11-${String(index + 1).padStart(2, '0')}`, pageviews: index === 3 ? 409 : 100 }));

test('report charts are drawn like the home chart: four round steps, quiet mono labels, thin lines', () => {
    const option = lineOption(month, 'pageviews', { mono: 'JetBrains Mono', dim: '#646466', hair: '#EFEFF1', text: '#1D1D1F' });

    assert.equal(option.yAxis.max, 500);
    assert.equal(option.yAxis.interval, 125);
    assert.equal(option.yAxis.splitLine.lineStyle.color, '#EFEFF1');
    for (const axis of [option.xAxis, option.yAxis]) {
        assert.equal(axis.axisLabel.fontFamily, 'JetBrains Mono');
        assert.equal(axis.axisLabel.fontSize, 11);
        assert.equal(axis.axisLabel.color, '#646466');
    }
    assert.equal(option.xAxis.axisLabel.interval, 3, 'one date in four on a month');
    assert.equal(option.series[0].lineStyle.width, 2);
    assert.equal(option.series[0].areaStyle.opacity, 0.09);
    assert.equal(option.tooltip.axisPointer.lineStyle.color, '#1D1D1F');
});

test('the vertical axis makes room for a higher previous period', () => {
    const option = lineOption(month, 'pageviews', { comparison: month.map((point) => ({ ...point, pageviews: 900 })) });

    assert.equal(option.yAxis.max, 1000);
    assert.equal(option.legend.show, false, 'the panel heading carries the legend');
});
