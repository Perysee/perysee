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
use Illuminate\Http\Response;

/**
 * A printable A4 document built from plain data: a cover in the brand of the site, then blocks (text, key figures,
 * a line chart, tables, findings, notices). Modules never write markup: the Core escapes every value, so a comment
 * typed by an agency or a page path read from the statistics cannot inject anything. "Save as PDF" in the browser
 * turns it into a PDF (no PDF library in the Core, ADR 017).
 *
 * Usage: `PrintDocument::make('Monthly report', $site)->subtitle('November 2026')->metrics([...])->response()`.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::PRINT_DOCUMENT_SINCE}.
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

    /** @var list<string> rendered and escaped blocks */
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

    /** A paragraph; line breaks are kept. */
    public function text(?string $heading, string $text): self
    {
        return $this->block($heading, '<p class="text">'.nl2br(self::e($text), false).'</p>');
    }

    /** @param list<array{label: string, value: string|int|float, change?: float|null, note?: string|null}> $metrics */
    public function metrics(array $metrics, ?string $heading = null): self
    {
        $cells = '';
        foreach ($metrics as $metric) {
            $change = $metric['change'] ?? null;
            $changeHtml = $change === null ? '' : '<span class="change '.($change < 0 ? 'down' : ($change > 0 ? 'up' : '')).'">'.self::e(($change < 0 ? '−' : ($change > 0 ? '+' : '')).rtrim(rtrim(number_format(abs($change), 1, '.', ''), '0'), '.').' %').'</span>';
            $note = isset($metric['note']) && $metric['note'] !== '' ? '<span class="note">'.self::e($metric['note']).'</span>' : '';
            $cells .= '<div class="metric"><span class="label">'.self::e($metric['label']).'</span><span class="value">'.self::e($metric['value']).'</span>'.$changeHtml.$note.'</div>';
        }

        return $this->block($heading, '<div class="metrics">'.$cells.'</div>');
    }

    /** @param list<array{label: string, value: int|float}> $points */
    public function chart(string $heading, array $points): self
    {
        return $this->block($heading, self::svg(array_slice($points, 0, self::MAX_POINTS)));
    }

    /**
     * @param  list<string>  $columns
     * @param  list<list<string|int|float|null>>  $rows
     */
    public function table(string $heading, array $columns, array $rows, ?string $empty = null): self
    {
        if ($rows === []) {
            return $this->block($heading, '<p class="muted">'.self::e($empty ?? __('Nothing in this period.')).'</p>');
        }
        $head = implode('', array_map(fn (string $column, int $i): string => '<th'.($i > 0 ? ' class="num"' : '').'>'.self::e($column).'</th>', $columns, array_keys($columns)));
        $body = '';
        foreach (array_slice($rows, 0, self::MAX_ROWS) as $row) {
            $body .= '<tr class="row">'.implode('', array_map(fn (mixed $cell, int $i): string => '<td'.($i > 0 ? ' class="num"' : '').'>'.self::e($cell ?? '—').'</td>', $row, array_keys($row))).'</tr>';
        }

        return $this->block($heading, '<table><thead><tr>'.$head.'</tr></thead><tbody>'.$body.'</tbody></table>');
    }

    /**
     * A list of findings, each with its tone: ok, attention, problem, warning or info.
     *
     * @param  list<array{title: string, text: string, tone?: string, detail?: string|null}>  $items
     */
    public function items(?string $heading, array $items): self
    {
        $html = '';
        foreach ($items as $item) {
            $tone = in_array($item['tone'] ?? 'info', self::TONES, true) ? ($item['tone'] ?? 'info') : 'info';
            $detail = isset($item['detail']) && $item['detail'] !== '' ? '<p class="detail">'.self::e($item['detail']).'</p>' : '';
            $html .= '<li class="item tone-'.$tone.'"><p class="item-title"><span class="dot"></span>'.self::e($item['title']).'</p><p>'.nl2br(self::e($item['text']), false).'</p>'.$detail.'</li>';
        }

        return $this->block($heading, '<ul class="items">'.$html.'</ul>');
    }

    public function notice(string $text, string $tone = 'info'): self
    {
        $tone = in_array($tone, self::TONES, true) ? $tone : 'info';

        return $this->block(null, '<p class="notice tone-'.$tone.'">'.nl2br(self::e($text), false).'</p>');
    }

    public function render(): string
    {
        $brand = app(ModuleExtensions::class)->branding($this->site);
        $accent = $brand['accent'] ?? '#0066CC';
        $logo = $brand['logo'] ? '<img class="logo" src="'.self::e($brand['logo']).'" alt="'.self::e($brand['name']).'">' : '<p class="brand">'.self::e($brand['name']).'</p>';
        $site = $this->site ? '<p class="site">'.self::e($this->site->name).' · '.self::e($this->site->domain).'</p>' : '';
        $subtitle = $this->subtitle !== null ? '<p class="subtitle">'.self::e($this->subtitle).'</p>' : '';
        $footer = self::e($this->footer ?? $brand['name']);

        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width">'
            .'<meta name="robots" content="noindex, nofollow"><title>'.self::e($this->title.($this->subtitle ? ' — '.$this->subtitle : '')).'</title>'
            .'<style>'.self::css($accent).'</style></head><body><main>'
            .'<header class="cover">'.$logo.'<h1>'.self::e($this->title).'</h1>'.$subtitle.$site.'</header>'
            .implode('', $this->blocks)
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

    private function block(?string $heading, string $html): self
    {
        $this->blocks[] = '<section class="block">'.($heading !== null && $heading !== '' ? '<h2>'.self::e($heading).'</h2>' : '').$html.'</section>';

        return $this;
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
            .'<polyline points="'.implode(' ', $coordinates).'" class="line"/>'
            .'<text x="'.$pad.'" y="'.($height - 6).'" class="tick">'.$first.'</text>'
            .'<text x="'.($width - $pad).'" y="'.($height - 6).'" class="tick end">'.$last.'</text>'
            .'<text x="'.$pad.'" y="'.($pad - 8).'" class="tick">'.$top.'</text></svg>';
    }

    private static function css(string $accent): string
    {
        return '@page{size:A4;margin:16mm 14mm}*{box-sizing:border-box}body{margin:0;font:14px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif;color:#1d2128;background:#f4f5f7}'
            .'main{max-width:210mm;margin:0 auto;background:#fff;padding:18mm 16mm}h1{font-size:28px;margin:12px 0 4px}h2{font-size:16px;margin:0 0 10px;color:'.$accent.'}'
            .'.cover{border-bottom:3px solid '.$accent.';padding-bottom:16px;margin-bottom:20px}.logo{max-height:48px;max-width:220px}.brand{font-weight:700;font-size:18px;color:'.$accent.';margin:0}'
            .'.subtitle{font-size:16px;margin:0}.site,.muted,.note,.detail,footer{color:#646b75}.site{margin:4px 0 0}'
            .'.block{margin:0 0 22px;break-inside:avoid;page-break-inside:avoid}.text{white-space:normal;margin:0}'
            .'.metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px}.metric{border:1px solid #e3e5e8;border-radius:8px;padding:10px 12px;display:flex;flex-direction:column}'
            .'.metric .label{font-size:12px;color:#646b75}.metric .value{font-size:22px;font-weight:700;font-variant-numeric:tabular-nums}.change{font-size:12px;font-weight:600}.change.up{color:#1f7a3a}.change.down{color:#b42318}.note{font-size:11px}'
            .'.chart{width:100%;height:auto}.chart .line{fill:none;stroke:'.$accent.';stroke-width:2.5;stroke-linejoin:round}.chart .axis{stroke:#c9cdd3}.chart .grid{stroke:#eceef1;stroke-dasharray:4 4}.chart .tick{font-size:11px;fill:#646b75}.chart .end{text-anchor:end}'
            .'table{width:100%;border-collapse:collapse;font-size:13px}th,td{text-align:left;padding:5px 6px;border-bottom:1px solid #eceef1;word-break:break-word}th{font-size:12px;color:#646b75;font-weight:600}.num{text-align:right;font-variant-numeric:tabular-nums}'
            .'.items{list-style:none;margin:0;padding:0}.item{border-left:4px solid #c9cdd3;padding:6px 10px;margin:0 0 8px;break-inside:avoid}.item p{margin:0}.item-title{font-weight:600}.detail{font-size:12px}'
            .'.tone-ok{border-color:#1f7a3a}.tone-attention,.tone-warning{border-color:#b7791f}.tone-problem{border-color:#b42318}.tone-info{border-color:'.$accent.'}'
            .'.notice{border:1px solid #e3e5e8;border-left-width:4px;border-radius:6px;padding:10px 12px;margin:0;font-size:13px}'
            .'footer{border-top:1px solid #e3e5e8;padding-top:10px;margin-top:24px;font-size:12px}'
            .'@media print{body{background:#fff}main{max-width:none;margin:0;padding:0}a{color:inherit;text-decoration:none}}';
    }

    private static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
