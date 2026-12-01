import { test } from 'node:test';
import assert from 'node:assert/strict';
import { areaPath, linePath, niceScale, xTicks } from '../../resources/js/home/chart.mjs';
import { scene } from '../../resources/js/home/ascii-dome.mjs';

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

test('the backdrop is a fixed grid of characters, the same for the same frame', () => {
    const lines = scene(0, 320, 34).split('\n');
    assert.equal(lines.length, 34);
    assert.ok(lines.every((line) => line.length === 320));
    assert.equal(scene(3, 80, 10), scene(3, 80, 10));
    assert.notEqual(scene(0, 320, 34), scene(40, 320, 34));
});
