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

namespace Tests\Feature;

use App\Analytics\InstanceHealth;
use App\Installation\InstallationState;
use App\Mail\MailSettings;
use App\Models\User;
use App\Scheduling\CoreTasks;
use App\Updates\ReleaseFeed;
use App\Updates\UpdateNotifier;
use App\Updates\UpdatePolicy;
use App\Updates\UpdateStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AutomaticUpdatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->make(InstallationState::class)->exclusive(fn () => $this->app->make(InstallationState::class)->complete());
        config(['perysee.version' => '0.21.0', 'app.schedule_timezone' => 'UTC', 'perysee.module_catalog.enabled' => false]);
        // In the default window (03:00 to 05:00).
        Carbon::setTestNow(Carbon::parse('2026-12-14 03:10:00', 'UTC'));
        // The pass refreshes a stale release feed: never from the real GitHub, whose latest release changes.
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function release(string $tag): array
    {
        return ['tag_name' => $tag, 'draft' => false, 'published_at' => '2026-12-13T10:00:00Z', 'html_url' => "https://github.com/Perysee/perysee/releases/tag/{$tag}", 'assets' => [
            ['name' => 'perysee.zip', 'browser_download_url' => "https://github.com/Perysee/perysee/releases/download/{$tag}/perysee.zip"],
            ['name' => 'SHA256SUMS', 'browser_download_url' => "https://github.com/Perysee/perysee/releases/download/{$tag}/SHA256SUMS"],
        ]];
    }

    private function published(string $tag): void
    {
        $this->app->forgetInstance(Factory::class);
        Http::clearResolvedInstance(Factory::class);
        Http::fake(['api.github.com/*' => Http::response($this->release($tag))]);
        $this->app->make(ReleaseFeed::class)->refresh();
    }

    private function mailConfigured(): void
    {
        app(MailSettings::class)->save(['enabled' => true, 'host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'starttls', 'username' => 'mailer', 'password' => 'a-long-enough-password', 'from_address' => 'noreply@example.com', 'from_name' => 'Acme']);
    }

    /** @return list<array{to: string, subject: string, level: string}> */
    private function queuedMail(): array
    {
        return DB::table('outgoing_mail')->orderBy('id')->get()->map(fn ($row): array => ['to' => $row->recipient, 'subject' => json_decode($row->payload, true)['subject'], 'level' => json_decode($row->payload, true)['level']])->all();
    }

    private function requested(): ?array
    {
        return app(UpdateStatus::class)->requested();
    }

    public function test_a_patch_release_is_requested_alone_in_the_window_and_only_once(): void
    {
        $this->published('v0.21.1');

        $this->artisan('perysee:update:auto')->assertSuccessful();

        $this->assertSame('v0.21.1', $this->requested()['tag']);
        $this->assertNull($this->requested()['user']);
        $this->assertTrue($this->requested()['automatic']);
        $this->assertSame('auto', $this->requested()['dump']);

        // The scheduler takes the request; if it fails, the version is not asked for again.
        app(UpdateStatus::class)->clearRequest();
        app(UpdateStatus::class)->put('failed', ['finished_at' => now('UTC')->toIso8601String(), 'message' => 'Pre-flight failed.']);
        $this->artisan('perysee:update:auto')->assertSuccessful();
        $this->assertNull($this->requested());
    }

    public function test_nothing_is_requested_outside_the_window_for_a_minor_release_or_when_turned_off(): void
    {
        $this->published('v0.22.0');
        $this->artisan('perysee:update:auto')->assertSuccessful();
        $this->assertNull($this->requested(), 'A minor release needs the minor mode.');

        $this->published('v0.21.2');
        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00:00', 'UTC'));
        $this->artisan('perysee:update:auto')->assertSuccessful();
        $this->assertNull($this->requested(), 'Outside the window.');

        Carbon::setTestNow(Carbon::parse('2026-12-14 03:10:00', 'UTC'));
        app(UpdatePolicy::class)->save('off', 3, []);
        $this->artisan('perysee:update:auto')->assertSuccessful();
        $this->assertNull($this->requested(), 'Turned off.');

        app(UpdatePolicy::class)->save('minor', 3, []);
        $this->published('v0.22.0');
        $this->artisan('perysee:update:auto')->assertSuccessful();
        $this->assertSame('v0.22.0', $this->requested()['tag']);
    }

    public function test_an_image_instance_a_running_update_or_a_pending_request_is_left_alone(): void
    {
        $this->published('v0.21.1');
        config(['perysee.install_mode' => 'docker']);
        $this->artisan('perysee:update:auto')->assertSuccessful();
        $this->assertNull($this->requested());

        config(['perysee.install_mode' => null]);
        app(UpdateStatus::class)->begin(['step' => 'download']);
        $this->artisan('perysee:update:auto')->assertSuccessful();
        $this->assertNull($this->requested());
        $this->assertFalse(app(UpdatePolicy::class)->attempted('core', '0.21.1'), 'Not counted as an attempt.');
    }

    public function test_a_stale_release_feed_is_asked_again_before_deciding(): void
    {
        Http::fake(['api.github.com/*' => Http::response($this->release('v0.21.3'))]);
        app(InstanceHealth::class)->put(ReleaseFeed::STATE, ['checked_at' => now('UTC')->subDays(3)->toIso8601String(), 'latest' => null, 'error' => null]);

        $this->artisan('perysee:update:auto')->assertSuccessful();

        $this->assertSame('v0.21.3', $this->requested()['tag']);
    }

    public function test_outside_the_window_the_pass_costs_at_most_two_reads(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00:00', 'UTC'));
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $this->artisan('perysee:update:auto')->assertSuccessful();

        $this->assertLessThanOrEqual(2, count($queries), implode(' | ', $queries));
    }

    public function test_the_task_runs_four_times_an_hour(): void
    {
        $task = app(CoreTasks::class)->find('perysee:update:auto');

        $this->assertNotNull($task);
        $this->assertSame('6,24,36,54 * * * *', $task->expression);
    }

    public function test_administrators_are_told_once_per_new_version_by_mail_and_on_the_chosen_channels(): void
    {
        $this->mailConfigured();
        User::factory()->create(['is_admin' => true, 'email' => 'admin@example.com']);
        User::factory()->create(['is_admin' => false, 'email' => 'member@example.com']);
        app(UpdatePolicy::class)->save('patch', 3, [['key' => 'core.mail', 'target' => 'ops@example.com'], ['key' => 'core.mail', 'target' => 'ADMIN@example.com']]);
        Http::fake(['api.github.com/*' => Http::response($this->release('v0.21.1'))]);

        $this->artisan('perysee:update:check')->assertSuccessful();
        $this->artisan('perysee:update:check')->assertSuccessful();

        $mail = $this->queuedMail();
        $this->assertSame(['admin@example.com', 'ops@example.com'], array_column($mail, 'to'));
        $this->assertStringContainsString('0.21.1 is available', $mail[0]['subject']);
        $this->assertStringContainsString('installed automatically', json_decode(DB::table('outgoing_mail')->first()->payload, true)['body']);

        $this->published('v0.22.0');
        $this->assertSame(1, app(UpdateNotifier::class)->announce());
        $this->assertCount(4, $this->queuedMail());
        $this->assertStringContainsString('Install it from Settings > Updates', json_decode(DB::table('outgoing_mail')->orderByDesc('id')->first()->payload, true)['body']);
    }

    public function test_without_mail_settings_nothing_is_queued_and_nothing_fails(): void
    {
        User::factory()->create(['is_admin' => true]);
        Http::fake(['api.github.com/*' => Http::response($this->release('v0.21.1'))]);

        $this->artisan('perysee:update:check')->assertSuccessful();

        $this->assertSame([], $this->queuedMail());
    }

    public function test_the_outcome_of_a_recent_update_is_told_once_and_an_old_one_never(): void
    {
        $this->mailConfigured();
        // No newer release: only the outcome is told.
        Http::fake(['api.github.com/*' => Http::response($this->release('v0.21.0'))]);
        User::factory()->create(['is_admin' => true, 'email' => 'admin@example.com']);
        app(UpdateStatus::class)->put('needs_attention', ['finished_at' => now('UTC')->subHours(2)->toIso8601String(), 'message' => 'Migrations ran before the failure.']);

        $this->artisan('perysee:update:auto')->assertSuccessful();
        $this->artisan('perysee:update:auto')->assertSuccessful();

        $mail = $this->queuedMail();
        $this->assertCount(1, $mail);
        $this->assertSame('critical', $mail[0]['level']);
        $this->assertStringContainsString('needs attention', $mail[0]['subject']);

        app(UpdateStatus::class)->put('succeeded', ['to' => '0.21.1', 'finished_at' => now('UTC')->subDays(3)->toIso8601String(), 'message' => 'Updated from 0.21.0 to 0.21.1.']);
        $this->artisan('perysee:update:auto')->assertSuccessful();
        $this->assertCount(1, $this->queuedMail());
    }

    public function test_the_settings_are_saved_by_administrators_only_and_checked(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create(['is_admin' => false]);

        $this->actingAs($member)->put('/settings/updates/policy', ['mode' => 'minor', 'hour' => 2])->assertForbidden();

        $this->actingAs($admin)->from('/settings/updates')->put('/settings/updates/policy', ['mode' => 'sometimes', 'hour' => 25, 'channels' => [['key' => 'nobody.channel', 'target' => 'x']]])
            ->assertSessionHasErrors(['mode', 'hour', 'channels.0.key']);
        $this->actingAs($admin)->from('/settings/updates')->put('/settings/updates/policy', ['mode' => 'minor', 'hour' => 2, 'channels' => [['key' => 'core.mail', 'target' => 'not an address']]])
            ->assertSessionHasErrors(['channels.0.target']);

        $this->actingAs($admin)->from('/settings/updates')->put('/settings/updates/policy', ['mode' => 'minor', 'hour' => 2, 'channels' => [['key' => 'core.mail', 'target' => 'ops@example.com']]])
            ->assertRedirect('/settings/updates')->assertSessionHasNoErrors();

        $this->assertSame(['mode' => 'minor', 'hour' => 2, 'channels' => [['key' => 'core.mail', 'target' => 'ops@example.com']]], array_intersect_key(app(UpdatePolicy::class)->settings(), array_flip(['mode', 'hour', 'channels'])));
    }

    public function test_an_imposed_mode_is_kept_when_the_page_saves(): void
    {
        config(['perysee.update.auto' => 'off']);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->from('/settings/updates')->put('/settings/updates/policy', ['mode' => 'minor', 'hour' => 4])->assertSessionHasNoErrors();

        $this->assertSame('off', app(UpdatePolicy::class)->mode());
        $this->assertSame(4, app(UpdatePolicy::class)->hour());
    }

    public function test_the_updates_page_shows_the_settings_and_the_badge_shows_a_new_version_to_administrators_only(): void
    {
        Http::fake(['api.github.com/*' => Http::response($this->release('v0.21.1'))]);
        $this->artisan('perysee:update:check')->assertSuccessful();
        $admin = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create(['is_admin' => false]);

        $this->actingAs($admin)->get('/settings/updates')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('automaticUpdates.mode', 'patch')
            ->where('automaticUpdates.hour', 3)
            ->where('automaticUpdates.forced', false)
            ->where('adminUpdates', ['core' => '0.21.1', 'modules' => 0])
            ->where('links', fn ($links): bool => $links['settings.updates.policy'] === '/settings/updates/policy'));

        $this->actingAs($member)->get('/sites')->assertOk()->assertInertia(fn (Assert $page) => $page->where('adminUpdates', null));

        // Once installed, the kept summary no longer counts it.
        config(['perysee.version' => '0.21.1']);
        $this->actingAs($admin)->get('/sites')->assertOk()->assertInertia(fn (Assert $page) => $page->where('adminUpdates', ['core' => null, 'modules' => 0]));
    }
}
