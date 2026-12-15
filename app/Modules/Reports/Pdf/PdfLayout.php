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

use App\Modules\Reports\PrintDocument;

/**
 * Lays out the blocks of a {@see PrintDocument} on A4 pages, in the look of the interface:
 * neutral ink, soft panels, the accent kept for the chart, the shares and the brand.
 * A block moves to the next page rather than being cut when it fits on one; every page carries a footer with its
 * number. The printed web page and this PDF say the same things in the same order.
 */
final class PdfLayout
{
    private const LEFT = 48.0;

    private const TOP = 48.0;

    /** Lowest point of the content; the footer sits below. */
    private const BOTTOM = 784.0;

    private const CELL_LINES = 3;

    private const WIDTH = PdfWriter::PAGE_WIDTH - 2 * self::LEFT;

    private const RADIUS = 4.0;

    // The neutral palette of the interface (brand-theme.json).
    private const INK = [0.114, 0.114, 0.122];

    private const DIM = [0.392, 0.392, 0.4];

    private const FAINT = [0.506, 0.506, 0.514];

    private const BORDER = [0.898, 0.898, 0.906];

    private const HAIRLINE = [0.937, 0.937, 0.945];

    private const PANEL = [0.961, 0.961, 0.969];

    private const TONES = ['ok' => [0.102, 0.431, 0.267], 'attention' => [0.541, 0.353, 0.0], 'warning' => [0.541, 0.353, 0.0], 'problem' => [0.706, 0.137, 0.094]];

    private PdfWriter $pdf;

    private float $y = self::TOP;

    /** @var array{0: float, 1: float, 2: float} */
    private array $accent;

    /**
     * @param  array{name: string, accent: string|null, logo: PdfImage|null}  $brand
     * @param  list<array<string, mixed>>  $blocks
     */
    public function __construct(
        private readonly string $title,
        private readonly ?string $subtitle,
        private readonly ?string $siteLine,
        private readonly array $brand,
        private readonly string $footer,
        private readonly array $blocks,
    ) {
        $this->pdf = new PdfWriter($title.($subtitle !== null ? ' — '.$subtitle : ''));
        $this->accent = self::color($brand['accent'] ?? null) ?? [0.0, 0.4, 0.8];
    }

    public function render(): string
    {
        $this->pdf->addPage();
        $this->cover();
        foreach ($this->blocks as $block) {
            match ($block['type']) {
                'text' => $this->text($block['heading'], $block['text']),
                'metrics' => $this->metrics($block['heading'], $block['metrics']),
                'chart' => $this->chart($block['heading'], $block['points'], $block['empty']),
                'table' => $this->table($block['heading'], $block['columns'], $block['rows'], $block['empty']),
                'items' => $this->items($block['heading'], $block['items']),
                'notice' => $this->notice($block['text'], $block['tone']),
                default => null,
            };
        }
        $this->footers();

        return $this->pdf->output();
    }

    /** The brand mark and the site on one line, then the title, as the top bar and heading of the interface. */
    private function cover(): void
    {
        $logo = $this->brand['logo'] ?? null;
        $markHeight = 22.0;
        if ($logo instanceof PdfImage) {
            $scale = min(28 / $logo->height, 150 / $logo->width);
            $markHeight = $logo->height * $scale;
            $this->pdf->image($logo, self::LEFT, $this->y, $logo->width * $scale, $markHeight);
        } else {
            // Without a logo: the initial on a square of the accent, then the name, like the site badge of the interface.
            $name = $this->brand['name'];
            $this->pdf->roundRect(self::LEFT, $this->y, 22, 22, self::RADIUS, $this->accent);
            $initial = PdfFonts::encode(mb_strtoupper(mb_substr($name, 0, 1)));
            $this->pdf->text(self::LEFT + 11 - PdfFonts::width($initial, PdfFonts::BOLD, 11) / 2, $this->y + 15, $initial, PdfFonts::BOLD, 11, [1.0, 1.0, 1.0]);
            $this->pdf->text(self::LEFT + 30, $this->y + 15, PdfFonts::truncate($name, PdfFonts::BOLD, 12, self::WIDTH / 2), PdfFonts::BOLD, 12);
        }
        if ($this->siteLine !== null) {
            $site = PdfFonts::truncate($this->siteLine, PdfFonts::REGULAR, 9, self::WIDTH / 2 - 10);
            $this->pdf->text(self::LEFT + self::WIDTH - PdfFonts::width($site, PdfFonts::REGULAR, 9), $this->y + $markHeight / 2 + 3, $site, PdfFonts::REGULAR, 9, self::DIM);
        }
        $this->y += $markHeight + 36;
        foreach (PdfFonts::wrap($this->title, PdfFonts::BOLD, 26, self::WIDTH) as $line) {
            $this->pdf->text(self::LEFT, $this->y, $line, PdfFonts::BOLD, 26);
            $this->y += 30;
        }
        if ($this->subtitle !== null) {
            $this->pdf->text(self::LEFT, $this->y - 6, PdfFonts::truncate($this->subtitle, PdfFonts::REGULAR, 12, self::WIDTH), PdfFonts::REGULAR, 12, self::DIM);
            $this->y += 14;
        }
        $this->y += 8;
        $this->pdf->line(self::LEFT, $this->y, self::LEFT + self::WIDTH, $this->y, self::BORDER, 0.75);
        $this->y += 26;
    }

