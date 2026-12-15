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
 * Lays out the blocks of a {@see PrintDocument} on A4 pages: the cover in the brand of the site,
 * then each block, a block moved to the next page rather than cut when it fits on one, and a footer with the page
 * number on every page. The printed page of the browser and this PDF say the same things in the same order.
 */
final class PdfLayout
{
    private const LEFT = 42.0;

    private const TOP = 46.0;

    /** Lowest point of the content; the footer sits below. */
    private const BOTTOM = 790.0;

    private const WIDTH = PdfWriter::PAGE_WIDTH - 2 * self::LEFT;

    private const INK = [0.114, 0.129, 0.157];

    private const MUTED = [0.392, 0.42, 0.459];

    private const BORDER = [0.89, 0.898, 0.91];

    private const RULE = [0.925, 0.933, 0.945];

    private const AXIS = [0.788, 0.804, 0.827];

    private const TONES = ['ok' => [0.122, 0.478, 0.227], 'attention' => [0.718, 0.475, 0.122], 'warning' => [0.718, 0.475, 0.122], 'problem' => [0.706, 0.137, 0.094]];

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

    private function cover(): void
    {
        $logo = $this->brand['logo'] ?? null;
        if ($logo instanceof PdfImage) {
            $scale = min(36 / $logo->height, 170 / $logo->width);
            $this->pdf->image($logo, self::LEFT, $this->y, $logo->width * $scale, $logo->height * $scale);
            $this->y += $logo->height * $scale + 14;
        } else {
            $this->pdf->text(self::LEFT, $this->y + 13, PdfFonts::truncate($this->brand['name'], PdfFonts::BOLD, 14, self::WIDTH), PdfFonts::BOLD, 14, $this->accent);
            $this->y += 26;
        }
        foreach (PdfFonts::wrap($this->title, PdfFonts::BOLD, 22, self::WIDTH) as $line) {
            $this->pdf->text(self::LEFT, $this->y + 20, $line, PdfFonts::BOLD, 22);
            $this->y += 27;
        }
        if ($this->subtitle !== null) {
            $this->pdf->text(self::LEFT, $this->y + 12, PdfFonts::truncate($this->subtitle, PdfFonts::REGULAR, 13, self::WIDTH), PdfFonts::REGULAR, 13);
            $this->y += 18;
        }
        if ($this->siteLine !== null) {
            $this->pdf->text(self::LEFT, $this->y + 10, PdfFonts::truncate($this->siteLine, PdfFonts::REGULAR, 10, self::WIDTH), PdfFonts::REGULAR, 10, self::MUTED);
            $this->y += 16;
        }
        $this->y += 6;
        $this->pdf->rect(self::LEFT, $this->y, self::WIDTH, 2.2, $this->accent);
        $this->y += 22;
    }

    private function heading(?string $heading): float
    {
        return $heading !== null && $heading !== '' ? 22.0 : 0.0;
    }

    private function writeHeading(?string $heading): void
    {
        if ($heading === null || $heading === '') {
            return;
        }
        $this->pdf->text(self::LEFT, $this->y + 11, PdfFonts::truncate($heading, PdfFonts::BOLD, 12.5, self::WIDTH), PdfFonts::BOLD, 12.5, $this->accent);
        $this->y += 22;
    }

    /** Moves to a new page when $height does not fit below, unless the page is still empty. */
    private function room(float $height): void
    {
        if ($this->y + $height > self::BOTTOM && $this->y > self::TOP) {
            $this->pdf->addPage();
            $this->y = self::TOP;
        }
    }

    private function text(?string $heading, string $text): void
    {
        $lines = PdfFonts::wrap($text, PdfFonts::REGULAR, 10.5, self::WIDTH);
        // A short paragraph stays with its heading; a long one flows from page to page.
        $this->room($this->heading($heading) + min(count($lines), 6) * 15);
        $this->writeHeading($heading);
        foreach ($lines as $line) {
            $this->room(15);
            $this->pdf->text(self::LEFT, $this->y + 11, $line, PdfFonts::REGULAR, 10.5);
            $this->y += 15;
        }
        $this->y += 16;
    }

