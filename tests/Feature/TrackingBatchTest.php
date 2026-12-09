<?php

namespace Tests\Feature;

use App\Analytics\Aggregation\Aggregator;
use App\Analytics\Ingestion\ProbeToken;
use App\Installation\InstallationState;
use App\Models\Website;
use App\Support\Coordination;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Lueur groups its sends (ADR 015): the collector takes one v1 object, as always, or a list of 1 to 20 of them for
 * one site, stored in one transaction and one insert, each element checked on its own.
 */
class TrackingBatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function item(Website $site, array $extra = []): array
    {
        return array_merge(['v' => 1, 'site' => $site->public_id, 'type' => 'pageview', 'mode' => $site->tracking_mode ?? 'pageviews', 'host' => $site->domain, 'path' => '/', 'consent' => true], $extra);
    }

    private function send(Website $site, mixed $body, ?string $origin = null): TestResponse
    {
        return $this->call('POST', '/api/collect', server: ['CONTENT_TYPE' => 'text/plain;charset=UTF-8', 'HTTP_ORIGIN' => $origin ?? 'https://'.$site->domain], content: is_string($body) ? $body : json_encode($body));
    }

    /** @return list<string> */
    private function statements(callable $work): array
    {
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });
        $work();

        return array_values(array_filter($queries, fn (string $sql): bool => ! preg_match('/^(begin|commit|rollback|savepoint|release)/', $sql)));
    }

    public function test_a_valid_batch_is_one_transaction_one_site_read_and_one_insert(): void
    {
        $site = Website::factory()->create(['first_collected_at' => now('UTC')]);
        $transactions = 0;
        Event::listen(TransactionBeginning::class, function () use (&$transactions): void {
            $transactions++;
        });

        $statements = $this->statements(fn () => $this->send($site, [$this->item($site, ['path' => '/a']), $this->item($site, ['path' => '/b']), $this->item($site, ['type' => 'event', 'event_name' => 'signup', 'value' => 5])])->assertNoContent()->assertHeader('Access-Control-Allow-Origin', '*'));

        $this->assertSame(1, $transactions);
        $this->assertCount(2, $statements, implode(' | ', $statements));
        $this->assertStringContainsString('websites', $statements[0]);
        $this->assertStringStartsWith('insert into', $statements[1]);
        $this->assertSame(['/a', '/b', '/'], DB::table('events')->orderBy('id')->pluck('path')->all());
        $this->assertSame(5000, (int) DB::table('events')->where('event_type', 2)->value('event_value'));
    }

    public function test_a_single_element_list_is_accepted_like_the_object(): void
    {
        $site = Website::factory()->create();

        $this->send($site, [$this->item($site)])->assertNoContent();

        $this->assertDatabaseCount('events', 1);
        $this->assertNotNull($site->fresh()->first_collected_at);
    }

    public function test_an_invalid_element_is_dropped_and_counted_and_the_others_are_kept(): void
    {
        $site = Website::factory()->create(['consent_required' => true]);
        $before = app(Coordination::class)->failures('collection_rejections');

        $this->send($site, [
            $this->item($site, ['path' => '/kept']),
            $this->item($site, ['type' => 'bogus']),
            $this->item($site, ['email' => 'private@example.com']),
            $this->item($site, ['host' => 'elsewhere.example']),
            $this->item($site, ['consent' => false]),
            $this->item($site, ['mode' => 'sessions', 'session' => str_repeat('a', 32)]),
            $this->item($site, ['path' => '/'.str_repeat('x', 4200)]),
            'not an object',
        ])->assertNoContent();

        $this->assertSame(['/kept'], DB::table('events')->pluck('path')->all());
        $this->assertSame($before + 7, app(Coordination::class)->failures('collection_rejections'));
        $causes = DB::table('collection_diagnostics')->where('website_id', $site->id)->pluck('hits', 'cause')->map(fn ($hits) => (int) $hits)->all();
        $this->assertSame(['consent_missing' => 1, 'domain_not_allowed' => 1, 'invalid_payload' => 4, 'mode_mismatch' => 1], collect($causes)->sortKeys()->all());
    }

    public function test_excluded_paths_are_dropped_element_by_element(): void
    {
        $site = Website::factory()->create(['excluded_paths' => ['/admin*']]);

        $this->send($site, [$this->item($site, ['path' => '/admin/users']), $this->item($site, ['path' => '/pricing'])])->assertNoContent();

        $this->assertSame(['/pricing'], DB::table('events')->pluck('path')->all());
    }

    public function test_a_batch_whose_elements_are_all_refused_answers_with_the_refusal(): void
    {
        $site = Website::factory()->create();

        $this->send($site, [$this->item($site, ['host' => 'elsewhere.example'])])->assertForbidden()->assertHeader('Access-Control-Allow-Origin', '*');

        $this->assertDatabaseCount('events', 0);
    }

    public function test_a_batch_for_several_sites_is_refused_whole(): void
    {
        $site = Website::factory()->create();
        $other = Website::factory()->create(['domain' => $site->domain, 'allowed_domains' => $site->allowed_domains]);

        $this->send($site, [$this->item($site), $this->item($other)])->assertUnprocessable()->assertHeader('Access-Control-Allow-Origin', '*');

        $this->assertDatabaseCount('events', 0);
    }

    public function test_a_batch_from_a_domain_that_is_not_allowed_is_refused_whole(): void
    {
        $site = Website::factory()->create();

        $this->send($site, [$this->item($site, ['host' => 'elsewhere.example']), $this->item($site, ['host' => 'elsewhere.example'])], 'https://elsewhere.example')->assertForbidden();

        $this->assertDatabaseCount('events', 0);
    }

    public function test_more_than_twenty_elements_or_none_are_refused(): void
    {
        $site = Website::factory()->create();

        $this->send($site, array_fill(0, 21, $this->item($site)))->assertUnprocessable();
        $this->send($site, [])->assertUnprocessable();
        $this->send($site, array_fill(0, 20, $this->item($site)))->assertNoContent();

        $this->assertDatabaseCount('events', 20);
    }

    public function test_a_batch_body_is_limited_to_32_kib(): void
    {
        $site = Website::factory()->create();
        $body = json_encode(array_fill(0, 20, $this->item($site, ['path' => '/'.str_repeat('p', 500), 'ref' => 'https://'.str_repeat('r', 1200).'.example'])));
        $this->assertGreaterThan(32768, strlen($body));

        $this->send($site, $body)->assertStatus(413)->assertHeader('Access-Control-Allow-Origin', '*');

        $this->assertDatabaseCount('events', 0);
    }

    public function test_the_quota_counts_each_element_and_refuses_the_whole_batch(): void
    {
        config(['perysee.collect.rate_limit' => ['max_attempts' => 5, 'decay_seconds' => 30]]);
        $site = Website::factory()->create();

        $this->send($site, array_fill(0, 3, $this->item($site)))->assertNoContent();
        $this->send($site, array_fill(0, 3, $this->item($site)))->assertStatus(429)->assertHeader('Retry-After', '30')->assertHeader('Access-Control-Allow-Origin', '*');
        $this->assertDatabaseCount('events', 3);

        $this->send($site, array_fill(0, 2, $this->item($site)))->assertNoContent();
        $this->assertDatabaseCount('events', 5);
    }

    public function test_the_quota_is_asked_once_with_the_number_of_kept_elements(): void
    {
        $site = Website::factory()->create();
        $calls = [];
        $this->app->instance(Coordination::class, new class($calls) implements Coordination
        {
            public function __construct(private array &$calls) {}

            public function throttle(string $key, int $maxAttempts, int $decaySeconds, int $hits = 1): bool
            {
                if (str_starts_with($key, 'collect:')) {
                    $this->calls[] = $hits;
                }

                return true;
            }

            public function failure(string $name): void {}

            public function failures(string $name): int
            {
                return 0;
            }
        });

        $this->send($site, [$this->item($site), $this->item($site, ['type' => 'bogus']), $this->item($site)])->assertNoContent();

        $this->assertSame([2], $calls);
    }

    public function test_age_moves_the_reception_back_and_is_bounded(): void
    {
        Carbon::setTestNow('2026-12-09 10:05:00');
        $site = Website::factory()->create();

        $this->send($site, [$this->item($site, ['path' => '/late', 'age' => 120]), $this->item($site, ['path' => '/now'])])->assertNoContent();
        $this->send($site, $this->item($site, ['path' => '/object', 'age' => 900]))->assertNoContent();
        $this->send($site, $this->item($site, ['age' => 901]))->assertUnprocessable();
        $this->send($site, $this->item($site, ['age' => -1]))->assertUnprocessable();
        $this->send($site, $this->item($site, ['age' => 1.5]))->assertUnprocessable();

        $received = DB::table('events')->pluck('received_at', 'path')->map(fn ($at) => substr($at, 0, 19))->all();
        $this->assertSame(['/late' => '2026-12-09 10:03:00', '/now' => '2026-12-09 10:05:00', '/object' => '2026-12-09 09:50:00'], $received);
    }

    public function test_a_session_seen_earlier_through_a_late_element_moves_to_the_earlier_hour(): void
    {
        Carbon::setTestNow('2026-12-09 10:05:00');
        $site = Website::factory()->create(['tracking_mode' => 'sessions', 'consent_required' => false, 'timezone' => 'UTC']);
        $session = str_repeat('c', 32);
        $this->send($site, $this->item($site, ['path' => '/second', 'session' => $session, 'consent' => false]))->assertNoContent();
        app(Aggregator::class)->run();
        $this->assertSame(1, (int) DB::table('stats_hourly')->where('bucket_start', '2026-12-09 10:00:00')->value('sessions'));

        Carbon::setTestNow('2026-12-09 10:06:00');
        $this->send($site, [$this->item($site, ['path' => '/first', 'session' => $session, 'consent' => false, 'age' => 600])])->assertNoContent();
        app(Aggregator::class)->run();

        $this->assertSame(0, (int) DB::table('stats_hourly')->where('bucket_start', '2026-12-09 10:00:00')->value('sessions'));
        $this->assertSame(1, (int) DB::table('stats_hourly')->where('bucket_start', '2026-12-09 09:00:00')->value('sessions'));
        $this->assertSame(1, (int) DB::table('stats_daily')->sum('sessions'));
        $this->assertSame(2, (int) DB::table('stats_daily')->sum('pageviews'));
        $this->assertSame('2026-12-09 09:56:00', substr((string) DB::table('measured_sessions')->value('first_seen_at'), 0, 19));
    }

    public function test_truncations_and_duplicates_are_reported_for_the_whole_batch(): void
    {
        $site = Website::factory()->create();
        $event = fn (array $extra) => $this->item($site, ['type' => 'event', 'event_name' => 'purchase'] + $extra);

        $first = $this->send($site, [$event(['props' => ['email' => 'x']]), $event(['props' => ['ok' => 'fine', 'password' => 'y']]), $event(['id' => 'order-1'])])->assertNoContent();
        $first->assertHeader('X-Perysee-Truncated');
        $this->assertStringStartsWith('props=2;', $first->headers->get('X-Perysee-Truncated'));
        $first->assertHeaderMissing('X-Perysee-Duplicate');

        $second = $this->send($site, [$event(['id' => 'order-1']), $event([])])->assertNoContent()->assertHeader('X-Perysee-Duplicate', 'order');
        $exposed = array_map('trim', explode(',', (string) $second->headers->get('Access-Control-Expose-Headers')));
        $this->assertContains('X-Perysee-Duplicate', $exposed);
        $this->assertContains('Retry-After', $exposed);
        $this->assertSame(4, DB::table('events')->count());
    }

    public function test_a_database_failure_stores_nothing_of_the_batch(): void
    {
        $site = Website::factory()->create();
        DB::shouldReceive('table')->with('events')->andThrow(new \RuntimeException('private SQL failure'));

        $this->send($site, [$this->item($site), $this->item($site)])->assertStatus(503)->assertHeader('Retry-After', '60')->assertDontSee('private SQL failure');
    }

    public function test_a_probe_is_never_a_batch(): void
    {
        $site = Website::factory()->create();
        $token = app(ProbeToken::class)->issue($site->public_id)['token'];

        $this->call('POST', '/api/collect', server: ['CONTENT_TYPE' => 'text/plain', 'HTTP_ORIGIN' => 'https://'.$site->domain, 'HTTP_X_PERYSEE_PROBE' => $token], content: json_encode([$this->item($site)]))
            ->assertNoContent()->assertHeaderMissing('X-Perysee-Probe');

        $this->assertDatabaseCount('events', 1);
        $this->assertSame(0, DB::table('collection_diagnostics')->where('cause', 'probe_ok')->count());
    }
}
