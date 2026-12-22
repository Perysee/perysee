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

use App\Analytics\Reporting\Channels;
use App\Analytics\Reporting\Continents;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChannelsTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2?: bool}>
     */
    public static function sources(): array
    {
        return [
            'assistant by key' => ['chatgpt.com', Channels::AI],
            'assistant by alias' => ['Claude', Channels::AI],
            'direct' => ['Direct', Channels::DIRECT],
            'invalid referrer counts as direct' => ['Unknown', Channels::DIRECT],
            'google' => ['google.com', Channels::SEARCH],
            'google utm source' => ['google', Channels::SEARCH],
            'country google' => ['www.google.co.uk', Channels::SEARCH],
            'bing' => ['bing.com', Channels::SEARCH],
            'search subdomain' => ['search.brave.com', Channels::SEARCH],
            'yahoo search' => ['fr.search.yahoo.com', Channels::SEARCH],
            'duckduckgo' => ['duckduckgo.com', Channels::SEARCH],
            'linkedin' => ['linkedin.com', Channels::SOCIAL],
            'mobile facebook' => ['m.facebook.com', Channels::SOCIAL],
            'facebook redirect' => ['l.facebook.com', Channels::SOCIAL],
            'x' => ['x.com', Channels::SOCIAL],
            'short twitter link' => ['t.co', Channels::SOCIAL],
            'hacker news' => ['news.ycombinator.com', Channels::SOCIAL],
            'reddit' => ['reddit.com', Channels::SOCIAL],
            'mastodon instance' => ['mastodon.social', Channels::SOCIAL],
            'newsletter source' => ['newsletter', Channels::EMAIL],
            'web mail' => ['mail.google.com', Channels::EMAIL],
            'e-mail tagged source' => ['acme-letter', Channels::EMAIL, true],
            'a blog is a referral' => ['github.com', Channels::REFERRAL],
            'a look-alike host is a referral' => ['notgoogle.com', Channels::REFERRAL],
            'a search engine name inside a host is a referral' => ['bing.example.org', Channels::REFERRAL],
        ];
    }

    /**
     * @dataProvider sources
     */
    #[DataProvider('sources')]
    public function test_a_source_belongs_to_one_channel(string $source, string $channel, bool $emailMedium = false): void
    {
        $this->assertSame($channel, Channels::classify($source, $emailMedium));
    }

    public function test_an_assistant_stays_an_assistant_whatever_the_medium(): void
    {
        $this->assertSame(Channels::AI, Channels::classify('perplexity.ai', true));
    }

    public function test_every_channel_has_a_label_and_the_email_mediums_are_recognised(): void
    {
        foreach (Channels::KEYS as $key) {
            $this->assertNotSame('', Channels::label($key));
        }
        $this->assertTrue(Channels::isEmailMedium(' E-Mail '));
        $this->assertFalse(Channels::isEmailMedium('cpc'));
        $this->assertFalse(Channels::isEmailMedium(null));
    }

    public function test_the_continent_table_covers_the_known_countries(): void
    {
        $this->assertCount(249, Continents::COUNTRIES);
        $this->assertSame('EU', Continents::of('fr'));
        $this->assertSame('NA', Continents::of('US'));
        $this->assertSame('AS', Continents::of('JP'));
        $this->assertSame('OC', Continents::of('AS'));
        $this->assertNull(Continents::of('Unknown'));
        $this->assertContains('DE', Continents::countriesOf('EU'));
        $this->assertSame(array_keys(Continents::LABELS), array_values(array_unique(array_merge(array_keys(Continents::LABELS), array_values(Continents::COUNTRIES)))));
    }
}