    /** @param  list<array<string, mixed>>  $metrics */
    private function metrics(?string $heading, array $metrics): void
    {
        $perRow = max(1, min(4, count($metrics)));
        $gap = 8;
        $boxWidth = (self::WIDTH - ($perRow - 1) * $gap) / $perRow;
        $hasNote = (bool) array_filter($metrics, fn (array $metric): bool => ($metric['note'] ?? '') !== '');
        $boxHeight = $hasNote ? 66.0 : 56.0;
        $rows = array_chunk($metrics, $perRow);
        $this->room($this->heading($heading) + $boxHeight);
        $this->writeHeading($heading);
        foreach ($rows as $row) {
            $this->room($boxHeight);
            foreach ($row as $i => $metric) {
                $x = self::LEFT + $i * ($boxWidth + $gap);
                $inner = $boxWidth - 20;
                $this->pdf->rect($x, $this->y, $boxWidth, $boxHeight, null, self::BORDER);
                $this->pdf->text($x + 10, $this->y + 16, PdfFonts::truncate((string) $metric['label'], PdfFonts::REGULAR, 8.5, $inner), PdfFonts::REGULAR, 8.5, self::MUTED);
                $this->pdf->text($x + 10, $this->y + 35, PdfFonts::truncate((string) $metric['value'], PdfFonts::BOLD, 16, $inner), PdfFonts::BOLD, 16);
                $change = $metric['change'] ?? null;
                if ($change !== null) {
                    $label = ($change < 0 ? '−' : ($change > 0 ? '+' : '')).rtrim(rtrim(number_format(abs((float) $change), 1, '.', ''), '0'), '.').' %';
                    $color = $change < 0 ? self::TONES['problem'] : ($change > 0 ? self::TONES['ok'] : self::MUTED);
                    $this->pdf->text($x + 10, $this->y + 48, PdfFonts::encode($label), PdfFonts::BOLD, 8.5, $color);
                }
                if (($metric['note'] ?? '') !== '') {
                    $this->pdf->text($x + 10, $this->y + 59, PdfFonts::truncate((string) $metric['note'], PdfFonts::REGULAR, 7.5, $inner), PdfFonts::REGULAR, 7.5, self::MUTED);
                }
            }
            $this->y += $boxHeight + $gap;
        }
        $this->y += 14;
    }

    /** @param  list<array{label: string, value: int|float}>  $points */
    private function chart(string $heading, array $points, string $empty): void
    {
        if ($points === []) {
            $this->muted($heading, $empty);

            return;
        }
        $height = 150.0;
        $pad = 14.0;
        $this->room($this->heading($heading) + $height + 6);
        $this->writeHeading($heading);
        $top = $this->y + $pad;
        $bottom = $this->y + $height - $pad;
        $left = self::LEFT + 4;
        $right = self::LEFT + self::WIDTH - 4;
        $max = max(1.0, max(array_map(fn (array $point): float => (float) $point['value'], $points)));
        $this->pdf->line($left, $top, $right, $top, self::RULE, 0.6, true);
        $this->pdf->line($left, $bottom, $right, $bottom, self::AXIS, 0.75);
        $count = count($points);
        $step = $count > 1 ? ($right - $left) / ($count - 1) : 0;
        $coordinates = [];
        foreach (array_values($points) as $i => $point) {
            $coordinates[] = [$left + $i * $step, $bottom - ((float) $point['value'] / $max) * ($bottom - $top)];
        }
        if ($count === 1) {
            $this->pdf->rect($coordinates[0][0] - 2, $coordinates[0][1] - 2, 4, 4, $this->accent);
        }
        $this->pdf->polyline($coordinates, $this->accent, 1.8);
        $this->pdf->text($left, $top - 4, PdfFonts::encode(number_format($max, 0, '.', ' ')), PdfFonts::REGULAR, 8, self::MUTED);
        $first = PdfFonts::truncate((string) $points[0]['label'], PdfFonts::REGULAR, 8, self::WIDTH / 2 - 10);
        $last = PdfFonts::truncate((string) $points[$count - 1]['label'], PdfFonts::REGULAR, 8, self::WIDTH / 2 - 10);
        $this->pdf->text($left, $bottom + 11, $first, PdfFonts::REGULAR, 8, self::MUTED);
        if ($count > 1) {
            $this->pdf->text($right - PdfFonts::width($last, PdfFonts::REGULAR, 8), $bottom + 11, $last, PdfFonts::REGULAR, 8, self::MUTED);
        }
        $this->y += $height + 18;
    }