    private function headingHeight(?string $heading): float
    {
        return $heading !== null && $heading !== '' ? 20.0 : 0.0;
    }

    private function heading(?string $heading): void
    {
        if ($heading === null || $heading === '') {
            return;
        }
        $this->pdf->text(self::LEFT, $this->y + 9, PdfFonts::truncate($heading, PdfFonts::BOLD, 11, self::WIDTH), PdfFonts::BOLD, 11);
        $this->y += 20;
    }

    /** Moves to a new page when $height does not fit below, unless the page is still empty. */
    private function room(float $height): void
    {
        if ($this->y + $height > self::BOTTOM && $this->y > self::TOP) {
            $this->pdf->addPage();
            $this->y = self::TOP;
        }
    }

    private function gap(): void
    {
        $this->y += 22;
    }

    private function text(?string $heading, string $text): void
    {
        $lines = PdfFonts::wrap($text, PdfFonts::REGULAR, 10, self::WIDTH);
        // A short paragraph stays with its heading; a long one flows from page to page.
        $this->room($this->headingHeight($heading) + min(count($lines), 6) * 15);
        $this->heading($heading);
        foreach ($lines as $line) {
            $this->room(15);
            $this->pdf->text(self::LEFT, $this->y + 10, $line, PdfFonts::REGULAR, 10);
            $this->y += 15;
        }
        $this->gap();
    }

    /** Key figures as the soft panels of the interface: the label, the figure, then the change and its note. */
    private function metrics(?string $heading, array $metrics): void
    {
        $perRow = max(1, min(4, count($metrics)));
        $gap = 8.0;
        $boxWidth = (self::WIDTH - ($perRow - 1) * $gap) / $perRow;
        $boxHeight = 66.0;
        $this->room($this->headingHeight($heading) + $boxHeight);
        $this->heading($heading);
        foreach (array_chunk($metrics, $perRow) as $row) {
            $this->room($boxHeight);
            foreach ($row as $i => $metric) {
                $x = self::LEFT + $i * ($boxWidth + $gap);
                $inner = $boxWidth - 24;
                $this->pdf->roundRect($x, $this->y, $boxWidth, $boxHeight, self::RADIUS, self::PANEL);
                $this->pdf->text($x + 12, $this->y + 18, PdfFonts::truncate((string) $metric['label'], PdfFonts::REGULAR, 8.5, $inner), PdfFonts::REGULAR, 8.5, self::DIM);
                $this->pdf->text($x + 12, $this->y + 40, PdfFonts::truncate((string) $metric['value'], PdfFonts::BOLD, 19, $inner), PdfFonts::BOLD, 19);
                $at = $x + 12;
                $change = $metric['change'] ?? null;
                if ($change !== null) {
                    $label = PdfFonts::encode(($change < 0 ? '−' : ($change > 0 ? '+' : '')).rtrim(rtrim(number_format(abs((float) $change), 1, '.', ''), '0'), '.').' %');
                    $color = $change < 0 ? self::TONES['problem'] : ($change > 0 ? self::TONES['ok'] : self::DIM);
                    $this->pdf->text($at, $this->y + 55, $label, PdfFonts::BOLD, 8, $color);
                    $at += PdfFonts::width($label, PdfFonts::BOLD, 8) + 6;
                }
                if (($metric['note'] ?? '') !== '') {
                    $room = $x + $boxWidth - 12 - $at;
                    if ($room > 20) {
                        $this->pdf->text($at, $this->y + 55, PdfFonts::truncate((string) $metric['note'], PdfFonts::REGULAR, 7.5, $room), PdfFonts::REGULAR, 7.5, self::FAINT);
                    }
                }
            }
            $this->y += $boxHeight + $gap;
        }
        $this->y -= $gap;
        $this->gap();
    }

