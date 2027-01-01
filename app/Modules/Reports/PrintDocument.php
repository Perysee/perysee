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

namespace App\Modules\Reports;

use App\Models\Website;
use App\Modules\ModuleApi;
use App\Modules\ModuleExtensions;
use App\Modules\Reports\Pdf\PdfImage;
use App\Modules\Reports\Pdf\PdfLayout;
use Illuminate\Http\Response;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * A printable A4 document built from plain data: a cover in the brand of the site, then blocks (text, key figures,
 * a line chart, tables, findings, notices). Modules never write markup: the Core escapes every value, so a comment
 * typed by an agency or a page path read from the statistics cannot inject anything.
 *
 * The same document is also a PDF file ({@see pdf()}, {@see pdfResponse()}, {@see pdfAttachment()}), written by the
 * Core without any library or font file (ADR 019): the brand logo when its module gives a raster file, the accent,
 * the blocks in the same order, and the page numbers.
 *
 * Usage: `PrintDocument::make('Monthly report', $site)->subtitle('November 2026')->metrics([...])->response()`.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::PRINT_DOCUMENT_SINCE};
 *      the PDF from {@see ModuleApi::PDF_SINCE}.
 */
final class PrintDocument
{
    /** Rows of a table at most: the document stays a few pages. */
    public const MAX_ROWS = 15;

    /** Points of a chart at most. */
    public const MAX_POINTS = 400;

    private const TONES = ['info', 'ok', 'attention', 'warning', 'problem'];

    private ?string $subtitle = null;

    private ?string $footer = null;

    /** @var array{url: string, label: string}|null */
    private ?array $download = null;

    /** Largest PDF attached to an e-mail, in bytes; a larger one is left out and the e-mail keeps its link. */
    public const MAX_ATTACHMENT_BYTES = 2_097_152;

    /** @var list<array<string, mixed>> the blocks, as data: the HTML page and the PDF are drawn from them */
    private array $blocks = [];

    private function __construct(private readonly string $title, private readonly ?Website $site) {}

    public static function make(string $title, ?Website $site = null): self
    {
        return new self($title, $site);
    }

    public function subtitle(string $subtitle): self
    {
        $this->subtitle = $subtitle;

        return $this;
    }

    public function footer(string $footer): self
    {
        $this->footer = $footer;

        return $this;
    }

    /**
     * A link to the PDF of the document at the top of the web page, hidden when the page is printed and absent from
     * the PDF itself. Only an https address or a path of the instance is kept.
     */
    public function downloadLink(string $url, ?string $label = null): self
    {
        $this->download = (str_starts_with($url, 'https://') || (str_starts_with($url, '/') && ! str_starts_with($url, '//')))
            && ! preg_match('/[\s"<>\\\\]/', $url) ? ['url' => $url, 'label' => $label ?? __('Download the PDF')] : null;

        return $this;
    }

    /** A paragraph; line breaks are kept. */
    public function text(?string $heading, string $text): self
    {
        $this->blocks[] = ['type' => 'text', 'heading' => $heading, 'text' => $text];

        return $this;
    }

    /** @param list<array{label: string, value: string|int|float, change?: float|null, note?: string|null}> $metrics */
    public function metrics(array $metrics, ?string $heading = null): self
    {
        $this->blocks[] = ['type' => 'metrics', 'heading' => $heading, 'metrics' => array_values($metrics)];

        return $this;
    }

    /** @param  list<array<string, mixed>>  $metrics */
    private static function metricsHtml(array $metrics): string
    {
        $cells = '';
        foreach ($metrics as $metric) {
            $change = $metric['change'] ?? null;
            $changeHtml = $change === null ? '' : '<span class="change '.($change < 0 ? 'down' : ($change > 0 ? 'up' : '')).'">'.self::e(($change < 0 ? '−' : ($change > 0 ? '+' : '')).rtrim(rtrim(number_format(abs($change), 1, '.', ''), '0'), '.').' %').'</span>';
            $note = isset($metric['note']) && $metric['note'] !== '' ? '<span class="note">'.self::e($metric['note']).'</span>' : '';
            $trend = $changeHtml.$note !== '' ? '<span class="trend">'.$changeHtml.$note.'</span>' : '';
            $cells .= '<div class="metric"><span class="label">'.self::e($metric['label']).'</span><span class="value">'.self::e($metric['value']).'</span>'.$trend.'</div>';
        }

        return '<div class="metrics">'.$cells.'</div>';
    }

