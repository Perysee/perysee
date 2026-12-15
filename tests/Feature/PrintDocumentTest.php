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

namespace Tests\Feature;

use App\Installation\InstallationState;
use App\Models\Website;
use App\Modules\ModuleExtensions;
use App\Modules\Reports\PrintDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The printable A4 document modules build from plain data: the Core escapes everything and wears the brand of the site. */
class PrintDocumentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        app(ModuleExtensions::class)->brand('demo', fn (?Website $site = null): array => $site ? ['name' => 'Acme Analytics', 'accent' => '#aa0000', 'logo' => '/modules/demo/acme.png'] : ['name' => 'Agency']);
    }

    private function document(): PrintDocument
    {
        return PrintDocument::make('Monthly report', Website::factory()->create(['name' => 'Acme Shop']));
    }

    public function test_the_document_wears_the_brand_of_its_site_and_prints_on_a4(): void
    {
        $html = $this->document()->subtitle('November 2026')->render();

        $this->assertStringContainsString('Acme Analytics', $html);
        $this->assertStringContainsString('#aa0000', $html);
        $this->assertStringContainsString('src="/modules/demo/acme.png"', $html);
        $this->assertStringContainsString('size:A4', $html);
        $this->assertStringContainsString('November 2026', $html);
        $this->assertStringContainsString('<meta name="robots" content="noindex', $html);
    }

    public function test_every_text_is_escaped(): void
    {
        $evil = '<script>alert(1)</script><img src=x onerror=alert(2)>';
        $html = $this->document()->subtitle($evil)->text($evil, $evil."\nsecond line")
            ->metrics([['label' => $evil, 'value' => $evil, 'change' => -12.5]])
            ->table($evil, [$evil], [[$evil]])
            ->items($evil, [['title' => $evil, 'text' => $evil, 'tone' => 'problem']])
            ->notice($evil, 'warning')->chart($evil, [['label' => $evil, 'value' => 3]])->render();

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('second line', $html);
    }

    public function test_metrics_show_the_change_and_a_chart_is_an_svg_line(): void
    {
        $html = $this->document()
            ->metrics([['label' => 'Visits', 'value' => '1 234', 'change' => -12.5], ['label' => 'Conversions', 'value' => '56', 'change' => null]])
            ->chart('Visits per day', [['label' => '1 Nov', 'value' => 10], ['label' => '2 Nov', 'value' => 30], ['label' => '3 Nov', 'value' => 20]])
            ->render();

        $this->assertStringContainsString('−12.5 %', $html);
        $this->assertMatchesRegularExpression('#<svg[^>]*viewBox="0 0 \d+ \d+"#', $html);
        $this->assertStringContainsString('<polyline', $html);
    }

    public function test_a_long_table_is_cut_so_the_document_stays_a_few_pages(): void
    {
        $rows = array_map(fn (int $i): array => ['/page-'.$i, $i], range(1, 80));

        $html = $this->document()->table('Top pages', ['Page', 'Views'], $rows)->render();

        $this->assertSame(PrintDocument::MAX_ROWS, substr_count($html, '<tr class="row">'));
        $this->assertStringContainsString('/page-'.PrintDocument::MAX_ROWS.'<', $html);
        $this->assertStringNotContainsString('/page-'.(PrintDocument::MAX_ROWS + 1).'<', $html);
    }

    public function test_the_response_cannot_run_scripts_and_is_not_indexed(): void
    {
        $response = $this->document()->response();

        $this->assertStringContainsString("default-src 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
        $this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
    }
}
