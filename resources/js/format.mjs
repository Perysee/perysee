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

const NBSP = "\u00a0";

/** 6494 → "6,494"; a missing figure is a dash, never a zero. */
export function count(value) {
    return value === null || value === undefined || Number.isNaN(value) ? "—" : Math.round(value).toLocaleString("en-US");
}

/** 2.1337 → "2.13". */
export function ratio(value, digits = 2) {
    return value === null || value === undefined || Number.isNaN(value) ? "—" : value.toFixed(digits);
}

/** 0.296 → "29.6 %" (one decimal below ten, whole above for shares). */
export function percent(value, digits = 0) {
    return value === null || value === undefined || Number.isNaN(value) ? "—" : `${value.toFixed(digits)}${NBSP}%`;
}

/** 29.4 → "+29 %", -28 → "-28 %"; null when the change cannot be told. */
export function signedPercent(value) {
    if (value === null || value === undefined || Number.isNaN(value)) return "";
    const rounded = Math.round(value);

    return `${rounded > 0 ? "+" : rounded < 0 ? "-" : ""}${Math.abs(rounded)}${NBSP}%`;
}

/** Change in percent between a figure and the one before it, null when the base is zero. */
export function changeOf(current, previous) {
    return previous > 0 && current !== null && current !== undefined ? ((current - previous) / previous) * 100 : null;
}
