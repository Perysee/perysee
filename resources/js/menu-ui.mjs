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

// The drop-down menus of the top bar, as drawn: 280 px wide, entries of 9 x 10 px with an 18 px icon, a title and a
// line saying what the entry leads to (which wraps rather than being cut).
export const menuUi = {
    content: "w-[280px] max-w-[calc(100vw-16px)] shadow-none ring-0 brand-menu",
    group: "p-1.5",
    item: "gap-3 px-2.5 py-[9px] before:inset-0",
    itemLeadingIcon: "size-[18px] mt-0.5",
    itemWrapper: "gap-px",
    itemLabel: "text-sm font-medium",
    itemDescription: "text-xs whitespace-normal",
    label: "px-2.5 pt-2 pb-1.5 text-xs font-normal text-dimmed",
    separator: "mx-1 my-1.5",
};
