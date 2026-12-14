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

export const initials = (name) =>
    (String(name ?? "").match(/[\p{L}\p{N}]+/gu) ?? [])
        .slice(0, 2)
        .map((word) => word[0].toUpperCase())
        .join("");
// Asks the favicon route for "no content" when a site has no icon, so the avatar falls back to initials.
export const siteAvatar = (src, name) => ({
    src: src ? `${src}${src.includes("?") ? "&" : "?"}initials=1` : undefined,
    alt: name,
    text: initials(name),
});
