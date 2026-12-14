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
import { areaPath, linePath, niceScale, smoothArea, smoothLine, xTicks } from '../../resources/js/home/chart.mjs';

test('a line spreads the points over the width, with zero on the baseline', () => {
    assert.equal(linePath([0, 5, 10], 300, 90, 10), 'M0.0 90.0L150.0 45.0L300.0 0.0');
    assert.equal(areaPath([0, 10], 300, 90, 10), 'M0.0 90.0L0.0 90.0L300.0 0.0L300.0 90.0Z');
});

test('a missing value breaks the line instead of falling to zero', () => {
    assert.equal(linePath([10, null, 10, 10], 300, 90, 10), 'M0.0 0.0M200.0 0.0L300.0 0.0');
    assert.equal(linePath([], 300, 90, 10), '');
});

test('a single point still draws a mark', () => {
    assert.equal(linePath([5], 300, 90, 10), 'M150.0 45.0h0.1');
});

test('the vertical axis has four round steps above the highest value', () => {
    assert.deepEqual(niceScale(409), { max: 500, ticks: [0, 125, 250, 375, 500] });
    assert.deepEqual(niceScale(0), { max: 4, ticks: [0, 1, 2, 3, 4] });
    assert.deepEqual(niceScale(3), { max: 4, ticks: [0, 1, 2, 3, 4] });
    assert.deepEqual(niceScale(7800), { max: 8000, ticks: [0, 2000, 4000, 6000, 8000] });
});

test('date labels are thinned so they never collide', () => {
    const days = Array.from({ length: 30 }, (_, index) => `2026-10-${String(index + 1).padStart(2, '0')}`);
    assert.deepEqual(xTicks(days).map((tick) => tick.label).slice(0, 3), ['Oct 1', 'Oct 5', 'Oct 9']);
    assert.equal(xTicks(days.slice(0, 7)).length, 7);
    const hours = Array.from({ length: 24 }, (_, hour) => `${String(hour).padStart(2, '0')}:00 CEST`);
    assert.deepEqual(xTicks(hours).slice(0, 2), [{ at: 0, label: '00:00' }, { at: 3 / 23, label: '03:00' }]);
});

test('a smooth line is a chain of curves through every point, never leaving the chart', () => {
    const path = smoothLine([0, 8, 2, 10, 0], 400, 100, 10);

    assert.match(path, /^M0\.0 100\.0(C[\d. ]+){4}$/);
    assert.ok(!path.includes('NaN'));
    const numbers = path.match(/-?\d+\.\d/g).map(Number);
    const ys = numbers.filter((_, index) => index % 2 === 1);
    assert.ok(ys.every((y) => y >= 0 && y <= 100), 'a monotone curve does not overshoot the baseline or the top');
});

test('a smooth line through a single point or nothing is as plain as the straight one', () => {
    assert.equal(smoothLine([], 300, 90, 10), '');
    assert.equal(smoothLine([5], 300, 90, 10), 'M150.0 45.0h0.1');
});

test('a smooth line stops at a missing value and starts again after it', () => {
    const path = smoothLine([1, 2, null, 3, 4], 400, 100, 10);

    assert.equal((path.match(/M/g) ?? []).length, 2);
});

test('the smooth area closes under the curve on the baseline', () => {
    const area = smoothArea([0, 10, 5], 200, 100, 10);

    assert.match(area, /^M0\.0 100\.0L0\.0 100\.0C/);
    assert.match(area, /L200\.0 100\.0Z$/);
});

test('a note sits at the share of the width of its day, and only days of the chart get one', async () => {
    const { notePlaces } = await import('../../resources/js/home/chart.mjs');
    const series = [{ date: '2026-10-18' }, { date: '2026-10-19' }, { date: '2026-10-20' }];
    const notes = [{ x: '2026-10-19', text: 'Launch', description: 'Launch (Oct 19, 2026)' }, { x: '2026-09-01', text: 'Old' }];
    assert.deepEqual(notePlaces(series, notes), [{ index: 1, left: '50.00%', text: 'Launch', description: 'Launch (Oct 19, 2026)' }]);
    assert.deepEqual(notePlaces([{ date: '2026-10-19' }], [{ x: '2026-10-19', text: 'Solo', description: 'Solo' }]), [{ index: 0, left: '50.00%', text: 'Solo', description: 'Solo' }]);
    assert.deepEqual(notePlaces(series, undefined), []);
});
