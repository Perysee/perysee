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

declare(strict_types=1);

namespace App\Modules\Reports\Pdf;

/**
 * A raster image (PNG, JPEG, WebP or GIF) decoded by GD and kept as RGB pixels with their transparency, ready for a
 * PDF. A larger image is scaled down. Without GD, or for anything GD cannot read (SVG included), there is no image:
 * the document shows the brand name instead.
 */
final class PdfImage
{
    /** Longest side kept, in pixels: a logo prints sharp at this size and the PDF stays small. */
    public const MAX_SIDE = 600;

    /** Largest file read, in bytes. */
    public const MAX_BYTES = 1_048_576;

    private function __construct(
        public readonly int $width,
        public readonly int $height,
        /** RGB, 3 bytes a pixel, row by row. */
        public readonly string $rgb,
        /** Opacity, 1 byte a pixel, or null when the image is opaque. */
        public readonly ?string $alpha,
    ) {}

    public static function fromBytes(string $bytes): ?self
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES || ! function_exists('imagecreatefromstring')) {
            return null;
        }
        $size = @getimagesizefromstring($bytes);
        if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > 25_000_000) {
            return null;
        }
        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            return null;
        }
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $image = imagecreatetruecolor($targetWidth, $targetHeight);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 255, 255, 127));
        imagecopyresampled($image, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        unset($source);

        $rgb = '';
        $alpha = '';
        $transparent = false;
        for ($y = 0; $y < $targetHeight; $y++) {
            for ($x = 0; $x < $targetWidth; $x++) {
                $color = imagecolorat($image, $x, $y);
                // GD keeps 7 bits of transparency (0 opaque, 127 transparent).
                $opacity = 255 - (int) round((($color >> 24) & 0x7F) * 255 / 127);
                $rgb .= chr(($color >> 16) & 0xFF).chr(($color >> 8) & 0xFF).chr($color & 0xFF);
                $alpha .= chr($opacity);
                $transparent = $transparent || $opacity < 255;
            }
        }
        unset($image);

        return new self($targetWidth, $targetHeight, $rgb, $transparent ? $alpha : null);
    }
}
