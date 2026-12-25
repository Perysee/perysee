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

use App\Analytics\Aggregation\UpsertIncrement;
use App\Analytics\InstanceHealth;
use App\Models\Website;
use Illuminate\Support\Facades\DB;

/**
 * The daily visits of the robots of AI services, which run no script: a server plugin recognises them and sends
 * counts. The key that writes them opens nothing else; only its hash is stored.
 */
class CrawlerStats
{
    public const BOTS = ['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-User', 'Claude-SearchBot', 'PerplexityBot', 'Perplexity-User', 'MistralAI-User', 'DuckAssistBot', 'CCBot', 'Bytespider', 'Amazonbot', 'Applebot', 'meta-externalagent'];

    public const MAX_ROWS = 500;

    public const OTHER = '(other)';

    public function __construct(private readonly InstanceHealth $health) {}

    /** A new key for the site; the one before stops working. */
    public function issueKey(Website $site): string
    {
        $key = 'pck_'.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        DB::table('websites')->where('id', $site->id)->update(['crawl_key_hash' => hash('sha256', $key)]);

        return $key;
    }

    public function record(Website $site, string $bot, string $path, int $hits): void
    {
        $date = now($site->timezone)->toDateString();
        $row = fn () => DB::table('stats_crawler_daily')->where('website_id', $site->id)->where('stat_date', $date);
        if (! $row()->where('row_hash', hash('sha256', $bot."\n".$path))->exists()) {
            $rows = $row()->count();
            if ($rows === 0) {
                $cutoff = now('UTC')->subDays($this->health->retentionDays('stats_retention_days') + 1)->toDateString();
                DB::table('stats_crawler_daily')->where('website_id', $site->id)->where('stat_date', '<', $cutoff)->delete();
            } elseif ($rows >= self::MAX_ROWS) {
                $path = self::OTHER;
            }
        }
        DB::table('stats_crawler_daily')->upsert([['website_id' => $site->id, 'stat_date' => $date, 'row_hash' => hash('sha256', $bot."\n".$path), 'bot' => $bot, 'path' => $path, 'hits' => $hits]], ['website_id', 'stat_date', 'row_hash'], UpsertIncrement::columns(['hits']));
    }
}
