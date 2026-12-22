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

import { queryUrl, reportFilters } from "./interface-query.mjs";

/**
 * The address of the same report filtered on one value (or a list of them), the dates and the comparison kept.
 * `path` is the report to open (a path, never an address with a protocol).
 */
export function filterHref(path, currentUrl, period, dimension, value) {
    const current = reportFilters(currentUrl);
    delete current.value;
    delete current.source_group;
    delete current.provider;

    return queryUrl(path, { ...current, from: period.from, to: period.to, compare: period.compare === "previous" ? "previous" : null, filters: { ...current.filters, [dimension]: Array.isArray(value) ? value : [value] } });
}
