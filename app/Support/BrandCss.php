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

namespace App\Support;

/**
 * The stylesheet of a brand colour, rendered in the page head so that the first paint already wears the brand (no blue
 * flash before the script runs). It is a port of accentCss() in resources/js/branding.mjs, which re-renders it when the
 * brand changes during a visit; tests/fixtures/accent-css.json holds both to the same bytes.
 */
final class BrandCss
{
    private const PATTERN = '/^#[0-9a-fA-F]{6}$/D';

    private const WHITE = '#FFFFFF';

    private const BLACK = '#000000';

    private const INK = '#1D1D1F';

    private const LIGHT_BG = '#FBFBFD';

    /** Neutral steps of the dark theme and the share of the brand each one receives. */
    private const DARK_LEVELS = [
        ['--ui-bg-workspace', '#060709', 4],
        ['--ui-bg', '#0C0D10', 5],
        ['--brand-hero', '#0B0C0F', 5],
        ['--ui-bg-elevated', '#121418', 8],
        ['--ui-bg-panel', '#121418', 8],
        ['--ui-bg-muted', '#191B20', 10],
        ['--ui-bg-overlay', '#191B20', 10],
        ['--brand-subtle', '#191B20', 10],
        ['--ui-border-muted', '#1E2127', 11],
        ['--ui-bg-accented', '#23262C', 12],
        ['--ui-border', '#262A31', 14],
        ['--brand-line', '#31353D', 16],
        ['--ui-border-accented', '#6E7178', 10],
    ];

    private const DARK_TEXTS = [['--ui-text-dimmed', '#A0A0A4'], ['--ui-text-muted', '#BCBCC0'], ['--ui-text-toned', '#DADADD']];

    private const PALETTE = [[50, self::WHITE, 6], [100, self::WHITE, 12], [200, self::WHITE, 25], [300, self::WHITE, 45], [400, self::WHITE, 72], [500, self::WHITE, 100], [600, self::BLACK, 86], [700, self::BLACK, 72], [800, self::BLACK, 56], [900, self::BLACK, 42], [950, self::BLACK, 28]];