    /** @param list<array{label: string, value: int|float}> $points */
    public function chart(string $heading, array $points): self
    {
        $this->blocks[] = ['type' => 'chart', 'heading' => $heading, 'points' => array_values(array_slice($points, 0, self::MAX_POINTS)), 'empty' => __('Nothing in this period.')];

        return $this;
    }

    /**
     * A table; columns all named '' make a plain list of labels and values, without a header row.
     *
     * @param  list<string>  $columns
     * @param  list<list<string|int|float|null>>  $rows
     */
    public function table(string $heading, array $columns, array $rows, ?string $empty = null): self
    {
        $this->blocks[] = ['type' => 'table', 'heading' => $heading, 'columns' => array_values($columns), 'rows' => array_values(array_map('array_values', array_slice($rows, 0, self::MAX_ROWS))), 'empty' => $empty ?? __('Nothing in this period.')];

        return $this;
    }

    /**
     * @param  list<string>  $columns
     * @param  list<list<string|int|float|null>>  $rows
     */
    private static function tableHtml(array $columns, array $rows, string $empty): string
    {
        if ($rows === []) {
            return '<p class="muted">'.self::e($empty).'</p>';
        }
        $head = implode('', array_map(fn (string $column, int $i): string => '<th'.($i > 0 ? ' class="num"' : '').'>'.self::e($column).'</th>', $columns, array_keys($columns)));
        // A count per row: its share shows as a soft bar behind the label, like the breakdowns of the interface.
        $values = count($columns) === 2 ? array_map(fn (array $row): ?float => self::count($row[1] ?? null), $rows) : [];
        $max = $values !== [] && ! in_array(null, $values, true) ? max($values) : 0.0;
        $body = '';
        foreach ($rows as $r => $row) {
            $body .= '<tr class="row">'.implode('', array_map(function (mixed $cell, int $i) use ($values, $max, $r): string {
                $bar = $i === 0 && $max > 0 ? '<span class="share" style="width:'.round(max(1.0, $values[$r] / $max * 100), 1).'%"></span>' : '';

                return '<td'.($i > 0 ? ' class="num"' : '').'>'.$bar.'<span class="cell">'.self::e($cell ?? '—').'</span></td>';
            }, $row, array_keys($row))).'</tr>';
        }

        // Columns with no name at all: a plain list of label and value, without a header row.
        $thead = implode('', $columns) === '' ? '' : '<thead><tr>'.$head.'</tr></thead>';

        return '<table>'.$thead.'<tbody>'.$body.'</tbody></table>';
    }

    /**
     * A list of findings, each with its tone: ok, attention, problem, warning or info.
     *
     * @param  list<array{title: string, text: string, tone?: string, detail?: string|null}>  $items
     */
    public function items(?string $heading, array $items): self
    {
        $items = array_map(fn (array $item): array => [...$item, 'tone' => in_array($item['tone'] ?? 'info', self::TONES, true) ? ($item['tone'] ?? 'info') : 'info'], array_values($items));
        $this->blocks[] = ['type' => 'items', 'heading' => $heading, 'items' => $items];

        return $this;
    }

    /** @param  list<array<string, mixed>>  $items */
    /** A count written for people ("1 200", "87") as a number; null for anything else. */
    private static function count(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        $digits = is_string($value) ? preg_replace('/[\s\x{00A0}\x{202F},]/u', '', $value) : null;

        return is_string($digits) && preg_match('/^\d+(\.\d+)?$/D', $digits) ? (float) $digits : null;
    }

