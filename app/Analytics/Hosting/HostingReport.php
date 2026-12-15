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

namespace App\Analytics\Hosting;

use App\Mail\Outbox\OutboxDelivery;
use App\Support\Apcu\ApcuProbe;
use FilesystemIterator;
use Throwable;

/**
 * The "Your hosting" card of the Health page: the limits of the hosting plan that explain most problems of a shared
 * host, each with a state (good, watch, fix) and the concrete action. Computed when the page is shown, from fast
 * reads only: PHP settings, two cache entries, the free space of a disk and a bounded look at the cache folder. No
 * network call, no full walk of a folder, no path nor secret in what it returns.
 */
final class HostingReport
{
    public const GOOD = 'good';

    public const WATCH = 'watch';

    public const FIX = 'fix';

    /** Files of the cache folder looked at, at most: beyond, the size is given as "at least". */
    public const CACHE_FILES_SEEN = 2000;

    public function __construct(private readonly HostingSamples $samples, private readonly ApcuProbe $apcu) {}

    /**
     * The facts of this instance, as the rules read them.
     *
     * @param  array<string, mixed>  $mail  the e-mail queue as the Health page already read it ({@see OutboxDelivery::status()})
     * @return array<string, mixed>
     */
    public function facts(array $mail): array
    {
        return [
            'php_version' => PHP_VERSION,
            'opcache' => function_exists('opcache_get_status') && is_array($status = @opcache_get_status(false)) && ($status['opcache_enabled'] ?? false),
            'apcu' => $this->apcu->status(probe: false),
            'intl' => extension_loaded('intl'),
            'memory_limit' => self::bytes((string) ini_get('memory_limit')),
            'max_execution_time' => (int) ini_get('max_execution_time'),
            'cron_minutes' => $this->samples->cronMinutes(),
            'config_cached' => app()->configurationIsCached(),
            'events_cached' => app()->eventsAreCached(),
            'disk_free' => self::free(storage_path()),
            'cache_files' => $this->cacheFiles(),
            'mail' => $mail,
            'aggregations' => $this->samples->aggregations(now()->getTimestamp()),
        ];
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return list<array{code: string, label: string, state: string, value: string, action: ?string}>
     */
    public function rows(array $facts): array
    {
        return array_values(array_filter([
            $this->php($facts['php_version']),
            $this->opcache($facts['opcache']),
            $this->apcuRow($facts['apcu']),
            $this->intl($facts['intl']),
            $this->memory($facts['memory_limit']),
            $this->executionTime($facts['max_execution_time']),
            $this->cron($facts['cron_minutes']),
            $this->frameworkCaches($facts['config_cached'], $facts['events_cached']),
            $this->disk($facts['disk_free'], $facts['cache_files']),
            $this->mail($facts['mail']),
            $this->aggregation($facts['aggregations']),
        ]));
    }

    private function row(string $code, string $label, string $state, string $value, ?string $action = null): array
    {
        return ['code' => $code, 'label' => $label, 'state' => $state, 'value' => $value, 'action' => $state === self::GOOD ? null : $action];
    }

    private function php(string $version): array
    {
        return $this->row('php', 'PHP version', version_compare($version, '8.3.0', '<') ? self::FIX : self::GOOD, $version,
            'Perysee needs PHP 8.3 or later. In cPanel, open Select PHP Version and choose 8.3 or 8.4.');
    }

    private function opcache(bool $enabled): array
    {
        return $this->row('opcache', 'OPcache', $enabled ? self::GOOD : self::FIX, $enabled ? 'On' : 'Off',
            'Without OPcache, PHP compiles Perysee again on every request. In cPanel, open Select PHP Version, Extensions, and tick opcache.');
    }

    private function apcuRow(string $status): array
    {
        return match ($status) {
            'shared' => $this->row('apcu', 'APCu', self::GOOD, 'On, shared by the PHP processes: collection writes nothing to the disk'),
            'private' => $this->row('apcu', 'APCu', self::WATCH, 'On, but each PHP process has its own memory', 'Your host runs PHP in separate processes (CGI or LSAPI), so the collection limit stays in the file cache. Nothing to change unless your host offers PHP-FPM.'),
            'pending' => $this->row('apcu', 'APCu', self::GOOD, 'On, being checked: the next requests tell whether it is shared'),
            'cli' => $this->row('apcu', 'APCu', self::GOOD, 'Checked by the web server only'),
            default => $this->row('apcu', 'APCu', self::WATCH, 'Off', 'Optional: with APCu shared by PHP, each received event no longer writes to the disk. In cPanel, open Select PHP Version, Extensions, and tick apcu.'),
        };
    }

    private function intl(bool $loaded): array
    {
        return $this->row('intl', 'intl extension', $loaded ? self::GOOD : self::WATCH, $loaded ? 'On' : 'Off',
            'Country names and number formats fall back to plain English. In cPanel, open Select PHP Version, Extensions, and tick intl.');
    }

    private function memory(?int $bytes): array
    {
        $value = $bytes === null ? 'Unlimited' : self::size($bytes);
        $state = $bytes === null || $bytes >= 256 * 1048576 ? self::GOOD : ($bytes >= 128 * 1048576 ? self::WATCH : self::FIX);

        return $this->row('memory_limit', 'Memory limit', $state, $value, 'Large exports and journeys need room. In cPanel, open Select PHP Version, Options, and set memory_limit to 256M.');
    }

    private function executionTime(int $seconds): array
    {
        $state = $seconds === 0 || $seconds >= 60 ? self::GOOD : ($seconds >= 30 ? self::WATCH : self::FIX);

        return $this->row('max_execution_time', 'Maximum execution time', $state, $seconds === 0 ? 'Unlimited' : $seconds.' s',
            'Exports and updates can stop half-way. In cPanel, open Select PHP Version, Options, and set max_execution_time to 60.');
    }

    private function cron(?float $minutes): array
    {
        if ($minutes === null) {
            return $this->row('cron', 'Scheduler interval', self::WATCH, 'Not measured yet', 'The interval shows after a few runs of the cron job. If it stays here, check that the cron job of the Health page exists in cPanel, Cron Jobs.');
        }
        $every = max(1, (int) round($minutes));
        $value = $every === 1 ? 'Every minute' : "Every {$every} minutes";
        if ($minutes <= 1.5) {
            return $this->row('cron', 'Scheduler interval', self::GOOD, $value.': figures, alerts and e-mails are on time');
        }
        $effect = "Hourly reports catch up, but alerts can be up to {$every} minutes late and new events wait as long before they show.";

        return $this->row('cron', 'Scheduler interval', $minutes <= 5.5 ? self::WATCH : self::FIX, $value.'. '.$effect,
            'In cPanel, Cron Jobs, set the Perysee job to run every minute (* * * * *). If your plan does not allow it, choose the shortest interval it offers.');
    }

    private function frameworkCaches(bool $config, bool $events): array
    {
        // Events are never cached on purpose (ADR 014): there is no discovered listener to cache.
        $value = ($config ? 'Configuration cached' : 'Configuration not cached').', events: '.($events ? 'cached' : 'nothing to cache');

        return $this->row('framework_caches', 'Framework caches', $config ? self::GOOD : self::WATCH, $value,
            'Perysee builds the configuration cache itself after an update, and the scheduler retries it every hour. If it stays off, your host may forbid running PHP from PHP: run php artisan config:cache once from the cPanel Terminal.');
    }

    /** @param  array{files: int, bytes: int, more: bool}|null  $cache */
    private function disk(?int $free, ?array $cache): array
    {
        $cacheText = $cache === null ? '' : '; file cache '.($cache['more'] ? 'over ' : '').self::size($cache['bytes']).' in '.($cache['more'] ? 'over ' : '').number_format($cache['files']).' files';
        if ($free === null) {
            return $this->row('disk', 'Disk space', self::WATCH, 'Not readable on this host'.$cacheText, 'Check the disk usage of your account in cPanel, Disk Usage.');
        }
        $state = $free < 500 * 1048576 ? self::FIX : ($free < 2 * 1073741824 ? self::WATCH : self::GOOD);

        return $this->row('disk', 'Disk space', $state, self::size($free).' free for storage'.$cacheText,
            'Logs, the file cache and backups of updates live there. Free some space or ask your host for a larger plan; cPanel, Disk Usage, shows what takes it. Your account quota can be lower than the free space of the server.');
    }

    /** @param  array<string, mixed>  $mail */
    private function mail(array $mail): array
    {
        $pending = (int) ($mail['pending'] ?? 0);
        $cap = (int) ($mail['hourly_cap'] ?? 0);
        if (! empty($mail['suspended'])) {
            return $this->row('mail', 'E-mail queue', self::FIX, "{$pending} waiting, sending stopped", 'The mail server refused the login or the sender. Fix them in Settings, Mail: the queue resumes once they are saved.');
        }
        if (! empty($mail['capped'])) {
            return $this->row('mail', 'E-mail queue', self::WATCH, "{$pending} waiting, hourly limit of {$cap} reached", 'The waiting messages leave next hour. If your host allows more, raise the hourly limit in Settings, Mail.');
        }

        return $this->row('mail', 'E-mail queue', self::GOOD, ($pending === 0 ? 'Nothing waiting' : "{$pending} waiting").", hourly limit {$cap} not reached");
    }

    /** @param  array{passes: int, average_ms: int, longest_ms: int}|null  $passes */
    private function aggregation(?array $passes): ?array
    {
        if ($passes === null) {
            return null;
        }
        $average = $passes['average_ms'] / 1000;
        $state = $average >= 10 ? self::FIX : ($average >= 5 ? self::WATCH : self::GOOD);

        return $this->row('aggregation', 'Consolidation time, 24 hours', $state,
            sprintf('%.1f s on average over %d passes, longest %.1f s', $average, $passes['passes'], $passes['longest_ms'] / 1000),
            'A pass has 15 seconds. When it takes most of them, the database is slow for the traffic: check the MySQL limits of your plan (cPanel, Resource Usage) or move to a larger one.');
    }

    /** A php.ini size ("256M", "1G", "-1") in bytes; null when unlimited. */
    public static function bytes(string $value): ?int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return null;
        }
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1073741824,
            'm' => $number * 1048576,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private static function size(int $bytes): string
    {
        return match (true) {
            $bytes >= 1073741824 => round($bytes / 1073741824, 1).' GB',
            $bytes >= 1048576 => round($bytes / 1048576).' MB',
            default => round($bytes / 1024).' KB',
        };
    }

    private static function free(string $path): ?int
    {
        try {
            $free = @disk_free_space($path);

            return $free === false ? null : (int) $free;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array{files: int, bytes: int, more: bool}|null the files of the file cache, looked at up to a bound */
    private function cacheFiles(): ?array
    {
        if (config('cache.default') !== 'file') {
            return null;
        }
        $path = (string) config('cache.stores.file.path');
        if (! is_dir($path)) {
            return ['files' => 0, 'bytes' => 0, 'more' => false];
        }
        $files = $bytes = 0;
        try {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $files++;
                    $bytes += $file->getSize();
                    if ($files >= self::CACHE_FILES_SEEN) {
                        return ['files' => $files, 'bytes' => $bytes, 'more' => true];
                    }
                }
            }
        } catch (Throwable) {
            return null;
        }

        return ['files' => $files, 'bytes' => $bytes, 'more' => false];
    }
}
