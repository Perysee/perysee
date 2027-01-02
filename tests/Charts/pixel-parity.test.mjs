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

import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

// The measures of the delivered mockups, which the move to UTable had lost.
test('report tables keep the sizes of a report: no padding between columns, 12px headings, 13px figures', () => {
    const table = read('resources/js/Components/ui/ReportTable.vue');

    assert.match(table, /th: "p-0 pt-2 pb-2\.5 text-xs leading-\[1\.45\] whitespace-normal font-normal text-\(--dim\)"/);
    assert.match(table, /td: `border-t border-\(--line\) p-0 text-default whitespace-normal text-\[13px\] leading-\[1\.45\]/);
    assert.doesNotMatch(table, /pe-3/);
    assert.match(read('resources/css/ui.css'), /\.perysee-content table th:not\(:where\(\.report-table th\)\)/);
});

test('the rules of the older tables leave the report tables alone', () => {
    const app = read('resources/css/app.css');

    assert.doesNotMatch(app, /\.brand-table (thead|table)\b/);
    assert.doesNotMatch(read('resources/css/ui.css'), /\.brand-table thead th,/);
    assert.doesNotMatch(read('resources/js/Components/ui/ReportTable.vue'), /wide-table/);
});

test('the sheet has no panel border beside it and its title keeps the line of the page', () => {
    assert.match(read('resources/js/Components/WorkspaceLayout.vue'), /<UDashboardPanel :ui="\{ root: 'min-h-0 lg:not-last:border-e-0' \}">/);
    assert.match(read('resources/js/Components/ui/PageHeader.vue'), /leading-\[1\.45\]/);
});

test('the heading of a settings page puts its description under the title and centres the actions', () => {
    const heading = read('resources/js/Components/ui/PageHeading.vue');

    assert.match(heading, /grid-cols-1 items-center gap-x-6 gap-y-0\.5 sm:grid-cols-\[minmax\(0,1fr\)_auto\]/);
    assert.match(heading, /description: "order-2 mt-0 min-w-0 text-muted text-\[14px\]! leading-\[1\.45\]! sm:col-start-1"/);
});

test('the steps of the installation card keep the measures of the design', () => {
    const page = read('resources/js/Components/SiteOnboardingPage.vue');

    assert.match(page, /<header class="border-b border-\(--line\) px-5 sm:px-10 pt-7 pb-5">/);
    assert.match(page, /class="grid grid-cols-3 gap-3\.5"/);
    assert.match(page, /class="text-\[15px\] leading-6" :class="step === item\.key \? 'font-semibold text-\(--text\)' : 'text-\(--dim\)'"/);
    assert.match(page, /block h-1 rounded-\[2px\] mb-3\.5" :class="item\.done \|\| step === item\.key \? 'bg-\(--blue\)' : 'bg-\(--line\)'"/);
});

test('on a phone the period switch follows the title of a report', () => {
    assert.match(read('resources/js/Components/ui/PageHeader.vue'), /root: "h-auto justify-start gap-2\.5"/);
});