    /** The line of the interface: a soft area under the accent, two guides, the scale and three dates. */
    private function chart(string $heading, array $points, string $empty): void
    {
        if ($points === []) {
            $this->muted($heading, $empty);

            return;
        }
        $height = 168.0;
        $this->room($this->headingHeight($heading) + $height);
        $this->heading($heading);
        $this->pdf->roundRect(self::LEFT, $this->y, self::WIDTH, $height, self::RADIUS, null, self::BORDER, 0.75);
        $left = self::LEFT + 16;
        $right = self::LEFT + self::WIDTH - 16;
        $top = $this->y + 26;
        $bottom = $this->y + $height - 30;
        $max = max(1.0, max(array_map(fn (array $point): float => (float) $point['value'], $points)));
        $scale = PdfFonts::encode(number_format($max, 0, '.', ' '));
        $this->pdf->text($left, $this->y + 16, $scale, PdfFonts::REGULAR, 7.5, self::FAINT);
        $this->pdf->line($left, $top, $right, $top, self::HAIRLINE, 0.6, true);
        $this->pdf->line($left, ($top + $bottom) / 2, $right, ($top + $bottom) / 2, self::HAIRLINE, 0.6, true);
        $count = count($points);
        $step = $count > 1 ? ($right - $left) / ($count - 1) : 0;
        $coordinates = [];
        foreach (array_values($points) as $i => $point) {
            $coordinates[] = [$count > 1 ? $left + $i * $step : ($left + $right) / 2, $bottom - ((float) $point['value'] / $max) * ($bottom - $top)];
        }
        if ($count > 1) {
            $this->pdf->polygon([[$left, $bottom], ...$coordinates, [$right, $bottom]], self::tint($this->accent, 0.12));
            $this->pdf->polyline($coordinates, $this->accent, 1.6);
        } else {
            $this->pdf->circle($coordinates[0][0], $coordinates[0][1], 3, $this->accent);
        }
        $this->pdf->line($left, $bottom, $right, $bottom, self::BORDER, 0.75);
        // First, middle and last dates, like the axis of the interface.
        $ticks = $count > 2 ? [0, intdiv($count - 1, 2), $count - 1] : array_keys($points);
        foreach ($ticks as $n => $index) {
            $label = PdfFonts::truncate((string) $points[$index]['label'], PdfFonts::REGULAR, 7.5, self::WIDTH / 3 - 10);
            $width = PdfFonts::width($label, PdfFonts::REGULAR, 7.5);
            $x = match (true) {
                $n === 0 => $left,
                $index === $count - 1 => $right - $width,
                default => $coordinates[$index][0] - $width / 2,
            };
            $this->pdf->text($x, $bottom + 16, $label, PdfFonts::REGULAR, 7.5, self::DIM);
        }
        $this->y += $height;
        $this->gap();
    }

    /**
     * Rows separated by hairlines. When every value is a count, each row also shows its share as a soft bar of the
     * accent behind its label, like the breakdowns of the interface.
     *
     * @param  list<string>  $columns
     * @param  list<list<string|int|float|null>>  $rows
     */
    private function table(string $heading, array $columns, array $rows, string $empty): void
    {
        if ($rows === []) {
            $this->muted($heading, $empty);

            return;
        }
        $count = max(1, count($columns));
        $rows = array_map(fn (array $row): array => array_map(fn (mixed $cell): string => $cell === null ? '—' : (string) $cell, array_values($row)), $rows);
        $widths = self::widths($columns, $rows);
        $values = $count === 2 ? array_map(fn (array $row): ?float => self::number($row[1] ?? null), $rows) : [];
        $shares = $values !== [] && ! in_array(null, $values, true) && max($values) > 0 ? $values : [];
        $this->room($this->headingHeight($heading) + 20.0 * (min(count($rows), 3) + 1));
        $this->heading($heading);
        if (implode('', $columns) !== '') {
            $this->row($columns, $widths, PdfFonts::REGULAR, 8, self::DIM, null);
            $this->pdf->line(self::LEFT, $this->y, self::LEFT + self::WIDTH, $this->y, self::BORDER, 0.75);
        }
        foreach ($rows as $i => $row) {
            $share = $shares !== [] ? $shares[$i] / max($shares) : null;
            $this->row($row, $widths, PdfFonts::REGULAR, 9, self::INK, $share);
            if ($i < count($rows) - 1) {
                $this->pdf->line(self::LEFT, $this->y, self::LEFT + self::WIDTH, $this->y, self::HAIRLINE, 0.6);
            }
        }
        $this->gap();
    }

