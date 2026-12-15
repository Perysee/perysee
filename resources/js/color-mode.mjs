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

export function applyColorMode(dark, root, storage) {
    root.classList.toggle("dark", dark);
    try {
        storage?.setItem("perysee-color-mode", dark ? "dark" : "light");
    } catch {
        // Appearance still works when storage is unavailable.
    }
}
