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

namespace App\Analytics\Reporting;

use App\Analytics\Ingestion\Sources;

/**
 * The closed classification of a traffic source into one of six channels. The lists are code, not data: a host that
 * is on none of them is a referral, and every rule below is covered by ChannelsTest.
 *
 * A source is read by its name (`google.com`, `l.facebook.com`, or a `utm_source` such as `newsletter`) and, for the
 * e-mail channel, by the medium of the campaigns tagged with it.
 */
final class Channels
{
    public const SEARCH = 'search';

    public const AI = 'ai';

    public const DIRECT = 'direct';

    public const SOCIAL = 'social';

    public const REFERRAL = 'referral';

    public const EMAIL = 'email';

    /** The channels in the order the screens list them. */
    public const KEYS = [self::SEARCH, self::AI, self::DIRECT, self::SOCIAL, self::REFERRAL, self::EMAIL];

    /** Search engines, matched on the first label of the host (google.com, google.co.uk, search.brave.com). */
    public const SEARCH_ENGINES = ['google', 'bing', 'duckduckgo', 'ecosia', 'qwant', 'yahoo', 'baidu', 'yandex', 'brave', 'startpage', 'kagi', 'seznam', 'naver', 'sogou', 'aol', 'ask', 'dogpile', 'mojeek', 'lilo', 'givero', 'swisscows'];

    /** Social networks and community sites, matched on the first label of the host, or on the whole host for the entries with a dot. */
    public const SOCIAL_NETWORKS = ['facebook', 'instagram', 'linkedin', 'twitter', 'x', 'reddit', 'pinterest', 'youtube', 'tiktok', 'mastodon', 'threads', 'bluesky', 'snapchat', 'tumblr', 'quora', 'vk', 'weibo', 'discord', 'telegram', 'whatsapp',
        't.co', 'lnkd.in', 'fb.com', 'fb.me', 'youtu.be', 'bsky.app', 'news.ycombinator.com', 'hackernews', 'lobste.rs', 'producthunt.com'];

    /** Names and hosts of e-mail senders and web mail. */
    public const EMAIL_SOURCES = ['email', 'e-mail', 'mail', 'newsletter', 'mailchimp', 'sendgrid', 'brevo', 'sendinblue', 'mailjet', 'substack', 'convertkit', 'klaviyo', 'mailerlite', 'buttondown', 'beehiiv', 'campaign-monitor', 'postmark',
        'mail.google.com', 'outlook.live.com', 'outlook.office.com', 'mail.yahoo.com', 'webmail'];

    /** `utm_medium` values that mean e-mail. */
    public const EMAIL_MEDIUMS = ['email', 'e-mail', 'mail', 'newsletter', 'emailing'];

    public const LABELS = [self::SEARCH => 'Search', self::AI => 'AI assistants', self::DIRECT => 'Direct', self::SOCIAL => 'Social', self::REFERRAL => 'Referral', self::EMAIL => 'Email'];

    /** The label of a channel, in English; the caller translates it. */
    public static function label(string $key): string
    {
        return self::LABELS[$key];
    }

    public static function isEmailMedium(?string $medium): bool
    {
        return $medium !== null && in_array(strtolower(trim($medium)), self::EMAIL_MEDIUMS, true);
    }

    /**
     * The channel of a source. `$emailMedium` says that every campaign tagged with this source in the period carries
     * an e-mail medium: it makes the source an e-mail source unless it is an AI assistant.
     */
    public static function classify(string $source, bool $emailMedium = false): string
    {
        $name = strtolower(trim($source));
        if (app(Sources::class)->describe($source)['provider'] !== null) {
            return self::AI;
        }
        if ($name === 'direct' || $name === 'unknown' || $name === '') {
            return self::DIRECT;
        }
        if ($emailMedium || self::matches($name, self::EMAIL_SOURCES)) {
            return self::EMAIL;
        }
        if (self::matches($name, self::SEARCH_ENGINES)) {
            return self::SEARCH;
        }
        if (self::matches($name, self::SOCIAL_NETWORKS)) {
            return self::SOCIAL;
        }

        return self::REFERRAL;
    }

    /**
     * @param  list<string>  $names
     */
    private static function matches(string $name, array $names): bool
    {
        $host = preg_replace('#^[a-z]+://#', '', $name);
        $host = explode('/', $host)[0];
        $host = (string) preg_replace('/^(www|m|l|lm|mobile)\./', '', $host);
        $labels = explode('.', $host);
        foreach ($names as $entry) {
            if (str_contains($entry, '.')) {
                if ($host === $entry || str_ends_with($host, '.'.$entry)) {
                    return true;
                }

                continue;
            }
            if (($labels[0] === $entry && self::isSuffix(array_slice($labels, 1))) || ($entry !== 'mail' && in_array('search', $labels, true) && in_array($entry, $labels, true))) {
                return true;
            }
        }

        return false;
    }

    /** Whether the labels after the name are a domain suffix: `com`, `fr`, `co.uk`, or none (a bare `utm_source`). @param list<string> $rest */
    private static function isSuffix(array $rest): bool
    {
        return match (count($rest)) {
            0, 1 => true,
            2 => in_array($rest[0], ['co', 'com', 'org', 'net', 'gov', 'ac', 'edu'], true),
            default => false,
        };
    }
}
