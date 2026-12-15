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

namespace App\Installation\Cpanel;

use Illuminate\Support\Facades\Process;

/**
 * The account's own crontab, through the `crontab` command. cPanel has no Cron module in UAPI (only in API 2, whose
 * cpapi2 command a user shell often cannot reach), and its Cron Jobs page reads this same crontab, so a line added here
 * shows there. Lines already in place are always kept: a crontab that cannot be read is never written.
 */
final class Crontab
{
    /** Adds the line unless it is already there, then reads the crontab again to be sure it was saved. */
    public function add(string $line): void
    {
        $current = $this->read();
        if (in_array($line, array_map('trim', explode("\n", $current)), true)) {
            return;
        }
        $next = ($current === '' ? '' : rtrim($current, "\n")."\n").$line."\n";
        $result = Process::timeout(30)->input($next)->run(['crontab', '-']);
        if (! $result->successful()) {
            throw new ProvisioningException('crontab refused the new line: '.$this->reason($result->errorOutput().$result->output()));
        }
        if (! in_array($line, array_map('trim', explode("\n", $this->read())), true)) {
            throw new ProvisioningException('crontab accepted the new line but does not list it.');
        }
    }

    /** The current crontab, empty when the account has none yet. */
    private function read(): string
    {
        $result = Process::timeout(30)->run(['crontab', '-l']);
        if ($result->successful()) {
            return $result->output();
        }
        $reason = $result->errorOutput().$result->output();
        if (str_contains(strtolower($reason), 'no crontab for')) {
            return '';
        }

        throw new ProvisioningException('crontab -l failed, so the crontab was left untouched: '.$this->reason($reason));
    }

    private function reason(string $output): string
    {
        $output = trim($output);

        return $output === '' ? 'no reason given' : $output;
    }
}
