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
 * A minimal PDF 1.4 writer: A4 pages, text in the two standard Helvetica fonts, lines, rectangles, polylines and raster
 * images. Coordinates are in points from the top left corner of the page (the writer flips them for PDF). It needs
 * no library and no font file, so it runs on any shared host.
 */
final class PdfWriter
{
    public const PAGE_WIDTH = 595.28;

    public const PAGE_HEIGHT = 841.89;

    /** @var list<string> content stream of each page */
    private array $pages = [];

    /** @var list<PdfImage> */
    private array $images = [];

    private int $current = -1;

    public function __construct(private readonly string $title = '') {}

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->current = count($this->pages) - 1;
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    /** Writes on an existing page, such as the footers once every page exists. */
    public function usePage(int $index): void
    {
        $this->current = $index;
    }

    /**
     * Text already encoded by {@see PdfFonts::encode()}, its baseline at $y.
     *
     * @param  array{0: float, 1: float, 2: float}  $color  RGB from 0 to 1
     */
    public function text(float $x, float $y, string $bytes, string $font, float $size, array $color = [0.11, 0.13, 0.16]): void
    {
        if ($bytes === '') {
            return;
        }
        $this->write(sprintf('BT %s rg /%s %s Tf %s %s Td (%s) Tj ET', self::rgb($color), $font === PdfFonts::BOLD ? PdfFonts::BOLD : PdfFonts::REGULAR, self::n($size), self::n($x), self::n(self::PAGE_HEIGHT - $y), self::escape($bytes)));
    }

    /** @param  array{0: float, 1: float, 2: float}  $color */
    public function line(float $x1, float $y1, float $x2, float $y2, array $color, float $width = 0.75, bool $dashed = false): void
    {
        $this->write(sprintf('q %s RG %s w %s %s %s m %s %s l S Q', self::rgb($color), self::n($width), $dashed ? '[3 3] 0 d' : '[] 0 d', self::n($x1), self::n(self::PAGE_HEIGHT - $y1), self::n($x2), self::n(self::PAGE_HEIGHT - $y2)));
    }

    /**
     * @param  array{0: float, 1: float, 2: float}|null  $fill
     * @param  array{0: float, 1: float, 2: float}|null  $stroke
     */
    public function rect(float $x, float $y, float $width, float $height, ?array $fill, ?array $stroke = null, float $lineWidth = 0.75): void
    {
        if ($fill === null && $stroke === null) {
            return;
        }
        $operator = $fill !== null && $stroke !== null ? 'B' : ($fill !== null ? 'f' : 'S');
        $this->write(sprintf('q %s%s%s w %s %s %s %s re %s Q', $fill !== null ? self::rgb($fill).' rg ' : '', $stroke !== null ? self::rgb($stroke).' RG ' : '', self::n($lineWidth), self::n($x), self::n(self::PAGE_HEIGHT - $y - $height), self::n($width), self::n($height), $operator));
    }

    /**
     * A rectangle with rounded corners, like the panels of the interface.
     *
     * @param  array{0: float, 1: float, 2: float}|null  $fill
     * @param  array{0: float, 1: float, 2: float}|null  $stroke
     */
    public function roundRect(float $x, float $y, float $width, float $height, float $radius, ?array $fill, ?array $stroke = null, float $lineWidth = 0.75): void
    {
        if ($fill === null && $stroke === null) {
            return;
        }
        $r = max(0.0, min($radius, $width / 2, $height / 2));
        $k = 0.5523 * $r;
        $top = self::PAGE_HEIGHT - $y;
        $bottom = $top - $height;
        $right = $x + $width;
        $path = sprintf(
            '%1$s %2$s m %3$s %2$s l %4$s %2$s %5$s %6$s %5$s %7$s c %5$s %8$s l %5$s %9$s %4$s %10$s %3$s %10$s c %1$s %10$s l %11$s %10$s %12$s %9$s %12$s %8$s c %12$s %7$s l %12$s %6$s %11$s %2$s %1$s %2$s c h',
            self::n($x + $r), self::n($top), self::n($right - $r), self::n($right - $r + $k), self::n($right), self::n($top - $r + $k), self::n($top - $r),
            self::n($bottom + $r), self::n($bottom + $r - $k), self::n($bottom), self::n($x + $r - $k), self::n($x),
        );
        $operator = $fill !== null && $stroke !== null ? 'B' : ($fill !== null ? 'f' : 'S');
        $this->write(sprintf('q %s%s%s w %s %s Q', $fill !== null ? self::rgb($fill).' rg ' : '', $stroke !== null ? self::rgb($stroke).' RG ' : '', self::n($lineWidth), $path, $operator));
    }

    /** @param  array{0: float, 1: float, 2: float}  $fill */
    public function circle(float $cx, float $cy, float $radius, array $fill): void
    {
        $this->roundRect($cx - $radius, $cy - $radius, 2 * $radius, 2 * $radius, $radius, $fill);
    }

