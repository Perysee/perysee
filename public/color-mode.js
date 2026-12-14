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

// Apply the saved appearance before styles load to avoid a theme flash.
try {
    document.documentElement.classList.toggle('dark', localStorage.getItem('perysee-color-mode') === 'dark');
} catch { /* Storage may be unavailable in private browser contexts. */ }
