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

export function zoomMap(chart, factor) {
    const current = chart.getOption().series[0].zoom || 1;
    const next = Math.max(1, Math.min(8, current * factor));
    chart.dispatchAction({
        type: "geoRoam",
        seriesIndex: 0,
        zoom: next / current,
        originX: chart.getWidth() / 2,
        originY: chart.getHeight() / 2,
    });
    return chart.getOption().series[0].zoom;
}
