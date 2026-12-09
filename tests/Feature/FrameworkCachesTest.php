<?php

namespace Tests\Feature;

use App\Support\CliPhp;
use App\Support\FrameworkCaches;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Process as SymfonyProcess;
use Tests\TestCase;

class FrameworkCachesTest extends TestCase
{
    private function caches(): FrameworkCaches
    {
        return $this->app->make(FrameworkCaches::class);
    }

    /** A copy of the bootstrap folders in a temporary tree, so no test ever writes next to the real instance. */
    private function temporaryBase(): string
    {
        $base = $this->installationDirectory.'/base';
        mkdir($base.'/bootstrap/cache/phpunit', 0755, true);
        mkdir($base.'/storage/framework/views', 0755, true);
        $this->app->setBasePath($base);
        config(['view.compiled' => $base.'/storage/framework/views']);

        return $base;
    }

    public function test_nothing_is_built_outside_production(): void
    {
        Process::fake();

        foreach (['local', 'testing', 'staging'] as $environment) {
            $this->app['env'] = $environment;
            $this->assertFalse($this->caches()->warm());
        }

        Process::assertNothingRan();
    }

    public function test_in_production_the_configuration_and_the_views_are_cached_by_the_command_line_php(): void
    {
        $this->app['env'] = 'production';
        $ran = [];
        Process::fake(function (PendingProcess $process) use (&$ran) {
            $ran[] = [$process->command, $process->path];

            return Process::result();
        });

        $this->assertTrue($this->caches()->warm());

        $php = $this->app->make(CliPhp::class)->path();
        $this->assertSame([
            [[$php, 'artisan', 'config:cache', '--no-interaction'], base_path()],
            [[$php, 'artisan', 'view:cache', '--no-interaction'], base_path()],
        ], $ran);
    }

