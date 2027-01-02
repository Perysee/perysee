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

namespace App\Analytics\Ingestion;

/**
 * The robots that are not visitors, told from the User-Agent, and shared by the collector, the vitals, the pixels and
 * the visitor count. A request without User-Agent is a robot too: a browser always sends one. The visits of AI robots
 * are measured apart ({@see CrawlerStats}), from counts sent by the server of the site.
 */
final class BotFilter
{
    /** "bot" ends a word ("Googlebot/2.1"); the Cubot phones are not robots. */
    private const ROBOTS = '~(?<!cu)bot(?![a-z])|crawl|spider|curl|wget|headless|phantomjs|lighthouse|facebookexternalhit|mediapartners-google|google-inspectiontool|googleother|pingdom|python-|go-http-client|node-fetch|axios/|libwww|^java/~i';

    public static function isBot(string $agent): bool
    {
        return $agent === '' || preg_match(self::ROBOTS, $agent) === 1;
    }
}