    /**
     * A filled shape, such as the area under a line.
     *
     * @param  list<array{0: float, 1: float}>  $points
     * @param  array{0: float, 1: float, 2: float}  $fill
     */
    public function polygon(array $points, array $fill): void
    {
        if (count($points) < 3) {
            return;
        }
        $path = '';
        foreach ($points as $i => [$x, $y]) {
            $path .= self::n($x).' '.self::n(self::PAGE_HEIGHT - $y).($i === 0 ? ' m ' : ' l ');
        }
        $this->write(sprintf('q %s rg %sh f Q', self::rgb($fill), $path));
    }

    /**
     * @param  list<array{0: float, 1: float}>  $points
     * @param  array{0: float, 1: float, 2: float}  $color
     */
    public function polyline(array $points, array $color, float $width = 1.5): void
    {
        if (count($points) < 2) {
            return;
        }
        $path = '';
        foreach ($points as $i => [$x, $y]) {
            $path .= self::n($x).' '.self::n(self::PAGE_HEIGHT - $y).($i === 0 ? ' m ' : ' l ');
        }
        $this->write(sprintf('q %s RG %s w 1 j 1 J %sS Q', self::rgb($color), self::n($width), $path));
    }

    /** Draws an image in the box whose top left corner is ($x, $y). */
    public function image(PdfImage $image, float $x, float $y, float $width, float $height): void
    {
        $this->images[] = $image;
        $name = 'Im'.count($this->images);
        $this->write(sprintf('q %s 0 0 %s %s %s cm /%s Do Q', self::n($width), self::n($height), self::n($x), self::n(self::PAGE_HEIGHT - $y - $height), $name));
    }

    /** The whole file. */
    public function output(): string
    {
        if ($this->pages === []) {
            $this->addPage();
        }
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects[5] = '<< /Producer (Perysee)'.($this->title !== '' ? ' /Title '.self::textString($this->title) : '').' >>';
        $next = 6;
        $xObjects = '';
        foreach ($this->images as $i => $image) {
            $mask = '';
            if ($image->alpha !== null) {
                $objects[$next] = self::stream(sprintf('/Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceGray /BitsPerComponent 8', $image->width, $image->height), $image->alpha);
                $mask = ' /SMask '.$next.' 0 R';
                $next++;
            }
            $objects[$next] = self::stream(sprintf('/Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8%s', $image->width, $image->height, $mask), $image->rgb);
            $xObjects .= ' /Im'.($i + 1).' '.$next.' 0 R';
            $next++;
        }
        $resources = '<< /Font << /F1 3 0 R /F2 4 0 R >>'.($xObjects !== '' ? ' /XObject <<'.$xObjects.' >>' : '').' >>';
        $kids = [];
        foreach ($this->pages as $content) {
            $objects[$next] = self::stream('', $content);
            $objects[$next + 1] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources %s /Contents %d 0 R >>', self::n(self::PAGE_WIDTH), self::n(self::PAGE_HEIGHT), $resources, $next);
            $kids[] = ($next + 1).' 0 R';
            $next += 2;
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= $number." 0 obj\n".$body."\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref'."\n".'0 '.($next)."\n".'0000000000 65535 f '."\n";
        for ($number = 1; $number < $next; $number++) {
            $pdf .= sprintf('%010d 00000 n ', $offsets[$number])."\n";
        }

        return $pdf.'trailer'."\n".'<< /Size '.$next.' /Root 1 0 R /Info 5 0 R >>'."\n".'startxref'."\n".$xref."\n".'%%EOF'."\n";
    }

    private function write(string $operators): void
    {
        if ($this->current < 0) {
            $this->addPage();
        }
        $this->pages[$this->current] .= $operators."\n";
    }

    /** A compressed stream object. */
    private static function stream(string $dictionary, string $data): string
    {
        $compressed = gzcompress($data, 6);

        return '<< '.($dictionary !== '' ? $dictionary.' ' : '').'/Filter /FlateDecode /Length '.strlen($compressed).' >>'."\nstream\n".$compressed."\nendstream";
    }

    /** A text string of the document information: UTF-16 with its byte order mark, so any title shows. */
    private static function textString(string $text): string
    {
        $text = mb_substr(preg_replace('/[\p{Cc}]/u', '', mb_scrub($text, 'UTF-8')) ?? '', 0, 200);

        return '<FEFF'.strtoupper(bin2hex(mb_convert_encoding($text, 'UTF-16BE', 'UTF-8'))).'>';
    }

    private static function escape(string $bytes): string
    {
        return strtr($bytes, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '\\r', "\n" => '\\n']);
    }

    /** @param  array{0: float, 1: float, 2: float}  $color */
    private static function rgb(array $color): string
    {
        return self::n($color[0]).' '.self::n($color[1]).' '.self::n($color[2]);
    }

    /** A number as PDF writes it: no exponent, at most 3 decimals. */
    private static function n(float|int $value): string
    {
        $formatted = rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');

        return $formatted === '-0' || $formatted === '' ? '0' : $formatted;
    }
}