    /** The CSS for an accent, or an empty string when there is none or it is not a six digit hex colour. */
    public static function accent(mixed $accent): string
    {
        if (! is_string($accent) || preg_match(self::PATTERN, $accent) !== 1) {
            return '';
        }
        $extreme = self::isExtreme($accent);
        $action = self::action($accent, $extreme);
        $hover = self::mix($action, self::INK, 85);
        $palette = [];
        foreach (self::PALETTE as [$step, $base, $percent]) {
            $palette[$step] = self::mix($accent, $base, $percent);
        }
        [$r, $g, $b] = self::channels($palette[950]);

        $light = [];
        foreach (self::PALETTE as [$step]) {
            $light[] = ["--color-brand-{$step}", $palette[$step]];
        }
        array_push($light,
            ['--ui-primary', $extreme ? self::INK : $accent],
            ['--brand-action', $action],
            ['--brand-action-hover', $hover],
            ['--brand-subtle', self::mix($accent, self::LIGHT_BG, 8)],
            ['--brand-band-deep', "rgb({$r} {$g} {$b} / 0.18)"],
            ['--brand-night', self::mix($accent, '#0A0B0D', 14)],
            ['--brand-night-bar', $palette[400]],
            ['--brand-night-text', $palette[300]],
            // The charts, the map and the tinted bars of the reports follow the accent too.
            ['--brand-sky', $palette[400]],
            ['--brand-navy', $palette[900]],
            ['--brand-bar', self::mix($accent, self::WHITE, 9)],
            ['--brand-map-1', $palette[200]],
            ['--brand-map-2', $palette[300]],
            ['--brand-map-3', $palette[400]],
            ['--brand-map-4', $action],
            ['--brand-map-5', $palette[900]],
            // The "Worth knowing" card is a night panel tinted by the brand.
            ['--brand-note', self::mix($accent, '#0A0B0D', 12)],
            ['--brand-note-line', self::mix($accent, '#0A0B0D', 22)],
            ['--brand-note-dim', self::mix($accent, '#A0A4AB', 18)],
        );

        $halve = self::luminance($accent) > 0.6;
        $surfaces = [];
        foreach (self::DARK_LEVELS as [$key, $neutral, $percent]) {
            $surfaces[$key] = self::mix($accent, $neutral, $halve ? intdiv($percent, 2) : $percent);
        }
        $primary = $extreme ? '#F2F2F4' : self::mix($accent, self::WHITE, 55);
        $dark = [['--ui-primary', $primary], ['--ui-secondary', $primary], ['--ui-info', $primary], ['--brand-action', $action], ['--brand-action-hover', $hover]];
        foreach ($surfaces as $key => $value) {
            $dark[] = [$key, $value];
        }
        array_push($dark, ...self::DARK_TEXTS);
        array_push($dark,
            ['--ui-text-inverted', $surfaces['--ui-bg']],
            ['--brand-art', $palette[200]],
            ['--brand-warn-bg', self::mix('#E5B95C', $surfaces['--ui-bg-elevated'], 9)],
            ['--brand-shadow-up', '0 0 0 1px '.$surfaces['--ui-border']],
            ['--brand-night', self::mix($accent, '#15171B', $halve ? 8 : 16)],
            ['--brand-sky', self::mix($accent, self::WHITE, 72)],
            ['--brand-navy', self::mix($accent, self::WHITE, 22)],
            ['--brand-bar', self::mix($accent, $surfaces['--ui-bg'], $halve ? intdiv(22, 2) : 22)],
            ['--brand-map-0', self::mix($accent, $surfaces['--ui-bg-muted'], 8)],
            ['--brand-map-1', self::mix($accent, $surfaces['--ui-bg-muted'], 25)],
            ['--brand-map-2', self::mix($accent, $surfaces['--ui-bg-muted'], 40)],
            ['--brand-map-3', self::mix($accent, $surfaces['--ui-bg-muted'], 62)],
            ['--brand-map-4', $primary],
            ['--brand-map-5', self::mix($accent, self::WHITE, 22)],
            ['--brand-note', self::mix($accent, '#0A0B0D', $halve ? intdiv(12, 2) : 12)],
            ['--brand-note-line', self::mix($accent, '#0A0B0D', $halve ? intdiv(22, 2) : 22)],
            ['--brand-note-dim', self::mix($accent, '#A0A4AB', 18)],
            ['--brand-ghost', self::mix($accent, '#4B4F57', 14)],
            ['--brand-soft', $surfaces['--ui-bg-muted']],
            ['--brand-field', $surfaces['--ui-bg-accented']],
        );

        return self::block(':root', $light).self::block('.dark', $dark);
    }

    /** @return array{int, int, int} */
    private static function channels(string $hex): array
    {
        return [(int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2))];
    }

    private static function mix(string $a, string $b, int $percent): string
    {
        $x = self::channels($a);
        $y = self::channels($b);
        $out = '#';
        foreach ($x as $i => $value) {
            $out .= str_pad(dechex(intdiv($value * $percent + $y[$i] * (100 - $percent) + 50, 100)), 2, '0', STR_PAD_LEFT);
        }

        return strtoupper($out);
    }

    private static function luminance(string $hex): float
    {
        $linear = array_map(static function (int $value): float {
            $v = $value / 255;

            return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, self::channels($hex));

        return $linear[0] * 0.2126 + $linear[1] * 0.7152 + $linear[2] * 0.0722;
    }

    private static function contrast(string $a, string $b): float
    {
        $x = self::luminance($a);
        $y = self::luminance($b);

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    private static function isExtreme(string $hex): bool
    {
        $l = self::luminance($hex);

        return $l < 0.02 || $l > 0.6;
    }

    private static function action(string $accent, bool $extreme): string
    {
        $colour = $accent;
        for ($percent = 95; $extreme && self::contrast(self::WHITE, $colour) < 4.5 && $percent >= 0; $percent -= 5) {
            $colour = self::mix($accent, self::INK, $percent);
        }

        return $colour;
    }

    /** @param list<array{string, string}> $entries */
    private static function block(string $selector, array $entries): string
    {
        return $selector.'{'.implode('', array_map(static fn (array $e): string => "{$e[0]}:{$e[1]};", $entries)).'}';
    }
}