    /**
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
        $widths = $count === 1 ? [self::WIDTH] : [self::WIDTH * 0.5, ...array_fill(0, $count - 1, self::WIDTH * 0.5 / ($count - 1))];
        $rowHeight = 17.0;
        $this->room($this->heading($heading) + $rowHeight * (count($rows) + 1));
        $this->writeHeading($heading);
        $this->row($columns, $widths, PdfFonts::BOLD, 8.5, self::MUTED);
        foreach ($rows as $row) {
            $this->room($rowHeight);
            $this->row(array_map(fn (mixed $cell): string => $cell === null ? '—' : (string) $cell, array_values($row)), $widths, PdfFonts::REGULAR, 9, self::INK);
        }
        $this->y += 16;
    }

    /**
     * @param  list<string>  $cells
     * @param  list<float>  $widths
     * @param  array{0: float, 1: float, 2: float}  $color
     */
    private function row(array $cells, array $widths, string $font, float $size, array $color): void
    {
        $x = self::LEFT;
        foreach ($widths as $i => $width) {
            $text = PdfFonts::truncate($cells[$i] ?? '', $font, $size, $width - 8);
            $at = $i === 0 ? $x + 2 : $x + $width - 2 - PdfFonts::width($text, $font, $size);
            $this->pdf->text($at, $this->y + 11.5, $text, $font, $size, $color);
            $x += $width;
        }
        $this->pdf->line(self::LEFT, $this->y + 17, self::LEFT + self::WIDTH, $this->y + 17, self::RULE, 0.6);
        $this->y += 17;
    }

    /** @param  list<array<string, mixed>>  $items */
    private function items(?string $heading, array $items): void
    {
        $first = true;
        foreach ($items as $item) {
            $title = PdfFonts::wrap((string) $item['title'], PdfFonts::BOLD, 10, self::WIDTH - 16);
            $text = PdfFonts::wrap((string) $item['text'], PdfFonts::REGULAR, 9.5, self::WIDTH - 16);
            $detail = ($item['detail'] ?? '') !== '' ? PdfFonts::wrap((string) $item['detail'], PdfFonts::REGULAR, 8.5, self::WIDTH - 16) : [];
            $height = count($title) * 13 + count($text) * 12.5 + count($detail) * 11.5 + 10;
            $this->room(($first ? $this->heading($heading) : 0) + min($height, self::BOTTOM - self::TOP));
            if ($first) {
                $this->writeHeading($heading);
                $first = false;
            }
            $this->pdf->rect(self::LEFT, $this->y, 3, $height - 4, $this->tone((string) ($item['tone'] ?? 'info')));
            $y = $this->y + 10;
            foreach ([[$title, PdfFonts::BOLD, 10, 13, self::INK], [$text, PdfFonts::REGULAR, 9.5, 12.5, self::INK], [$detail, PdfFonts::REGULAR, 8.5, 11.5, self::MUTED]] as [$lines, $font, $size, $leading, $color]) {
                foreach ($lines as $line) {
                    $this->pdf->text(self::LEFT + 12, $y, $line, $font, $size, $color);
                    $y += $leading;
                }
            }
            $this->y += $height + 4;
        }
        $this->y += 12;
    }

    private function notice(string $text, string $tone): void
    {
        $lines = PdfFonts::wrap($text, PdfFonts::REGULAR, 9.5, self::WIDTH - 24);
        $height = count($lines) * 12.5 + 14;
        $this->room($height);
        $this->pdf->rect(self::LEFT, $this->y, self::WIDTH, $height, null, self::BORDER);
        $this->pdf->rect(self::LEFT, $this->y, 3, $height, $this->tone($tone));
        $y = $this->y + 16;
        foreach ($lines as $line) {
            $this->pdf->text(self::LEFT + 14, $y, $line, PdfFonts::REGULAR, 9.5);
            $y += 12.5;
        }
        $this->y += $height + 20;
    }

    private function muted(?string $heading, string $text): void
    {
        $this->room($this->heading($heading) + 18);
        $this->writeHeading($heading);
        $this->pdf->text(self::LEFT, $this->y + 10, PdfFonts::truncate($text, PdfFonts::REGULAR, 10, self::WIDTH), PdfFonts::REGULAR, 10, self::MUTED);
        $this->y += 30;
    }

    private function footers(): void
    {
        $total = $this->pdf->pageCount();
        $footer = PdfFonts::truncate($this->footer, PdfFonts::REGULAR, 8, self::WIDTH - 60);
        for ($page = 0; $page < $total; $page++) {
            $this->pdf->usePage($page);
            $this->pdf->line(self::LEFT, self::BOTTOM + 12, self::LEFT + self::WIDTH, self::BOTTOM + 12, self::BORDER, 0.6);
            $this->pdf->text(self::LEFT, self::BOTTOM + 26, $footer, PdfFonts::REGULAR, 8, self::MUTED);
            $number = PdfFonts::encode(($page + 1).' / '.$total);
            $this->pdf->text(self::LEFT + self::WIDTH - PdfFonts::width($number, PdfFonts::REGULAR, 8), self::BOTTOM + 26, $number, PdfFonts::REGULAR, 8, self::MUTED);
        }
    }

    /** @return array{0: float, 1: float, 2: float} */
    private function tone(string $tone): array
    {
        return self::TONES[$tone] ?? $this->accent;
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
