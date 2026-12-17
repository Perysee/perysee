<?php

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

namespace App\Modules;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Throwable;

/**
 * A QR code for a module, drawn here as an SVG so that nothing is sent to a third party.
 *
 * @api Part of module API 1, from {@see ModuleApi::SHORT_ROUTES_SINCE}.
 */
final class ModuleQr
{
    /** The longest text a code holds: beyond it the drawing is refused. */
    public const MAX_LENGTH = 1000;

    /** The drawing of $text, with no XML prolog so that it can sit in a page; null for an empty or too long text. */
    public static function svg(string $text, int $size = 200): ?string
    {
        if ($text === '' || strlen($text) > self::MAX_LENGTH) {
            return null;
        }
        try {
            $svg = (new Writer(new ImageRenderer(new RendererStyle(max(64, min($size, 1024)), 2), new SvgImageBackEnd)))->writeString($text);

            return preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg);
        } catch (Throwable) {
            return null;
        }
    }
}