    private static function itemsHtml(array $items): string
    {
        $html = '';
        foreach ($items as $item) {
            $tone = $item['tone'];
            $detail = isset($item['detail']) && $item['detail'] !== '' ? '<p class="detail">'.self::e($item['detail']).'</p>' : '';
            $html .= '<li class="item tone-'.$tone.'"><span class="dot"></span><div><p class="item-title">'.self::e($item['title']).'</p><p>'.nl2br(self::e($item['text']), false).'</p>'.$detail.'</div></li>';
        }

        return '<ul class="items">'.$html.'</ul>';
    }

    public function notice(string $text, string $tone = 'info'): self
    {
        $this->blocks[] = ['type' => 'notice', 'heading' => null, 'text' => $text, 'tone' => in_array($tone, self::TONES, true) ? $tone : 'info'];

        return $this;
    }

    public function render(): string
    {
        $brand = app(ModuleExtensions::class)->branding($this->site);
        $accent = $brand['accent'] ?? '#0066CC';
        $logo = $brand['logo']
            ? '<img class="logo" src="'.self::e($brand['logo']).'" alt="'.self::e($brand['name']).'">'
            : '<p class="brand"><span class="mark">'.self::e(mb_strtoupper(mb_substr($brand['name'], 0, 1))).'</span>'.self::e($brand['name']).'</p>';
        $site = $this->site ? '<p class="site">'.self::e($this->site->name).' · '.self::e($this->site->domain).'</p>' : '';
        $subtitle = $this->subtitle !== null ? '<p class="subtitle">'.self::e($this->subtitle).'</p>' : '';
        $footer = self::e($this->footer ?? $brand['name']);

        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width">'
            .'<meta name="robots" content="noindex, nofollow"><title>'.self::e($this->title.($this->subtitle ? ' — '.$this->subtitle : '')).'</title>'
            .'<style>'.self::css($accent).'</style></head><body><main>'
            .($this->download !== null ? '<p class="download"><a href="'.self::e($this->download['url']).'">'.self::e($this->download['label']).'</a></p>' : '')
            .'<header class="cover"><div class="bar">'.$logo.$site.'</div><h1>'.self::e($this->title).'</h1>'.$subtitle.'</header>'
            .implode('', array_map(self::blockHtml(...), $this->blocks))
            .'<footer>'.$footer.'</footer></main></body></html>';
    }

