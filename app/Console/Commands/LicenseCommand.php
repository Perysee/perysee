<?php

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
            $this->line("Plan: {$status['plan']}".($status['over_limit'] ? ' (over the number of sites of the account: free features only)' : ''));
            $this->line('Entitlements: '.(implode(', ', $status['entitlements']) ?: 'none'));
            $this->line("Valid until: {$status['valid_until']}, confirmed {$status['verified_at']}");
        }
        if ($status['error'] !== null) {
            $this->warn("Last check: {$status['error']}");
        }

        return self::SUCCESS;
    }
}
