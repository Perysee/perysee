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

import { mapOption } from "./map-options.mjs";
import { init, use, registerMap } from "echarts/core";
import { BarChart, LineChart, MapChart } from "echarts/charts";
import {
    GridComponent,
    TooltipComponent,
    VisualMapComponent,
    AriaComponent,
    LegendComponent,
    MarkLineComponent,
    MarkPointComponent,
} from "echarts/components";
import { SVGRenderer } from "echarts/renderers";
use([
    BarChart,
    LineChart,
    MapChart,
    GridComponent,
    TooltipComponent,
    VisualMapComponent,
    AriaComponent,
    LegendComponent,
    MarkLineComponent,
    MarkPointComponent,
    SVGRenderer,
]);
let worldData;
export const create = (element) => init(element, null, { renderer: "svg" });
export async function world(chart, url, rows, theme, state = {}) {
    worldData ??= fetch(url, { credentials: "same-origin" }).then(
        (response) => {
            if (!response.ok) throw Error("Map unavailable");
            return response.json();
        },
    );
    const geo = await worldData;
    registerMap("perysee-world", geo);
    const previous = chart.getOption()?.series?.[0];
    const view = state.reset
        ? {}
        : { zoom: previous?.zoom, center: previous?.center };
    chart.setOption(mapOption(geo, rows, theme, { ...view, ...state }), {
        notMerge: true,
    });
}
