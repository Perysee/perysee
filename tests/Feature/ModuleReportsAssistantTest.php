<?php

namespace Tests\Feature;

use App\Analytics\Aggregation\Aggregator;
use App\Goals\CreateGoal;
use App\Goals\GoalDefinition;
use App\Installation\InstallationState;
use App\Models\Website;
use App\Modules\ModuleFailures;
use App\Modules\ModuleRegistry;
use App\Modules\ModuleScope;
use App\Modules\Reports\ModuleReports;
use App\Support\Integration\PlatformReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** The reads an assistant needs: names it may quote, the value of sales, and the tracking setup of the site. */
class ModuleReportsAssistantTest extends TestCase
{
    use RefreshDatabase;

    private Website $site;

    private int $sales;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $modules = $this->installationDirectory.'/modules';
        mkdir($modules);
        config(['perysee.modules_path' => $modules]);
        Cache::flush();
        foreach ([ModuleRegistry::class, ModuleFailures::class, ModuleScope::class] as $singleton) {
            app()->forgetInstance($singleton);
        }
        File::ensureDirectoryExists($modules.'/assistant');
        file_put_contents($modules.'/assistant/module.json', json_encode(['id' => 'assistant', 'name' => 'Assistant', 'version' => '1.0.0', 'core' => '0.1.0']));
        app(ModuleRegistry::class)->enable('assistant');

