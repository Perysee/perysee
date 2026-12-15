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
use App\Modules\Reports\Pdf\PdfFonts;
use App\Modules\Reports\Pdf\PdfImage;
use App\Modules\Reports\PrintDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The PDF of a printable document: a valid file drawn by the Core alone, in the brand of the site. */
class PdfDocumentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        Storage::fake('local');
    }

    private function brand(array $brand): void
    {
        app(ModuleExtensions::class)->brand('demo', fn (?Website $site = null): array => $brand);
    }

    private function document(): PrintDocument
    {
        return PrintDocument::make('Rapport mensuel', Website::factory()->create(['name' => 'Boutique Été', 'domain' => 'shop.test']))
            ->subtitle('Novembre 2026')
            ->text('Commentaire de l’agence', "Très bon mois : +12 % (record).\nŒuvre, € et « guillemets ».")
            ->metrics([['label' => 'Pages vues', 'value' => '12 345', 'change' => 12.5], ['label' => 'Sessions', 'value' => '4 210', 'change' => -3.2, 'note' => 'vs octobre']], 'Chiffres clés')
            ->chart('Pages vues par jour', [['label' => '1 nov.', 'value' => 10], ['label' => '30 nov.', 'value' => 40]])
            ->table('Pages', ['Page', 'Vues'], [['/accueil', 120], ['/contact', null]])
            ->items('Constats', [['title' => 'Bandeau', 'text' => 'Présent.', 'tone' => 'ok']])
            ->notice('Données consolidées.', 'attention');
    }

    /**
     * Every object the cross-reference table points to starts where it says, and startxref points to the table.
     */
    private function assertValidStructure(string $pdf): void
    {
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);
        $this->assertSame(1, preg_match('/startxref\n(\d+)\n%%EOF\n$/', $pdf, $start));
        $xref = (int) $start[1];
        $this->assertSame('xref', substr($pdf, $xref, 4));
        $this->assertSame(1, preg_match('/^xref\n0 (\d+)\n/', substr($pdf, $xref), $count));
        $entries = array_slice(explode("\n", substr($pdf, $xref)), 3, (int) $count[1] - 1);
        foreach ($entries as $i => $entry) {
            $offset = (int) substr($entry, 0, 10);
            $this->assertStringStartsWith(($i + 1).' 0 obj', substr($pdf, $offset, 20), 'Object '.($i + 1).' is not where the table says.');
        }
        preg_match_all('/\/Length (\d+) >>\nstream\n/', $pdf, $lengths, PREG_OFFSET_CAPTURE);
        foreach ($lengths[1] as $i => [$length]) {
            $begin = $lengths[0][$i][1] + strlen($lengths[0][$i][0]);
            $this->assertSame("\nendstream", substr($pdf, $begin + (int) $length, 10), 'A stream length is wrong.');
        }
    }

    /** The decompressed content streams, where the text operators are. */
    private function contents(string $pdf): string
    {
        preg_match_all('/\/Length (\d+) >>\nstream\n/', $pdf, $matches, PREG_OFFSET_CAPTURE);
        $text = '';
        foreach ($matches[1] as $i => [$length]) {
            $begin = $matches[0][$i][1] + strlen($matches[0][$i][0]);
            $text .= (string) @gzuncompress(substr($pdf, $begin, (int) $length));
        }

        return $text;
    }

    public function test_the_pdf_is_a_valid_file_with_every_block_in_winansi(): void
    {
        $this->brand(['name' => 'Acme Analytics', 'accent' => '#aa0000']);
        $pdf = $this->document()->pdf();

        $this->assertValidStructure($pdf);
        $contents = $this->contents($pdf);
        foreach (['Acme Analytics', 'Rapport mensuel', 'Novembre 2026', 'Pages vues', '12 345', '+12.5 %', '/accueil', 'Bandeau', 'Donn'."\xE9".'es consolid'."\xE9".'es.'] as $text) {
            $this->assertStringContainsString($text, $contents, "Missing: {$text}");
        }
        // Parentheses are escaped, accents and the euro sign written in WinAnsi, the minus sign as a hyphen.
        $this->assertStringContainsString('\\(record\\)', $contents);
        $this->assertStringContainsString("\x8Cuvre, \x80 et \xAB guillemets \xBB.", $contents);
        $this->assertStringContainsString('-3.2 %', $contents);
        $this->assertStringContainsString('Boutique '."\xC9".'t'."\xE9".' '."\xB7".' shop.test', $contents);
        // The accent of the brand fills its mark, and every page carries its number.
        $this->assertStringContainsString('0.667 0 0 rg', $contents);
        $this->assertMatchesRegularExpression('/\(1 \/ \d\) Tj/', $contents);
        $this->assertStringContainsString('/BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding', $pdf);
        $this->assertStringContainsString('/Title <FEFF', $pdf);
    }

    public function test_a_long_document_flows_onto_more_pages_and_numbers_them(): void
    {
        $this->brand(['name' => 'Agency']);
        $document = PrintDocument::make('Long', null);
        for ($i = 0; $i < 12; $i++) {
            $document->table("Table {$i}", ['Page', 'Views'], array_map(fn (int $row): array => ["/page-{$row}", $row], range(1, 15)));
        }
        $pdf = $document->pdf();

        $this->assertValidStructure($pdf);
        $this->assertSame(1, preg_match('/\/Type \/Pages \/Kids \[[^\]]+\] \/Count (\d+)/', $pdf, $count));
        $pages = (int) $count[1];
        $this->assertGreaterThan(3, $pages);
        $this->assertStringContainsString("({$pages} / {$pages}) Tj", $this->contents($pdf));
    }

    public function test_words_in_a_table_and_a_long_footer_wrap_instead_of_being_cut(): void
    {
        $this->brand(['name' => 'Agency']);
        $pdf = PrintDocument::make('Settings', null)
            ->table('How the site is measured', ['Setting', 'Value'], [['Cookie', 'Yes, specific to the site, kept 30 min at most, renewed at each page view and never past the session lifetime']])
            ->footer(str_repeat('A footer that says a lot about the document. ', 3).'Last words.')
            ->pdf();
        $contents = $this->contents($pdf);

        $this->assertValidStructure($pdf);
        // Every word of the value is there, over several lines: none is replaced by an ellipsis.
        $this->assertStringContainsString('session lifetime) Tj', $contents);
        $this->assertStringContainsString('(Yes, specific to the site', $contents);
        $this->assertStringNotContainsString("\x85) Tj", $contents);
        // The footer takes a second line before anything is shortened.
        $this->assertStringContainsString('Last words.) Tj', $contents);
    }

    public function test_a_table_without_column_names_has_no_header_row(): void
    {
        $this->brand(['name' => 'Agency']);
        $document = PrintDocument::make('Sections', null)->table('Example tips', ['', ''], [['Period', '2026-11-01 to 2026-11-30']]);

        $this->assertStringNotContainsString('<thead>', $document->render());
        $this->assertStringNotContainsString('/F1 8 Tf', $this->contents($document->pdf()));
        $this->assertStringContainsString('<thead>', PrintDocument::make('Pages', null)->table('Top pages', ['Page', 'Views'], [['/', 1]])->render());
    }

    public function test_the_logo_file_of_the_brand_is_drawn_with_its_transparency(): void
    {
        $image = imagecreatetruecolor(800, 200);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, 10, 10, 300, 190, imagecolorallocate($image, 200, 0, 0));
        ob_start();
        imagepng($image);
        Storage::disk('local')->put('modules/demo/logo.png', (string) ob_get_clean());
        $this->brand(['name' => 'Acme', 'logo' => '/modules/demo/logo', 'logo_file' => 'modules/demo/logo.png']);

        $pdf = $this->document()->pdf();

        $this->assertValidStructure($pdf);
        // Scaled down to 600 pixels, with a soft mask for the transparent part.
        $this->assertStringContainsString('/Subtype /Image /Width 600 /Height 150 /ColorSpace /DeviceRGB', $pdf);
        $this->assertStringContainsString('/ColorSpace /DeviceGray', $pdf);
        $this->assertStringContainsString('/SMask', $pdf);
        $this->assertStringContainsString('/Im1 Do', $this->contents($pdf));
        // The cover shows the logo instead of the brand name (still in the footer).
        $this->assertStringNotContainsString('/F2 12 Tf', $this->contents($pdf));
    }

    public function test_a_logo_file_outside_the_folder_of_its_module_or_unreadable_leaves_the_brand_name(): void
    {
        Storage::disk('local')->put('modules/other/logo.png', 'x');
        Storage::disk('local')->put('modules/demo/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
        foreach (['modules/other/logo.png', 'modules/demo/../other/logo.png', '/etc/passwd', 'modules/demo/logo.svg', 'modules/demo/missing.png'] as $file) {
            app()->forgetInstance(ModuleExtensions::class);
            $this->brand(['name' => 'Acme', 'logo_file' => $file]);

            $pdf = $this->document()->pdf();

            $this->assertStringNotContainsString('/Subtype /Image', $pdf, $file);
            $this->assertMatchesRegularExpression('/\/F2 12 Tf [\d.]+ [\d.]+ Td \(Acme\) Tj/', $this->contents($pdf), $file);
        }
        $this->assertNull(app(ModuleExtensions::class)->brandLogoFile(null));
    }

    public function test_the_pdf_response_is_a_named_file_that_runs_nothing_and_is_not_indexed(): void
    {
        $this->brand(['name' => 'Acme']);

        $inline = $this->document()->pdfResponse('Boutique Été / 2026-11');
        $download = $this->document()->pdfResponse('rapport.pdf', download: true);

        $this->assertSame('application/pdf', $inline->headers->get('Content-Type'));
        $this->assertSame('inline; filename="Boutique-Ete-2026-11.pdf"', $inline->headers->get('Content-Disposition'));
        $this->assertSame('attachment; filename="rapport.pdf"', $download->headers->get('Content-Disposition'));
        $this->assertSame('noindex, nofollow', $inline->headers->get('X-Robots-Tag'));
        $this->assertSame('nosniff', $inline->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString("default-src 'none'", $inline->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('private', $inline->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF-1.4', $inline->getContent());
        $this->assertSame('inline; filename="document.pdf"', $this->document()->pdfResponse('///')->headers->get('Content-Disposition'));
    }

    public function test_an_attachment_is_drawn_for_the_e_mail_and_left_out_when_it_fails(): void
    {
        $this->brand(['name' => 'Acme']);
        $attachment = $this->document()->pdfAttachment('Rapport 2026-11');

        $this->assertNotNull($attachment);
        $this->assertSame('Rapport-2026-11.pdf', $attachment->as);
        $this->assertSame('application/pdf', $attachment->mime);

        Log::spy();
        $document = $this->document();
        $this->app->bind(ModuleExtensions::class, fn () => throw new \RuntimeException('no extensions'));

        $this->assertNull($document->pdfAttachment('Rapport'));
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'could not be drawn'));
    }

    public function test_the_web_page_links_to_its_pdf_only_with_a_safe_address_and_the_pdf_does_not(): void
    {
        $this->brand(['name' => 'Acme']);

        $html = $this->document()->downloadLink('/r/abc.pdf')->render();
        $this->assertStringContainsString('<p class="download"><a href="/r/abc.pdf">Download the PDF</a></p>', $html);
        $this->assertStringContainsString('.download{display:none}', $html);
        $this->assertStringNotContainsString('Download the PDF', $this->contents($this->document()->downloadLink('/r/abc.pdf')->pdf()));
        foreach (['javascript:alert(1)', '//evil.test/x.pdf', 'http://plain.test/x.pdf', '/x" onclick="y'] as $unsafe) {
            $this->assertStringNotContainsString('class="download"', $this->document()->downloadLink($unsafe)->render(), $unsafe);
        }
    }

    public function test_fonts_wrap_cut_and_shorten_lines_by_their_real_width(): void
    {
        $this->assertSame(0.0, PdfFonts::width('', PdfFonts::REGULAR, 10));
        $this->assertEqualsWithDelta(5.56, PdfFonts::width('a', PdfFonts::REGULAR, 10), 0.001);
        $this->assertEqualsWithDelta(6.11, PdfFonts::width('b', PdfFonts::BOLD, 10), 0.001);
        $this->assertSame("caf\xE9 \x80", PdfFonts::encode("café €\x07"));
        $this->assertSame('?', PdfFonts::encode('漢'));

        $lines = PdfFonts::wrap('one two three four five', PdfFonts::REGULAR, 10, 40);
        foreach ($lines as $line) {
            $this->assertLessThanOrEqual(40, PdfFonts::width($line, PdfFonts::REGULAR, 10));
        }
        $this->assertSame('one two three four five', implode(' ', $lines));
        $this->assertSame(['ab', 'cd'], PdfFonts::wrap('abcd', PdfFonts::REGULAR, 10, 12));

        $short = PdfFonts::truncate(str_repeat('x', 200), PdfFonts::REGULAR, 10, 50);
        $this->assertStringEndsWith("\x85", $short);
        $this->assertLessThanOrEqual(50, PdfFonts::width($short, PdfFonts::REGULAR, 10));
    }

    public function test_an_image_gd_cannot_read_is_no_image(): void
    {
        $this->assertNull(PdfImage::fromBytes(''));
        $this->assertNull(PdfImage::fromBytes('<svg xmlns="http://www.w3.org/2000/svg"/>'));
        $this->assertNull(PdfImage::fromBytes(str_repeat('x', PdfImage::MAX_BYTES + 1)));
    }
}
