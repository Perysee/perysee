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

namespace App\Support\Integration;

use App\Models\Website;
use App\Modules\ModuleApi;
use Illuminate\Support\Facades\DB;

/**
 * The platform a site says it runs on, as its plugin reported it to the integration endpoint (WordPress, PrestaShop),
 * with the plugin's version and a few flags such as WooCommerce. It is kept apart from the collection path, which
 * stays two queries (ADR 004, 008): the plugins report it when they check the connection and once a day.
 *
 * What a plugin says is not proof: anyone who knows the public site key can report a platform. It only guides the
 * advice given about the site, never a permission.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::ASSISTANT_API_SINCE}.
 */
final class PlatformReport
{
    public const PLATFORMS = ['wordpress', 'prestashop'];

    /** Flags a plugin may report, each a boolean. */
    public const FLAGS = ['woocommerce', 'sales'];

    /** @param array<string, mixed> $flags */
    public function record(Website $site, string $platform, string $version, array $flags = []): void
    {
        if (! in_array($platform, self::PLATFORMS, true) || preg_match('/^\d{1,3}(\.\d{1,3}){1,3}([.-][0-9A-Za-z.]{1,20})?$/D', $version) !== 1) {
            return;
        }
        $value = ['name' => $platform, 'version' => $version];
        foreach (self::FLAGS as $flag) {
            if (array_key_exists($flag, $flags)) {
                $value[$flag] = filter_var($flags[$flag], FILTER_VALIDATE_BOOL);
            }
        }
        $now = now('UTC');
        $value['reported_at'] = $now->toIso8601String();
        DB::table('analytics_state')->upsert([['name' => $this->key($site), 'value' => json_encode($value, JSON_THROW_ON_ERROR), 'updated_at' => $now->format('Y-m-d H:i:s.v')]], ['name'], ['value', 'updated_at']);
    }

    /** @return array{name: string, version: string, woocommerce?: bool, sales?: bool, reported_at: string}|null */
    public function of(Website $site): ?array
    {
        $value = DB::table('analytics_state')->where('name', $this->key($site))->value('value');
        $data = is_string($value) ? json_decode($value, true) : null;

        return is_array($data) && isset($data['name'], $data['version']) ? $data : null;
    }

    public function forget(Website $site): void
    {
        DB::table('analytics_state')->where('name', $this->key($site))->delete();
    }

    private function key(Website $site): string
    {
        return 'platform:'.$site->id;
    }
}