    /**
     * @param  list<string>  $cells
     * @param  list<float>  $widths
     * @param  array{0: float, 1: float, 2: float}  $color
     */
    private function row(array $cells, array $widths, string $font, float $size, array $color, ?float $share): void
    {
        // A long value wraps over at most three lines, the last one shortened: nothing runs into the next column.
        $lines = [];
        foreach ($widths as $i => $width) {
            $wrapped = PdfFonts::wrap($cells[$i] ?? '', $font, $size, $width - 12);
            if (count($wrapped) > self::CELL_LINES) {
                $wrapped = [...array_slice($wrapped, 0, self::CELL_LINES - 1), PdfFonts::clip(implode(' ', array_slice($wrapped, self::CELL_LINES - 1)), $font, $size, $width - 12)];
            }
            $lines[$i] = $wrapped;
        }
        $leading = $size + 2.5;
        $height = max($share === null && $font === PdfFonts::REGULAR && $size < 9 ? 18.0 : 20.0, max(array_map('count', $lines)) * $leading + 8);
        $this->room($height);
        if ($share !== null) {
            $this->pdf->roundRect(self::LEFT, $this->y + 3, max(2.0, ($widths[0] - 8) * $share), $height - 6, 2, self::tint($this->accent, 0.1));
        }
        $x = self::LEFT;
        foreach ($widths as $i => $width) {
            $top = $this->y + ($height - count($lines[$i]) * $leading) / 2 + $size * 0.85;
            foreach ($lines[$i] as $n => $text) {
                $at = $i === 0 ? $x + 6 : $x + $width - 6 - PdfFonts::width($text, $font, $size);
                $this->pdf->text($at, $top + $n * $leading, $text, $font, $size, $color);
            }
            $x += $width;
        }
        $this->y += $height;
    }

    /**
     * The width of each column: counts keep a narrow column on the right, words get the room they need, up to a
     * share of the page, and the first column takes the rest.
     *
     * @param  list<string>  $columns
     * @param  list<list<string>>  $rows
     * @return list<float>
     */
    private static function widths(array $columns, array $rows): array
    {
        $count = max(1, count($columns));
        if ($count === 1) {
            return [self::WIDTH];
        }
        $widths = [0.0];
        for ($i = 1; $i < $count; $i++) {
            $cells = [(string) ($columns[$i] ?? ''), ...array_map(fn (array $row): string => $row[$i] ?? '', $rows)];
            $natural = max(array_map(fn (string $cell): float => PdfFonts::width(PdfFonts::encode($cell), PdfFonts::REGULAR, 9), $cells)) + 14;
            $widths[] = min(max($natural, 60.0), self::WIDTH * 0.55 / ($count - 1));
        }
        $widths[0] = self::WIDTH - array_sum($widths);

        return $widths;
    }

    /** Findings with a dot of their tone, like the status dots of the interface. */
    private function items(?string $heading, array $items): void
    {
        $first = true;
        foreach ($items as $i => $item) {
            $title = PdfFonts::wrap((string) $item['title'], PdfFonts::BOLD, 9.5, self::WIDTH - 18);
            $text = PdfFonts::wrap((string) $item['text'], PdfFonts::REGULAR, 9.5, self::WIDTH - 18);
            $detail = ($item['detail'] ?? '') !== '' ? PdfFonts::wrap((string) $item['detail'], PdfFonts::REGULAR, 8.5, self::WIDTH - 18) : [];
            $height = count($title) * 13 + count($text) * 13 + count($detail) * 12 + 12;
            $this->room(($first ? $this->headingHeight($heading) : 0) + min($height, self::BOTTOM - self::TOP));
            if ($first) {
                $this->heading($heading);
                $first = false;
            }
            $this->pdf->circle(self::LEFT + 3, $this->y + 9.5, 3, $this->tone((string) ($item['tone'] ?? 'info')));
            $y = $this->y + 13;
            foreach ([[$title, PdfFonts::BOLD, 9.5, 13, self::INK], [$text, PdfFonts::REGULAR, 9.5, 13, self::INK], [$detail, PdfFonts::REGULAR, 8.5, 12, self::DIM]] as [$lines, $font, $size, $leading, $color]) {
                foreach ($lines as $line) {
                    $this->pdf->text(self::LEFT + 16, $y, $line, $font, $size, $color);
                    $y += $leading;
                }
            }
            $this->y += $height;
            if ($i < count($items) - 1) {
                $this->pdf->line(self::LEFT + 16, $this->y - 4, self::LEFT + self::WIDTH, $this->y - 4, self::HAIRLINE, 0.6);
                $this->y += 8;
            }
        }
        $this->gap();
    }

