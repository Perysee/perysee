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

// The address of a pixel and the code to paste. A page pixel is the fallback of the tracking snippet for visitors
// without JavaScript, so it sits in <noscript>; elsewhere a plain image works where no script can run.
export function pixelAddress(base, pixel) {
    return `${String(base ?? "").replace(/\/+$/, "")}/p/${pixel.token}.gif`;
}

export function pixelCode(base, pixel) {
    const image = `<img src="${pixelAddress(base, pixel)}" width="1" height="1" alt="" style="border:0">`;
    return pixel.purpose === "page" ? `<noscript>${image}</noscript>` : image;
}
