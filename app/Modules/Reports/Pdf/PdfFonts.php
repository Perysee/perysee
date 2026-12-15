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
 * The two standard fonts every PDF reader carries (Helvetica and Helvetica-Bold), so a document needs no font file.
 * Text is written in WinAnsiEncoding: French and the other languages written in Latin letters; a character outside
 * it becomes "?". Widths come from the Adobe metrics of the fonts, in thousandths of the font size.
 */
final class PdfFonts
{
    public const REGULAR = 'F1';

    public const BOLD = 'F2';

    /** Unicode characters of WinAnsiEncoding outside Latin-1, and look-alikes the documents use. */
    private const SPECIAL = [
        0x20AC => 0x80, 0x201A => 0x82, 0x0192 => 0x83, 0x201E => 0x84, 0x2026 => 0x85, 0x2020 => 0x86, 0x2021 => 0x87,
        0x02C6 => 0x88, 0x2030 => 0x89, 0x0160 => 0x8A, 0x2039 => 0x8B, 0x0152 => 0x8C, 0x017D => 0x8E, 0x2018 => 0x91,
        0x2019 => 0x92, 0x201C => 0x93, 0x201D => 0x94, 0x2022 => 0x95, 0x2013 => 0x96, 0x2014 => 0x97, 0x02DC => 0x98,
        0x2122 => 0x99, 0x0161 => 0x9A, 0x203A => 0x9B, 0x0153 => 0x9C, 0x017E => 0x9E, 0x0178 => 0x9F,
        // Look-alikes: the minus sign, thin and narrow no-break spaces, the non-breaking hyphen.
        0x2212 => 0x2D, 0x2009 => 0xA0, 0x202F => 0xA0, 0x2007 => 0xA0, 0x2011 => 0x2D, 0x2010 => 0x2D,
    ];

    /** Widths of the printable ASCII characters (32 to 126). */
    private const ASCII = [
        self::REGULAR => [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584],
        self::BOLD => [278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611, 975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556, 333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584],
    ];

    /** Widths of the characters 128 to 255 of WinAnsiEncoding (0 where the code is unused). */
    private const HIGH = [
        self::REGULAR => [
            556, 0, 222, 556, 333, 1000, 556, 556, 333, 1000, 667, 333, 1000, 0, 611, 0, 0, 222, 222, 333, 333, 350, 556, 1000, 333, 1000, 500, 333, 944, 0, 500, 667,
            278, 333, 556, 556, 556, 556, 260, 556, 333, 737, 370, 556, 584, 333, 737, 333, 400, 584, 333, 333, 333, 556, 537, 278, 333, 333, 365, 556, 834, 834, 834, 611,
            667, 667, 667, 667, 667, 667, 1000, 722, 667, 667, 667, 667, 278, 278, 278, 278, 722, 722, 778, 778, 778, 778, 778, 584, 778, 722, 722, 722, 722, 667, 667, 611,
            556, 556, 556, 556, 556, 556, 889, 500, 556, 556, 556, 556, 278, 278, 278, 278, 556, 556, 556, 556, 556, 556, 556, 584, 611, 556, 556, 556, 556, 500, 556, 500,
        ],
        self::BOLD => [
            556, 0, 278, 556, 500, 1000, 556, 556, 333, 1000, 667, 333, 1000, 0, 611, 0, 0, 278, 278, 500, 500, 350, 556, 1000, 333, 1000, 556, 333, 944, 0, 500, 667,
            278, 333, 556, 556, 556, 556, 280, 556, 333, 737, 370, 556, 584, 333, 737, 333, 400, 584, 333, 333, 333, 611, 556, 278, 333, 333, 365, 556, 834, 834, 834, 611,
            722, 722, 722, 722, 722, 722, 1000, 722, 667, 667, 667, 667, 278, 278, 278, 278, 722, 722, 778, 778, 778, 778, 778, 584, 778, 722, 722, 722, 722, 667, 667, 611,
            556, 556, 556, 556, 556, 556, 889, 556, 556, 556, 556, 556, 278, 278, 278, 278, 611, 611, 611, 611, 611, 611, 611, 584, 611, 611, 611, 611, 611, 556, 611, 556,
        ],
    ];

    /** The PostScript name of a font resource. */
    public static function baseFont(string $font): string
    {
        return $font === self::BOLD ? 'Helvetica-Bold' : 'Helvetica';
    }

    /** UTF-8 text as bytes of WinAnsiEncoding; control characters are dropped, the unknown become "?". */
    public static function encode(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        $bytes = '';
        foreach (mb_str_split($text, 1, 'UTF-8') as $character) {
            $code = mb_ord($character, 'UTF-8');
            if ($code === false || $code < 0x20 || ($code >= 0x7F && $code < 0xA0)) {
                continue;
            }
            $bytes .= chr(match (true) {
                isset(self::SPECIAL[$code]) => self::SPECIAL[$code],
                $code <= 0xFF => $code,
                default => 0x3F,
            });
        }

        return $bytes;
    }

    /** Width of WinAnsi bytes, in points, at the given size. */
    public static function width(string $bytes, string $font, float $size): float
    {
        $font = $font === self::BOLD ? self::BOLD : self::REGULAR;
        $units = 0;
        $length = strlen($bytes);
        for ($i = 0; $i < $length; $i++) {
            $code = ord($bytes[$i]);
            $units += match (true) {
                $code >= 32 && $code <= 126 => self::ASCII[$font][$code - 32],
                $code >= 128 => self::HIGH[$font][$code - 128] ?: 556,
                default => 0,
            };
        }

        return $units * $size / 1000;
    }

    /**
     * Cuts text into lines no wider than $width; a word longer than a line is cut where it overflows.
     *
     * @return list<string> lines as WinAnsi bytes
     */
    public static function wrap(string $text, string $font, float $size, float $width): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', $text) ?: [''] as $paragraph) {
            $line = '';
            foreach (preg_split('/ +/', self::encode($paragraph)) ?: [] as $word) {
                $candidate = $line === '' ? $word : $line.' '.$word;
                if (self::width($candidate, $font, $size) <= $width) {
                    $line = $candidate;

                    continue;
                }
                if ($line !== '') {
                    $lines[] = $line;
                }
                $line = $word;
                while ($line !== '' && self::width($line, $font, $size) > $width) {
                    $cut = self::fit($line, $font, $size, $width);
                    $lines[] = substr($line, 0, $cut);
                    $line = substr($line, $cut);
                }
            }
            $lines[] = $line;
        }

        return $lines;
    }

    /** One line, shortened with an ellipsis when it is wider than $width. */
    public static function truncate(string $text, string $font, float $size, float $width): string
    {
        return self::clip(self::encode(preg_replace('/\s+/u', ' ', $text) ?? $text), $font, $size, $width);
    }

    /** WinAnsi bytes on one line, shortened with an ellipsis when they are wider than $width. */
    public static function clip(string $bytes, string $font, float $size, float $width): string
    {
        if (self::width($bytes, $font, $size) <= $width) {
            return $bytes;
        }
        $ellipsis = "\x85";
        $room = max(0.0, $width - self::width($ellipsis, $font, $size));

        return rtrim(substr($bytes, 0, self::fit($bytes, $font, $size, $room))).$ellipsis;
    }

    /** How many bytes of $bytes fit in $width, at least one so a line always moves on. */
    private static function fit(string $bytes, string $font, float $size, float $width): int
    {
        $length = strlen($bytes);
        for ($count = 1; $count <= $length; $count++) {
            if (self::width(substr($bytes, 0, $count), $font, $size) > $width) {
                return max(1, $count - 1);
            }
        }

        return $length;
    }
}