    /** A soft panel with the dot of its tone. */
    private function notice(string $text, string $tone): void
    {
        $lines = PdfFonts::wrap($text, PdfFonts::REGULAR, 9.5, self::WIDTH - 40);
        $height = count($lines) * 13 + 18;
        $this->room($height);
        $this->pdf->roundRect(self::LEFT, $this->y, self::WIDTH, $height, self::RADIUS, self::PANEL);
        $this->pdf->circle(self::LEFT + 16, $this->y + 15.5, 3, $this->tone($tone));
        $y = $this->y + 19;
        foreach ($lines as $line) {
            $this->pdf->text(self::LEFT + 28, $y, $line, PdfFonts::REGULAR, 9.5);
            $y += 13;
        }
        $this->y += $height;
        $this->gap();
    }

    private function muted(?string $heading, string $text): void
    {
        $this->room($this->headingHeight($heading) + 16);
        $this->heading($heading);
        $this->pdf->text(self::LEFT, $this->y + 9, PdfFonts::truncate($text, PdfFonts::REGULAR, 9.5, self::WIDTH), PdfFonts::REGULAR, 9.5, self::DIM);
        $this->y += 16;
        $this->gap();
    }

    private function footers(): void
    {
        $total = $this->pdf->pageCount();
        $footer = PdfFonts::wrap($this->footer, PdfFonts::REGULAR, 7.5, self::WIDTH - 70);
        if (count($footer) > 2) {
            $footer = [$footer[0], PdfFonts::clip(implode(' ', array_slice($footer, 1)), PdfFonts::REGULAR, 7.5, self::WIDTH - 70)];
        }
        for ($page = 0; $page < $total; $page++) {
            $this->pdf->usePage($page);
            $this->pdf->line(self::LEFT, self::BOTTOM + 16, self::LEFT + self::WIDTH, self::BOTTOM + 16, self::BORDER, 0.6);
            foreach ($footer as $n => $line) {
                $this->pdf->text(self::LEFT, self::BOTTOM + 30 + $n * 9.5, $line, PdfFonts::REGULAR, 7.5, self::DIM);
            }
            $number = PdfFonts::encode(($page + 1).' / '.$total);
            $this->pdf->text(self::LEFT + self::WIDTH - PdfFonts::width($number, PdfFonts::REGULAR, 7.5), self::BOTTOM + 30, $number, PdfFonts::REGULAR, 7.5, self::DIM);
        }
    }

    /** @return array{0: float, 1: float, 2: float} */
    private function tone(string $tone): array
    {
        return self::TONES[$tone] ?? self::FAINT;
    }

    /**
     * The colour mixed with white, $amount of it kept.
     *
     * @param  array{0: float, 1: float, 2: float}  $color
     * @return array{0: float, 1: float, 2: float}
     */
    private static function tint(array $color, float $amount): array
    {
        return [1 - (1 - $color[0]) * $amount, 1 - (1 - $color[1]) * $amount, 1 - (1 - $color[2]) * $amount];
    }

    /** A count written for people ("1 200", "87") as a number; null for anything else. */
    private static function number(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        $digits = is_string($value) ? preg_replace('/[\s\x{00A0}\x{202F},]/u', '', $value) : null;

        return is_string($digits) && preg_match('/^\d+(\.\d+)?$/D', $digits) ? (float) $digits : null;
    }

    /** @return array{0: float, 1: float, 2: float}|null */
    private static function color(?string $hex): ?array
    {
        if ($hex === null || ! preg_match('/^#([0-9a-fA-F]{2})([0-9a-fA-F]{2})([0-9a-fA-F]{2})$/D', $hex, $parts)) {
            return null;
        }

        return [hexdec($parts[1]) / 255, hexdec($parts[2]) / 255, hexdec($parts[3]) / 255];
    }
}
