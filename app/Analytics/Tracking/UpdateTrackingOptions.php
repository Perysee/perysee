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

namespace App\Analytics\Tracking;

use App\Analytics\Continuity\ContinuityLog;
use App\Models\Website;
use App\Modules\Events\DomainEvents;
use App\Modules\ModuleApi;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Turns the automatic tracking options of a site on or off (outbound links, downloads, not-found pages), as the
 * settings page of the site does: under a lock of the site row, with one entry of the continuity log per change, and
 * the domain events published after the commit (ADR 005, 009). It checks no permission: the caller authorises the
 * person with the `update` ability of the site.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::ASSISTANT_API_SINCE}.
 */
final class UpdateTrackingOptions
{
    /** The option names of the module API and the column each one writes. */
    public const OPTIONS = ['outbound' => 'track_outbound', 'downloads' => 'track_downloads', 'not_found' => 'track_404'];

    public function __construct(private readonly ContinuityLog $continuity, private readonly DomainEvents $events) {}

    /**
     * @param  array<string, bool>  $options  some of outbound, downloads, not_found
     * @return array{outbound: bool, downloads: bool, not_found: bool} the options after the change
     *
     * @throws InvalidArgumentException for an unknown option or a value that is not a boolean
     */
    public function __invoke(Website $site, array $options, ?int $actorId = null): array
    {
        $data = [];
        foreach ($options as $name => $value) {
            $column = self::OPTIONS[$name] ?? throw new InvalidArgumentException('Unknown tracking option "'.$name.'": use '.implode(', ', array_keys(self::OPTIONS)).'.');
            if (! is_bool($value)) {
                throw new InvalidArgumentException('The option "'.$name.'" is true or false.');
            }
            $data[$column] = $value;
        }
        [$events, $saved] = DB::transaction(function () use ($site, $data, $actorId): array {
            $locked = Website::whereKey($site->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->deleting_at !== null, 409);
            $changes = $this->continuity->diffWebsite($locked, $data, $actorId);
            $locked->update($data);

            return [$changes, $locked];
        }, 3);
        foreach ($events as $event) {
            $this->events->publishAfterResponse($event);
        }
        $site->setRawAttributes($saved->getAttributes(), true);

        return ['outbound' => (bool) $saved->track_outbound, 'downloads' => (bool) $saved->track_downloads, 'not_found' => (bool) $saved->track_404];
    }
}
