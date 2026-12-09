<?php

declare(strict_types=1);

namespace App\Support;

use App\Installation\EnvironmentFile;
use Closure;
use Dotenv\Dotenv;
use Illuminate\Foundation\Application;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\Factory;
use Illuminate\Process\PendingProcess;
use Illuminate\Process\ProcessResult;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Pipes\UnixPipes;
use Throwable;

/**
 * The framework caches of a production instance: the configuration (read on every request otherwise) and the
 * compiled views. They are built after an installation, an update and a rollback; see ADR 014 for why the events
 * and the routes are not cached.
 *
 * warm() always runs the commands in a separate process of the command-line PHP ({@see CliPhp}):
 * - the browser installer runs under php-fpm or LiteSpeed, where PHP_BINARY is not the CLI, and config:cache run
 *   in-process would build a second application and make it the global container for the rest of the request;
 * - `perysee:install` rewrites the environment file in the very process that would cache it, and the values it
 *   loaded at start-up win over the file (the environment is immutable): only a new process reads the file again;
 * - after a rollback, the running process has been loading code during the failure, and the restored files on disk
 *   are what the cache must describe.
 * The cost is one PHP start per command, a few times per installation or update.
 *
 * A failure never takes the instance down: what was written is removed, so the instance runs uncached (as it did
 * before), and the failure is logged and handed to the caller's output. The build is then left pending: the
 * scheduler retries it ({@see warmIfPending()}), a minute later the first time, then once an hour.
 */
final class FrameworkCaches
{
    /** @var list<string> the commands warm() runs, in order */
    public const COMMANDS = ['config:cache', 'view:cache'];

    /** Seconds before the scheduler retries a build that failed elsewhere (often: no proc_open under php-fpm). */
    public const FIRST_RETRY_SECONDS = 60;

    /** Seconds between the scheduler's attempts once it failed itself. */
    public const RETRY_SECONDS = 3600;

    public function __construct(
        private readonly Application $app,
        private readonly CliPhp $php,
        private readonly EnvironmentFile $environment,
    ) {}

    /**
     * Builds the caches. Does nothing outside production, and never while the application runs its tests.
     *
     * @param  (Closure(string): void)|null  $log  receives one line when the caches could not be built
     * @return bool whether the caches were built
     */
    public function warm(?Closure $log = null): bool
    {
        if (! $this->app->environment('production') || $this->app->runningUnitTests()) {
            return false;
        }
        foreach (self::COMMANDS as $command) {
            $failure = $this->run($command);
            if ($failure !== null) {
                $this->discard();
                $this->markPending();
                Log::warning('The framework caches could not be built; the instance runs without them.', ['command' => $command, 'error' => $failure]);
                if ($log !== null) {
                    $log("The framework caches could not be built ({$command}: {$this->firstLine($failure)}). The instance runs without them.");
                }

                return false;
            }
        }
        @unlink($this->pendingPath());

        return true;
    }

    /**
     * Builds the caches left pending by a failed warm(), when the retry time has come. Called by every scheduler
     * tick, in the command-line PHP: a host that forbids processes to the web installer usually allows them there.
     * Costs one file check when nothing is pending.
     */
    public function warmIfPending(?Closure $log = null): void
    {
        $path = $this->pendingPath();
        if (! is_file($path) || ! $this->app->environment('production') || $this->app->runningUnitTests()) {
            return;
        }
        $pending = json_decode((string) @file_get_contents($path), true);
        if (is_array($pending) && is_int($pending['retry_at'] ?? null) && $pending['retry_at'] > now()->getTimestamp()) {
            return;
        }
        $this->warm($log);
    }

    /** One attempt soon after the first failure, then one an hour, so a lasting failure is not retried every minute. */
    private function markPending(): void
    {
        $path = $this->pendingPath();
        $pending = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;
        $attempts = (is_array($pending) && is_int($pending['attempts'] ?? null) ? $pending['attempts'] : 0) + 1;
        $delay = $attempts === 1 ? self::FIRST_RETRY_SECONDS : self::RETRY_SECONDS;
        @file_put_contents($path, json_encode(['attempts' => $attempts, 'retry_at' => now()->getTimestamp() + $delay]), LOCK_EX);
    }

    private function pendingPath(): string
    {
        return $this->app->storagePath('framework/caches-pending.json');
    }

    /**
     * Deletes the cached configuration, events and routes, and the provider and package manifests (rebuilt by the
     * next start). Compiled views are left alone: they are checked against their template at each render.
     *
     * Plain PHP functions only: an update calls it while the application files are being replaced.
     *
     * @return list<string> the files that could not be deleted
     */
    public function clear(): array
    {
        $left = [];
        foreach ([$this->app->getCachedConfigPath(), $this->app->getCachedEventsPath(), $this->app->getCachedRoutesPath(), $this->app->getCachedServicesPath(), $this->app->getCachedPackagesPath()] as $path) {
            if (is_file($path) && ! @unlink($path) && is_file($path)) {
                $left[] = $path;
            }
        }

        return $left;
    }

    /**
     * Loads the classes warm() needs. An update or a rollback calls it before the files are replaced, so that warm()
     * never mixes classes of the running version with those of the version now on disk.
     */
    public function preload(): void
    {
        foreach ([
            Process::class, Log::class, Factory::class, PendingProcess::class,
            ProcessResult::class, ProcessTimedOutException::class,
            \Symfony\Component\Process\Process::class, UnixPipes::class,
            \Symfony\Component\Process\Exception\ProcessTimedOutException::class, EnvironmentFile::class, Dotenv::class,
        ] as $class) {
            class_exists($class);
        }
        Process::getFacadeRoot();
    }

    /** @return string|null the error, or null when the command succeeded */
    private function run(string $command): ?string
    {
        try {
            $result = Process::path($this->app->basePath())
                ->env($this->childEnvironment())
                ->timeout(300)
                ->run([$this->php->path(), 'artisan', $command, '--no-interaction']);
        } catch (Throwable $exception) {
            return $exception->getMessage();
        }
        if ($result->successful()) {
            return null;
        }
        $error = trim($result->errorOutput()) ?: trim($result->output());

        return $error !== '' ? $error : 'exit code '.$result->exitCode();
    }

    /** Removes what warm() may have written, so no half-built set of caches is ever used. */
    private function discard(): void
    {
        @unlink($this->app->getCachedConfigPath());
        $views = (string) config('view.compiled');
        foreach ($views !== '' ? (glob($views.'/*') ?: []) : [] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    /**
     * The child inherits the environment of this process, and the values that process loaded from the environment
     * file win over the file in the child too. A key whose value here differs from the file (the installer has just
     * rewritten it) is removed, so the child reads the file.
     *
     * @return array<string, false>
     */
    private function childEnvironment(): array
    {
        $environment = [];
        foreach ($this->environment->values() as $name => $value) {
            $loaded = $_ENV[$name] ?? getenv($name);
            if ($loaded !== false && $loaded !== $value) {
                $environment[$name] = false;
            }
        }

        return $environment;
    }

    private function firstLine(string $text): string
    {
        return mb_strimwidth(strtok($text, "\r\n") ?: $text, 0, 300, '…');
    }
}