    /** The page with headers that run nothing, are not indexed and send no referrer. */
    public function response(int $status = 200): Response
    {
        return response($this->render(), $status)
            ->header('Content-Type', 'text/html; charset=utf-8')
            ->header('Content-Security-Policy', "default-src 'none'; img-src 'self' https: data:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'")
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'private, no-store');
    }

    /** The document as a PDF file. */
    public function pdf(): string
    {
        $brand = app(ModuleExtensions::class)->branding($this->site);
        $logo = app(ModuleExtensions::class)->brandLogoFile($this->site);

        return (new PdfLayout(
            title: $this->title,
            subtitle: $this->subtitle,
            siteLine: $this->site ? $this->site->name.' · '.$this->site->domain : null,
            brand: ['name' => $brand['name'], 'accent' => $brand['accent'], 'logo' => $logo !== null ? PdfImage::fromBytes($logo) : null],
            footer: $this->footer ?? $brand['name'],
            blocks: $this->blocks,
        ))->render();
    }

    /**
     * The PDF, shown by the browser, or downloaded when $download is true. $filename is reduced to letters, digits,
     * dots, dashes and underscores, and ends in .pdf.
     */
    public function pdfResponse(string $filename, bool $download = false, int $status = 200): Response
    {
        return response($this->pdf(), $status)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', ($download ? 'attachment' : 'inline').'; filename="'.self::filename($filename).'"')
            ->header('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * The PDF as an attachment of a queued e-mail, for the attachments() method of its Mailable: it is drawn when the
     * e-mail leaves, never stored in the queue (ADR 016, as amended). Null when the drawing fails or the file is
     * larger than {@see MAX_ATTACHMENT_BYTES}: the e-mail then leaves without it, and the failure is logged.
     */
    public function pdfAttachment(string $filename): ?Attachment
    {
        try {
            $pdf = $this->pdf();
        } catch (Throwable $exception) {
            Log::warning('A PDF attachment could not be drawn; the e-mail leaves without it.', ['exception' => $exception]);

            return null;
        }
        if (strlen($pdf) > self::MAX_ATTACHMENT_BYTES) {
            Log::warning('A PDF attachment is too large; the e-mail leaves without it.', ['bytes' => strlen($pdf)]);

            return null;
        }

        return Attachment::fromData(fn (): string => $pdf, self::filename($filename))->withMime('application/pdf');
    }

    private static function filename(string $filename): string
    {
        $name = preg_replace('/\.pdf$/i', '', $filename) ?? '';
        $name = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', Str::ascii($name)), '-.');

        return mb_substr($name !== '' ? $name : 'document', 0, 100).'.pdf';
    }

    /** @param  array<string, mixed>  $block */
    private static function blockHtml(array $block): string
    {
        $html = match ($block['type']) {
            'text' => '<p class="text">'.nl2br(self::e($block['text']), false).'</p>',
            'metrics' => self::metricsHtml($block['metrics']),
            'chart' => self::svg($block['points']),
            'table' => self::tableHtml($block['columns'], $block['rows'], $block['empty']),
            'items' => self::itemsHtml($block['items']),
            'notice' => '<p class="notice tone-'.$block['tone'].'"><span class="dot"></span><span>'.nl2br(self::e($block['text']), false).'</span></p>',
        };
        $heading = $block['heading'];

        return '<section class="block">'.($heading !== null && $heading !== '' ? '<h2>'.self::e($heading).'</h2>' : '').$html.'</section>';
    }

    /** @param list<array{label: string, value: int|float}> $points */
    private static function svg(array $points): string
    {
        $width = 700;
        $height = 180;
        $pad = 24;
        if ($points === []) {
            return '<p class="muted">'.self::e(__('Nothing in this period.')).'</p>';
        }
        $max = max(1, max(array_map(fn (array $point): float => (float) $point['value'], $points)));
        $count = count($points);
        $step = $count > 1 ? ($width - 2 * $pad) / ($count - 1) : 0;
        $coordinates = [];
        foreach (array_values($points) as $i => $point) {
            $x = $pad + $i * $step;
            $y = $height - $pad - ((float) $point['value'] / $max) * ($height - 2 * $pad);
            $coordinates[] = round($x, 1).','.round($y, 1);
        }
        $first = self::e($points[0]['label']);
        $last = self::e($points[$count - 1]['label']);
        $top = self::e(number_format($max, 0, '.', ' '));

        return '<svg class="chart" viewBox="0 0 '.$width.' '.$height.'" role="img" aria-label="'.self::e(__('Line chart')).'" xmlns="http://www.w3.org/2000/svg">'
            .'<line x1="'.$pad.'" y1="'.($height - $pad).'" x2="'.($width - $pad).'" y2="'.($height - $pad).'" class="axis"/>'
            .'<line x1="'.$pad.'" y1="'.$pad.'" x2="'.($width - $pad).'" y2="'.$pad.'" class="grid"/>'
            .($count > 1 ? '<polygon points="'.$pad.','.($height - $pad).' '.implode(' ', $coordinates).' '.($width - $pad).','.($height - $pad).'" class="area"/>' : '')
            .'<polyline points="'.implode(' ', $coordinates).'" class="line"/>'
            .'<text x="'.$pad.'" y="'.($height - 6).'" class="tick">'.$first.'</text>'
            .'<text x="'.($width - $pad).'" y="'.($height - 6).'" class="tick end">'.$last.'</text>'
            .'<text x="'.$pad.'" y="'.($pad - 8).'" class="tick">'.$top.'</text></svg>';
    }

    /** The look of the interface: neutral ink, soft panels, the accent for the chart, the shares and the brand. */
    private static function css(string $accent): string
    {
        return '@page{size:A4;margin:16mm 16mm}*{box-sizing:border-box}'
            .'body{margin:0;font:14px/1.5 "Rethink Sans",system-ui,-apple-system,"Segoe UI",Helvetica,Arial,sans-serif;color:#1d1d1f;background:#f2f2f4;-webkit-font-smoothing:antialiased}'
            .'main{max-width:210mm;margin:24px auto;background:#fff;padding:16mm;border-radius:10px}p{margin:0}'
            .'.cover{border-bottom:1px solid #e5e5e7;padding-bottom:20px;margin-bottom:28px}.bar{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:36px}'
            .'.logo{max-height:36px;max-width:200px;display:block}.brand{display:flex;align-items:center;gap:10px;font-weight:600;font-size:16px}'
            .'.mark{display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:6px;background:'.$accent.';color:#fff;font-size:14px;font-weight:700}'
            .'.site{color:#646466;font-size:12px;text-align:right}h1{font-size:34px;line-height:1.15;margin:0 0 6px;letter-spacing:-.02em}.subtitle{font-size:16px;color:#646466}'
            .'h2{font-size:15px;font-weight:600;margin:0 0 12px}.block{margin:0 0 30px;break-inside:avoid;page-break-inside:avoid}.text{white-space:normal}'
            .'.metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px}.metric{background:#f5f5f7;border-radius:6px;padding:14px 16px;display:flex;flex-direction:column;gap:2px}'
            .'.metric .label{font-size:12px;color:#646466}.metric .value{font-size:26px;font-weight:700;letter-spacing:-.01em;font-variant-numeric:tabular-nums}'
            .'.trend{display:flex;flex-wrap:wrap;gap:6px;align-items:baseline;font-size:11px}.change{font-weight:600;color:#646466}.change.up{color:#1a6e44}.change.down{color:#b42318}.note{color:#818183}'
            .'.chart{width:100%;height:auto;border:1px solid #e5e5e7;border-radius:6px}.chart .line{fill:none;stroke:'.$accent.';stroke-width:2;stroke-linejoin:round;stroke-linecap:round}.chart .area{fill:'.$accent.';fill-opacity:.12;stroke:none}'
            .'.chart .axis{stroke:#e5e5e7}.chart .grid{stroke:#efeff1;stroke-dasharray:4 4}.chart .tick{font-size:10px;fill:#646466}.chart .end{text-anchor:end}'
            .'table{width:100%;border-collapse:collapse;font-size:13px}th,td{text-align:left;padding:6px 8px;border-bottom:1px solid #efeff1;word-break:break-word;position:relative}'
            .'th{font-size:11px;color:#646466;font-weight:500;border-bottom-color:#e5e5e7}tbody tr:last-child td{border-bottom:0}.num{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}'
            .'.share{position:absolute;left:0;top:3px;bottom:3px;border-radius:3px;background:'.$accent.';opacity:.1}.cell{position:relative}'
            .'.items{list-style:none;margin:0;padding:0}.item{display:flex;gap:10px;padding:8px 0;border-bottom:1px solid #efeff1;break-inside:avoid}.item:last-child{border-bottom:0}.item-title{font-weight:600}.detail{font-size:12px;color:#646466}'
            .'.dot{flex:none;width:7px;height:7px;border-radius:50%;margin-top:7px;background:#818183}'
            .'.tone-ok .dot{background:#1a6e44}.tone-attention .dot,.tone-warning .dot{background:#8a5a00}.tone-problem .dot{background:#b42318}'
            .'.notice{display:flex;gap:10px;background:#f5f5f7;border-radius:6px;padding:12px 16px;font-size:13px}'
            .'footer{border-top:1px solid #e5e5e7;padding-top:10px;margin-top:28px;font-size:11px;color:#646466}.muted{color:#646466}'
            .'.download{margin:0 0 16px;text-align:right;font-size:13px}.download a{display:inline-block;padding:7px 14px;border-radius:6px;background:'.$accent.';color:#fff;text-decoration:none;font-weight:600}'
            .'@media print{body{background:#fff}main{max-width:none;margin:0;padding:0;border-radius:0}a{color:inherit;text-decoration:none}.download{display:none}}';
    }

    private static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