        $this->travelTo('2026-11-10 12:00:00');
        $this->site = Website::factory()->create(['tracking_mode' => 'sessions', 'timezone' => 'Europe/Paris', 'currency' => 'EUR', 'track_outbound' => true]);
        $this->sales = app(CreateGoal::class)($this->site, GoalDefinition::fromInput(['name' => 'Sales', 'type' => 'event', 'value' => 'purchase']));
        $this->traffic();
    }

    /** Sessions over a week, with sign-ups and purchases carrying a value and a product. */
    private function traffic(): void
    {
        $rows = [];
        foreach (range(1, 7) as $day) {
            foreach (range(0, 3) as $n) {
                $session = hash('sha256', "s{$day}-{$n}");
                $time = sprintf('2026-11-%02d 10:%02d:00', $day, $n);
                $source = ['google', 'direct'][$n % 2];
                $rows[] = $this->row($session, $time, 1, ['/', '/pricing', '/blog/pricing-guide', '/thank-you'][$n], $source);
                if ($n === 3) {
                    $rows[] = $this->row($session, $time, 2, '/thank-you', $source, 'purchase', 290_000, ['product' => $day % 2 ? 'formation' : 'ebook', 'payment' => 'card']);
                }
                if ($n === 1) {
                    $rows[] = $this->row($session, $time, 2, '/pricing', $source, 'signup');
                }
            }
        }
        DB::table('events')->insert($rows);
        app(Aggregator::class)->run();
    }

    private function row(string $session, string $time, int $type, string $path, string $source, ?string $name = null, ?int $value = null, ?array $props = null): array
    {
        return ['website_id' => $this->site->id, 'received_at' => Carbon::parse($time, 'UTC')->addSeconds($type)->toDateTimeString(), 'event_type' => $type, 'event_name' => $name, 'path' => $path,
            'tracking_mode' => 'sessions', 'session_key' => $session, 'country_code' => 'FR', 'geo_available' => true, 'device_type' => 'desktop', 'dimensions_available' => true, 'source_value' => $source, 'consent_given' => true,
            'event_value' => $value, 'event_props' => $props === null ? null : json_encode($props)];
    }

    private function reports(string $module = 'assistant'): ModuleReports
    {
        return app(ModuleReports::class)->for($module);
    }

    /** @return array{Carbon, Carbon} */
    private function week(): array
    {
        return [Carbon::parse('2026-11-01', 'Europe/Paris')->utc(), Carbon::parse('2026-11-08', 'Europe/Paris')->utc()];
    }

    public function test_event_names_are_the_received_names_largest_first_and_bounded(): void
    {
        [$from, $to] = $this->week();

        $names = $this->reports()->eventNames($this->site->id, $from, $to);

        $this->assertSame([['value' => 'purchase', 'count' => 7], ['value' => 'signup', 'count' => 7]], $names);
        $this->assertCount(1, $this->reports()->eventNames($this->site->id, $from, $to, 1));
    }

    public function test_paths_are_searched_among_the_seen_paths_without_wildcards_from_the_caller(): void
    {
        $this->assertSame(['/blog/pricing-guide', '/pricing'], array_column($this->reports()->searchPaths($this->site->id, 'pricing'), 'value'));
        $this->assertSame([], $this->reports()->searchPaths($this->site->id, '%'));
        $this->assertSame([], $this->reports()->searchPaths($this->site->id, '_'));
        $this->assertCount(4, $this->reports()->searchPaths($this->site->id, ''));
    }

    public function test_event_counts_say_how_many_times_each_name_arrived_and_whether_some_are_still_waiting(): void
    {
        DB::table('events')->insert($this->row(hash('sha256', 'late'), '2026-11-10 11:00:00', 2, '/thank-you', 'direct', 'purchase'));

        $counts = $this->reports()->eventCounts($this->site->id, ['purchase', 'begin_checkout'], Carbon::parse('2026-11-05', 'UTC'), Carbon::parse('2026-11-11', 'UTC'));

        $this->assertSame(['purchase' => 3, 'begin_checkout' => 0], $counts['counts']);
        $this->assertTrue($counts['pending']);
    }

    public function test_an_event_property_gives_the_count_and_the_value_of_each_value(): void
    {
        [$from, $to] = $this->week();

        $products = $this->reports()->eventProperty($this->site->id, 'purchase', 'product', $from, $to);

        $this->assertSame([
            ['value' => 'formation', 'count' => 4, 'amount' => 1160.0, 'valued' => 4],
            ['value' => 'ebook', 'count' => 3, 'amount' => 870.0, 'valued' => 3],
        ], $products);
    }

    public function test_a_goal_report_gives_the_amounts_and_the_breakdown_by_source(): void
    {
        [$from, $to] = $this->week();

        $report = $this->reports()->goalReport($this->site->id, $this->sales, $from, $to);

        $this->assertSame('EUR', $report['amounts']['currency']);
        $this->assertEquals(2030, $report['amounts']['total']);
        $this->assertSame(7, $report['amounts']['valued_hits']);
        $this->assertSame(['direct'], array_column($report['breakdown']['source'], 'value'));
        $this->assertSame([], $this->reports()->goalReport($this->site->id, 999, $from, $to));
    }

    public function test_the_tracking_setup_names_the_mode_the_options_the_snippet_and_the_reported_platform(): void
    {
        app(PlatformReport::class)->record($this->site, 'wordpress', '1.0.0', ['woocommerce' => true]);

        $setup = $this->reports()->trackingSetup($this->site->id);

        $this->assertSame('sessions', $setup['mode']);
        $this->assertSame(['outbound' => true, 'downloads' => false, 'not_found' => false], $setup['auto']);
        $this->assertSame('EUR', $setup['currency']);
        $this->assertStringContainsString('data-site="'.$this->site->public_id.'"', $setup['snippet']);
        $this->assertSame(['name' => 'wordpress', 'version' => '1.0.0', 'woocommerce' => true], array_intersect_key($setup['platform'], array_flip(['name', 'version', 'woocommerce'])));
    }

    public function test_nothing_is_read_for_a_module_outside_its_sites(): void
    {
        app(ModuleScope::class)->limitTo('assistant', []);
        [$from, $to] = $this->week();

        $this->assertSame([], $this->reports()->eventNames($this->site->id, $from, $to));
        $this->assertSame([], $this->reports()->searchPaths($this->site->id, 'pricing'));
        $this->assertSame([], $this->reports()->trackingSetup($this->site->id));
        $this->assertSame([], $this->reports()->eventProperty($this->site->id, 'purchase', 'product', $from, $to));
    }
}
