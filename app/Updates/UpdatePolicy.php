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

namespace App\Updates;

use App\Analytics\InstanceHealth;
use Illuminate\Support\Carbon;

/**
 * Which new versions this instance installs alone, and when: the Core and the modules installed from the catalog follow
 * the same setting. "patch" takes 0.21.x to 0.21.y, "minor" also takes 0.22.0, never a new major version or a
 * prerelease. Updates start in a two-hour window of the night, in the schedule time zone.
 *
 * PERYSEE_AUTO_UPDATE imposes the mode: the administration page then shows it without letting anyone change it.
 */
final class UpdatePolicy
{
    public const STATE = 'update_policy';

    public const MODES = ['off', 'patch', 'minor'];

    public const DEFAULT_MODE = 'patch';

    public const DEFAULT_HOUR = 3;

    public const WINDOW_HOURS = 2;

    private const CHANNEL_KEY = '/^[a-z0-9](?:[a-z0-9-]{0,38}[a-z0-9])?\.[a-z0-9][a-z0-9._-]{0,39}$/D';

    /** @var ?array<string, mixed> What was read, for the rest of this process: one read per pass. */
    private ?array $stored = null;

    public function __construct(private readonly InstanceHealth $health) {}

    public function mode(): string
    {
        $forced = $this->forcedMode();
        if ($forced !== null) {
            return $forced;
        }
        $mode = $this->stored()['mode'] ?? null;

        return in_array($mode, self::MODES, true) ? $mode : self::DEFAULT_MODE;
    }

    public function forced(): bool
    {
        return $this->forcedMode() !== null;
    }

    /** The first hour of the window, 0 to 23. */
    public function hour(): int
    {
        $hour = $this->stored()['hour'] ?? null;

        return is_int($hour) && $hour >= 0 && $hour <= 23 ? $hour : self::DEFAULT_HOUR;
    }

    /**
     * Where notices about updates go besides the badge of the administration: a channel key and its target.
     *
     * @return list<array{key: string, target: string}>
     */
    public function channels(): array
    {
        return self::cleanChannels($this->stored()['channels'] ?? []);
    }

    /**
     * @param  list<array{key?: mixed, target?: mixed}>  $channels
     */
    public function save(string $mode, int $hour, array $channels): void
    {
        $this->put([
            'mode' => in_array($mode, self::MODES, true) ? $mode : self::DEFAULT_MODE,
            'hour' => max(0, min(23, $hour)),
            'channels' => self::cleanChannels($channels),
        ]);
    }

    /** Whether a move from $from to $to may happen without anyone asking. */
    public function allows(string $from, string $to): bool
    {
        $mode = $this->mode();
        if ($mode === 'off' || ! Version::isValid($from) || ! Version::isValid($to) || Version::isPrerelease($to) || ! Version::isNewer($to, $from)) {
            return false;
        }
        [$fromMajor, $fromMinor] = array_map('intval', explode('.', Version::normalize($from)));
        [$toMajor, $toMinor] = array_map('intval', explode('.', Version::normalize($to)));
        if ($fromMajor !== $toMajor) {
            return false;
        }

        return $mode === 'minor' || $fromMinor === $toMinor;
    }

    public function inWindow(Carbon $now): bool
    {
        $timezone = (string) config('app.schedule_timezone', config('app.timezone'));
        $hour = (int) $now->copy()->setTimezone($timezone)->format('G');
        $offset = ($hour - $this->hour() + 24) % 24;

        return $offset < self::WINDOW_HOURS;
    }

    /** Whether this version of the subject ("core", "module:<id>") was already tried without anyone asking. */
    public function attempted(string $subject, string $version): bool
    {
        $attempts = $this->stored()['attempts'] ?? [];

        return is_array($attempts) && Version::isValid($version) && in_array(Version::normalize($version), (array) ($attempts[$subject] ?? []), true);
    }

    /** Remembers an automatic attempt, so that a version that failed is not tried again every quarter of an hour. */
    public function remember(string $subject, string $version): void
    {
        $stored = $this->stored();
        $attempts = is_array($stored['attempts'] ?? null) ? $stored['attempts'] : [];
        $versions = array_values(array_unique([...(array) ($attempts[$subject] ?? []), Version::normalize($version)]));
        // Only the last versions matter: an older one is never offered again.
        $attempts[$subject] = array_slice($versions, -10);
        $this->put(['attempts' => $attempts]);
    }

    /**
     * Everything the administration page shows and edits.
     *
     * @return array{mode: string, hour: int, channels: list<array{key: string, target: string}>, forced: bool, window_hours: int}
     */
    public function settings(): array
    {
        return ['mode' => $this->mode(), 'hour' => $this->hour(), 'channels' => $this->channels(), 'forced' => $this->forced(), 'window_hours' => self::WINDOW_HOURS];
    }

    private function forcedMode(): ?string
    {
        $mode = config('perysee.update.auto');

        return is_string($mode) && in_array($mode, self::MODES, true) ? $mode : null;
    }

    /** @return array<string, mixed> */
    private function stored(): array
    {
        if ($this->stored === null) {
            $stored = $this->health->get(self::STATE, []);
            $this->stored = is_array($stored) ? $stored : [];
        }

        return $this->stored;
    }

    /** @param  array<string, mixed>  $fields */
    private function put(array $fields): void
    {
        $this->stored = array_merge($this->stored(), $fields);
        $this->health->put(self::STATE, $this->stored);
    }

    /**
     * @return list<array{key: string, target: string}>
     */
    private static function cleanChannels(mixed $channels): array
    {
        $clean = [];
        foreach (is_array($channels) ? $channels : [] as $channel) {
            $key = is_array($channel) && is_string($channel['key'] ?? null) ? $channel['key'] : '';
            $target = is_array($channel) && is_string($channel['target'] ?? null) ? trim($channel['target']) : '';
            if (preg_match(self::CHANNEL_KEY, $key) === 1 && $target !== '' && mb_strlen($target) <= 320) {
                $clean[] = ['key' => $key, 'target' => $target];
            }
        }

        return array_slice($clean, 0, 10);
    }
}
