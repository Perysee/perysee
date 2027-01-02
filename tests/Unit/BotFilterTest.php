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

namespace Tests\Unit;

use App\Analytics\Ingestion\BotFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BotFilterTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function robots(): array
    {
        return array_map(fn (string $agent): array => [$agent], [
            'none' => '', 'google' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
            'bing' => 'Mozilla/5.0 (compatible; bingbot/2.0)', 'gpt' => 'Mozilla/5.0; compatible; GPTBot/1.1', 'spider' => 'Bytespider',
            'headless' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 HeadlessChrome/140.0 Safari/537.36',
            'lighthouse' => 'Mozilla/5.0 (Linux; Android 11) Chrome/140.0 Mobile Safari/537.36 Chrome-Lighthouse',
            'preview' => 'facebookexternalhit/1.1', 'curl' => 'curl/8.5.0', 'wget' => 'Wget/1.21', 'python' => 'python-requests/2.32',
            'go' => 'Go-http-client/2.0', 'pingdom' => 'Pingdom.com_bot_version_1.4', 'inspection' => 'Mozilla/5.0 (compatible; Google-InspectionTool/1.0)',
        ]);
    }

    /** @return array<string, array{string}> */
    public static function people(): array
    {
        return array_map(fn (string $agent): array => [$agent], [
            'firefox' => 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0',
            'iphone' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Version/18.0 Mobile/15E148 Safari/604.1',
            'cubot' => 'Mozilla/5.0 (Linux; Android 11; CUBOT NOTE 20) AppleWebKit/537.36 Chrome/140.0 Mobile Safari/537.36',
            'cubot build' => 'Mozilla/5.0 (Linux; Android 10; Cubot X30 Build/QP1A) Chrome/140.0 Mobile Safari/537.36',
            'short' => 'Mozilla/5.0',
        ]);
    }

    #[DataProvider('robots')]
    public function test_a_robot_is_recognised(string $agent): void
    {
        $this->assertTrue(BotFilter::isBot($agent));
    }

    #[DataProvider('people')]
    public function test_a_browser_is_not_taken_for_a_robot(string $agent): void
    {
        $this->assertFalse(BotFilter::isBot($agent));
    }
}