    public function test_a_failure_removes_what_was_written_is_logged_and_never_throws(): void
    {
        $base = $this->temporaryBase();
        $this->app['env'] = 'production';
        file_put_contents($base.'/storage/framework/views/stale.php', '<?php');
        Process::fake(function (PendingProcess $process) {
            if (in_array('config:cache', $process->command, true)) {
                file_put_contents($this->app->getCachedConfigPath(), '<?php return [];');

                return Process::result();
            }

            return Process::result(errorOutput: "View [broken] could not be compiled.\nStack trace", exitCode: 1);
        });
        Log::spy();
        $lines = [];

        $built = $this->caches()->warm(function (string $line) use (&$lines): void {
            $lines[] = $line;
        });

        $this->assertFalse($built);
        $this->assertFileDoesNotExist($this->app->getCachedConfigPath());
        $this->assertFileDoesNotExist($base.'/storage/framework/views/stale.php');
        $this->assertCount(1, $lines);
        $this->assertStringContainsString('view:cache', $lines[0]);
        $this->assertStringContainsString('View [broken] could not be compiled.', $lines[0]);
        $this->assertStringNotContainsString('Stack trace', $lines[0]);
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => str_contains($message, 'framework caches') && $context['command'] === 'view:cache');
    }

    public function test_a_process_that_cannot_start_counts_as_a_failure(): void
    {
        $this->temporaryBase();
        $this->app['env'] = 'production';
        Process::fake(fn () => throw new \RuntimeException('proc_open is disabled'));
        Log::spy();

        $this->assertFalse($this->caches()->warm());
        $this->assertFileDoesNotExist($this->app->getCachedConfigPath());
    }

    public function test_clearing_removes_the_cached_configuration_events_routes_and_manifests(): void
    {
        $base = $this->temporaryBase();
        $app = $this->app;
        $files = [$app->getCachedConfigPath(), $app->getCachedEventsPath(), $app->getCachedRoutesPath(), $app->getCachedServicesPath(), $app->getCachedPackagesPath()];
        foreach ($files as $file) {
            file_put_contents($file, '<?php return [];');
        }
        file_put_contents($base.'/storage/framework/views/kept.php', '<?php');

        $this->assertSame([], $this->caches()->clear());

        foreach ($files as $file) {
            $this->assertFileDoesNotExist($file);
        }
        $this->assertFileExists($base.'/storage/framework/views/kept.php');
    }

    public function test_the_child_reads_the_environment_file_rather_than_values_loaded_before_it_was_rewritten(): void
    {
        $this->app['env'] = 'production';
        file_put_contents(config('perysee.environment_path'), "PERYSEE_STALE_TEST=new\nPERYSEE_SAME_TEST=same\nPERYSEE_UNSET_TEST=file\n");
        putenv('PERYSEE_STALE_TEST=old');
        putenv('PERYSEE_SAME_TEST=same');
        $environments = [];
        Process::fake(function (PendingProcess $process) use (&$environments) {
            $environments[] = $process->environment;

            return Process::result();
        });

        try {
            $this->caches()->warm();
        } finally {
            putenv('PERYSEE_STALE_TEST');
            putenv('PERYSEE_SAME_TEST');
        }

        $this->assertCount(2, $environments);
        $this->assertSame(['PERYSEE_STALE_TEST' => false], $environments[0]);
    }

    /**
     * The real configuration, events and views, cached by the real commands into temporary paths.
     *
     * @param  array<string, string>  $environment
     */
    private function runCommand(string $command, array $environment): SymfonyProcess
    {
        $process = new SymfonyProcess([PHP_BINARY, base_path('artisan'), $command, '--no-interaction'], base_path(), $environment);
        $process->setTimeout(120);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());

        return $process;
    }

    public function test_the_real_configuration_can_be_cached_and_loaded_again(): void
    {
        $path = $this->installationDirectory.'/config.php';

        $this->runCommand('config:cache', ['APP_CONFIG_CACHE' => $path]);

        $cached = require $path;
        $this->assertSame(config('perysee.version'), $cached['perysee']['version']);
        $this->assertSame(array_keys(config('perysee')), array_keys($cached['perysee']));
        $this->assertFileDoesNotExist(base_path('bootstrap/cache/config.php'));
    }

    /**
     * ADR 014: nothing is discovered (there is no app/Listeners), and module listeners go through the DomainEvents
     * bus at boot, never through the framework's listener list, so event:cache would only cache an empty list.
     */
    public function test_event_discovery_has_nothing_to_cache(): void
    {
        $path = $this->installationDirectory.'/events.php';

        $this->runCommand('event:cache', ['APP_EVENTS_CACHE' => $path]);

        $cached = require $path;
        $this->assertSame([], array_filter($cached), 'Listeners are now discovered: reconsider event:cache in FrameworkCaches (ADR 014).');
        $this->assertDirectoryDoesNotExist(app_path('Listeners'));
        $this->assertFileDoesNotExist(base_path('bootstrap/cache/events.php'));
    }

    public function test_every_view_compiles(): void
    {
        $path = $this->installationDirectory.'/views';
        mkdir($path);

        $this->runCommand('view:cache', ['VIEW_COMPILED_PATH' => $path]);

        $this->assertNotEmpty(glob($path.'/*.php'));
    }

    /**
     * phpunit.xml points the framework caches at a folder that does not exist: a developer instance whose
     * configuration is cached (with its real database) must never be what the tests run against.
     */
    public function test_the_tests_never_load_the_cached_configuration_of_an_instance(): void
    {
        $this->assertSame(base_path('bootstrap/cache/phpunit/config.php'), $this->app->getCachedConfigPath());
        $this->assertSame(base_path('bootstrap/cache/phpunit/events.php'), $this->app->getCachedEventsPath());
        $this->assertSame(base_path('bootstrap/cache/phpunit/routes.php'), $this->app->getCachedRoutesPath());
        $this->assertFalse($this->app->make('config_loaded_from_cache'));

        // The same bootstrap as the test application, on a tree whose default cache holds another configuration.
        $base = $this->installationDirectory.'/instance';
        mkdir($base.'/bootstrap/cache', 0755, true);
        mkdir($base.'/config');
        file_put_contents($base.'/bootstrap/cache/config.php', "<?php return ['app' => ['name' => 'Cached instance'], 'database' => ['default' => 'mariadb']];");
        file_put_contents($base.'/config/app.php', "<?php return ['name' => 'From the files'];");
        $fresh = new Application($base);
        try {
            (new LoadConfiguration)->bootstrap($fresh);
        } finally {
            Container::setInstance($this->app);
        }

        $this->assertSame('From the files', $fresh['config']->get('app.name'));
        $this->assertFalse($fresh->make('config_loaded_from_cache'));
    }

    private function pendingMarker(): string
    {
        $base = $this->temporaryBase();
        $this->app->useStoragePath($base.'/storage');

        return $base.'/storage/framework/caches-pending.json';
    }

    public function test_a_failed_build_is_left_pending_for_the_scheduler_and_retried_after_a_minute(): void
    {
        $marker = $this->pendingMarker();
        $this->app['env'] = 'production';
        $this->freezeTime();
        Process::fake(fn () => throw new \RuntimeException('The Process class relies on proc_open, which is not available on your PHP installation.'));

        $this->assertFalse($this->caches()->warm());

        $this->assertFileExists($marker);
        Process::fake();
        $this->caches()->warmIfPending();
        Process::assertNothingRan();

        $this->travel(61)->seconds();
        $this->caches()->warmIfPending();
        Process::assertRanTimes(fn (PendingProcess $process) => true, 2);
        $this->assertFileDoesNotExist($marker);
    }

    public function test_a_pending_build_that_fails_again_waits_an_hour(): void
    {
        $marker = $this->pendingMarker();
        $this->app['env'] = 'production';
        $this->freezeTime();
        Process::fake(fn () => Process::result(errorOutput: 'broken', exitCode: 1));
        Log::spy();

        $this->caches()->warm();
        $this->travel(61)->seconds();
        $this->caches()->warmIfPending();
        $this->travel(30)->minutes();
        $this->caches()->warmIfPending();

        Process::assertRanTimes(fn (PendingProcess $process) => true, 2);
        $this->travel(31)->minutes();
        $this->caches()->warmIfPending();
        Process::assertRanTimes(fn (PendingProcess $process) => true, 3);
        $this->assertFileExists($marker);
    }

    public function test_nothing_is_pending_outside_production_and_a_successful_build_clears_the_mark(): void
    {
        $marker = $this->pendingMarker();
        Process::fake();
        $this->app['env'] = 'local';
        $this->caches()->warm();
        $this->assertFileDoesNotExist($marker);

        file_put_contents($marker, json_encode(['attempts' => 1, 'retry_at' => 0]));
        $this->caches()->warmIfPending();
        Process::assertNothingRan();

        $this->app['env'] = 'production';
        $this->assertTrue($this->caches()->warm());
        $this->assertFileDoesNotExist($marker);
    }
}
