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

namespace App\Console\Commands;

use App\Licensing\LicenseException;
use App\Licensing\Licensing;
use Illuminate\Console\Command;

/**
 * The license of the instance from the command line. The activation key is asked at a hidden prompt, never as an
 * argument, so it stays out of the shell history.
 */
class LicenseCommand extends Command
{
    protected $signature = 'perysee:license {action : status, activate, refresh or deactivate} {--quiet-if-none : With refresh, print nothing when no license is active (for the schedule)}';

    protected $description = 'Show, activate, refresh or deactivate the license of this instance';

    public function handle(Licensing $licensing): int
    {
        try {
            switch ($this->argument('action')) {
                case 'status':
                    break;
                case 'activate':
                    $licensing->activate((string) $this->secret('Activation key (created in your Perysee account)'));
                    break;
                case 'refresh':
                    if ($this->option('quiet-if-none') && $licensing->status()['state'] === 'none') {
                        return self::SUCCESS;
                    }
                    $licensing->refresh();
                    break;
                case 'deactivate':
                    $licensing->deactivate();
                    $this->info('License deactivated.');

                    return self::SUCCESS;
                default:
                    $this->error('Unknown action. Use status, activate, refresh or deactivate.');

                    return self::FAILURE;
            }
        } catch (LicenseException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $status = $licensing->status();
        $this->line("State: {$status['state']}");
        if ($status['plan'] !== null) {
            $this->line("Plan: {$status['plan']}".($status['over_limit'] ? ' ('.$this->overLimit($status).')' : ''));
            $this->line('Entitlements: '.(implode(', ', $status['entitlements']) ?: 'none'));
            $this->line("Valid until: {$status['valid_until']}, confirmed {$status['verified_at']}");
        }
        if ($status['error'] !== null) {
            $this->warn("Last check: {$status['error']}");
        }

        return self::SUCCESS;
    }

    /** During the grace period the paid modules still load; after it, this instance runs the free features only. */
    private function overLimit(array $status): string
    {
        $sites = $status['sites'] !== null && $status['max_sites'] !== null ? "{$status['sites']} sites, the plan covers {$status['max_sites']}: " : 'over the sites of the plan: ';

        return $sites.($status['over_limit_state'] === 'grace' ? "paid modules until {$status['over_limit_until']}" : 'free features only on this instance');
    }
}
