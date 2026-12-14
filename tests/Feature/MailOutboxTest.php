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

namespace Tests\Feature;

use App\Analytics\InstanceHealth;
use App\Installation\InstallationState;
use App\Mail\InstanceMailer;
use App\Mail\MailNotSent;
use App\Mail\MailSettings;
use App\Mail\ModuleNotificationMail;
use App\Mail\Outbox\MailTypes;
use App\Mail\Outbox\Outbox;
use App\Mail\Outbox\OutboxDelivery;
use App\Models\User;
use App\Modules\Notifications\Notification;
use App\Modules\Notifications\NotificationChannels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Tests\TestCase;

final class MailOutboxTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-long-enough-smtp-password';

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        Carbon::setTestNow(Carbon::parse('2026-12-11 10:00:00', 'UTC'));
        app(MailSettings::class)->save(['enabled' => true, 'host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'starttls', 'username' => 'mailer', 'password' => self::PASSWORD, 'from_address' => 'noreply@example.com', 'from_name' => 'Acme']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function note(string $subject = 'Traffic drop'): Notification
    {
        return new Notification($subject, 'Visits fell by 60 %.', 'warning', '/sites/1');
    }

    private function outbox(): Outbox
    {
        return app(Outbox::class);
    }

    private function pass(): array
    {
        return app(OutboxDelivery::class)->run(20);
    }

    /** Every send fails with $category, and the number of attempts is counted. */
    private function failingWith(string $category): \ArrayObject
    {
        $calls = new \ArrayObject;
        $this->mock(InstanceMailer::class, function ($mock) use ($category, $calls): void {
            $mock->shouldReceive('send')->andReturnUsing(function (string $to) use ($category, $calls): void {
                $calls[] = $to;
                throw new MailNotSent($category);
            });
        });

        return $calls;
    }

    public function test_a_queued_notification_is_sent_by_the_next_pass_and_stores_no_credential(): void
    {
        Mail::fake();

        $this->assertTrue($this->outbox()->queueNotification('alerts', 'ops@example.com', $this->note()));
        Mail::assertNothingSent();
        $row = DB::table('outgoing_mail')->sole();
        $this->assertSame(['pending', 'alerts', 'core.notification'], [$row->status, $row->module, $row->type]);

        $this->assertSame(1, $this->pass()['sent']);

        Mail::assertSent(ModuleNotificationMail::class, fn ($mail): bool => $mail->hasTo('ops@example.com') && $mail->hasSubject('[Warning] Traffic drop'));
        $row = DB::table('outgoing_mail')->sole();
        $this->assertSame('sent', $row->status);
        $this->assertNotNull($row->sent_at);
        $this->assertStringNotContainsString(self::PASSWORD, json_encode(DB::table('outgoing_mail')->get(), JSON_THROW_ON_ERROR));
    }

    public function test_the_idempotency_key_prevents_a_second_message(): void
    {
        $this->assertTrue($this->outbox()->queueNotification('reports', 'ops@example.com', $this->note(), 'reports:1:2026-W49'));
        $this->assertFalse($this->outbox()->queueNotification('reports', 'ops@example.com', $this->note(), 'reports:1:2026-W49'));

        $this->assertSame(1, DB::table('outgoing_mail')->count());
    }

    public function test_an_unknown_type_or_an_invalid_address_is_refused(): void
    {
        foreach ([fn () => $this->outbox()->queue('alerts', 'ops@example.com', 'alerts.unknown', []), fn () => $this->outbox()->queueNotification('alerts', 'not an address', $this->note())] as $queue) {
            try {
                $queue();
                $this->fail('The message was queued.');
            } catch (InvalidArgumentException) {
            }
        }
        $this->assertSame(0, DB::table('outgoing_mail')->count());
    }

    public function test_the_hourly_cap_counts_the_messages_sent_in_the_last_hour(): void
    {
        Mail::fake();
        app(MailSettings::class)->saveHourlyCap(3);
        // Two sent within the last hour, one just before it.
        foreach (['09:10', '09:50', '08:59'] as $time) {
            DB::table('outgoing_mail')->insert(['recipient' => 'old@example.com', 'type' => 'core.notification', 'payload' => '{}', 'module' => 'core', 'status' => 'sent', 'sent_at' => '2026-12-11 '.$time.':00', 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        }
        foreach (range(1, 5) as $index) {
            $this->outbox()->queueNotification('alerts', "ops{$index}@example.com", $this->note());
        }

        $this->assertSame(1, $this->pass()['sent']);
        $this->assertTrue(app(OutboxDelivery::class)->status()['capped']);

        // At 10:11 the message of 09:10 left the window: one more may go.
        Carbon::setTestNow(Carbon::parse('2026-12-11 10:11:00', 'UTC'));
        $this->assertSame(1, $this->pass()['sent']);
        $this->assertSame(3, DB::table('outgoing_mail')->where('status', 'pending')->count());

        // Raising the cap lifts the warning at once, before the next pass.
        app(MailSettings::class)->saveHourlyCap(10);
        $this->assertFalse(app(OutboxDelivery::class)->status()['capped']);
    }

    public function test_a_connection_failure_is_retried_after_5_minutes_30_minutes_and_2_hours_then_given_up(): void
    {
        $calls = $this->failingWith('connection');
        $this->outbox()->queueNotification('alerts', 'ops@example.com', $this->note());
        $start = now('UTC');

        $expected = [[$start, 1, 'pending', 5], [$start->copy()->addMinutes(5), 2, 'pending', 30], [$start->copy()->addMinutes(35), 3, 'pending', 120], [$start->copy()->addMinutes(155), 4, 'failed', null]];
        foreach ($expected as [$at, $attempts, $status, $delay]) {
            // One minute too early, nothing is tried.
            Carbon::setTestNow($at->copy()->subMinute());
            $this->pass();
            $this->assertCount($attempts - 1, $calls);

            Carbon::setTestNow($at);
            $this->pass();
            $row = DB::table('outgoing_mail')->sole();
            $this->assertSame([$attempts, $status, 'connection'], [(int) $row->attempts, $row->status, $row->last_error]);
            $this->assertSame($delay === null ? null : $at->copy()->addMinutes($delay)->format('Y-m-d H:i:s'), $row->next_attempt_at === null ? null : Carbon::parse($row->next_attempt_at)->format('Y-m-d H:i:s'));
        }
        $this->assertCount(4, $calls);
    }

    public function test_an_authentication_failure_stops_the_queue_until_the_settings_are_saved_again(): void
    {
        $calls = $this->failingWith('authentication');
        $this->outbox()->queueNotification('alerts', 'first@example.com', $this->note());
        $this->outbox()->queueNotification('alerts', 'second@example.com', $this->note());

        $this->pass();
        $this->pass();

        $this->assertCount(1, $calls);
        // The settings are at fault, not the message: it waits with the others and leaves once they are fixed.
        $this->assertSame([['pending', 'authentication'], ['pending', null]], DB::table('outgoing_mail')->orderBy('id')->get()->map(fn ($row): array => [$row->status, $row->last_error])->all());
        $this->assertSame(0, app(OutboxDelivery::class)->status()['failed']);
        $this->assertSame('authentication', app(OutboxDelivery::class)->status()['suspended']['category']);
        $this->assertContains('mail_queue', array_column(app(InstanceHealth::class)->attention(), 'code'));

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->put('/settings/mail', ['enabled' => true, 'host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'starttls', 'username' => 'mailer', 'password' => 'the-right-password', 'from_address' => 'noreply@example.com', 'from_name' => 'Acme'])->assertRedirect();

        $this->assertNull(app(OutboxDelivery::class)->status()['suspended']);
        app()->forgetInstance(InstanceMailer::class);
        Mail::fake();
        $this->assertSame(2, $this->pass()['sent']);
        $this->assertCount(1, $calls);
    }

    public function test_a_pass_with_nothing_queued_reads_nothing(): void
    {
        $this->outbox()->queueNotification('alerts', 'ops@example.com', $this->note());
        Mail::fake();
        $this->pass();

        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->pass();
        $this->pass();
        $this->artisan('perysee:mail-queue')->assertSuccessful();

        // The pass that empties the queue clears the marker; the next ones stop before any query.
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_the_hourly_pass_restores_a_lost_marker_and_purges_old_messages(): void
    {
        $insert = fn (string $status, string $updated, ?string $sent = null) => DB::table('outgoing_mail')->insert(['recipient' => 'a@example.com', 'type' => 'core.notification', 'payload' => '{}', 'module' => 'core', 'status' => $status, 'sent_at' => $sent, 'created_at' => $updated, 'updated_at' => $updated]);
        $insert('sent', '2026-12-03 09:00:00', '2026-12-03 09:00:00');
        $insert('sent', '2026-12-05 11:00:00', '2026-12-05 11:00:00');
        $insert('failed', '2026-11-10 09:00:00');
        $insert('failed', '2026-11-12 11:00:00');
        $insert('pending', '2026-12-11 09:00:00');
        Cache::forget(OutboxDelivery::MARKER);

        $this->artisan('perysee:prune-outbox')->assertSuccessful();

        $this->assertSame([['sent', '2026-12-05 11:00:00'], ['failed', '2026-11-12 11:00:00'], ['pending', '2026-12-11 09:00:00']], DB::table('outgoing_mail')->orderBy('id')->get()->map(fn ($row): array => [$row->status, Carbon::parse($row->updated_at)->format('Y-m-d H:i:s')])->all());
        $this->assertTrue((bool) Cache::get(OutboxDelivery::MARKER));
    }

    public function test_a_module_type_needs_its_prefix_and_fails_its_messages_once_the_module_is_gone(): void
    {
        $types = app(MailTypes::class);
        foreach ([['alerts', 'core.digest'], ['alerts', 'alerts'], ['alerts', 'alerts.Bad Key']] as [$module, $key]) {
            try {
                $types->register($module, $key, ModuleNotificationMail::class);
                $this->fail("{$key} was accepted for {$module}.");
            } catch (InvalidArgumentException) {
            }
        }
        // A module that is not enabled: its type exists, but nothing can be queued or rebuilt with it.
        $types->register('alerts', 'alerts.digest', ModuleNotificationMail::class);
        $this->assertNull($types->resolve('alerts.digest'));
        DB::table('outgoing_mail')->insert(['recipient' => 'a@example.com', 'type' => 'alerts.digest', 'payload' => '{}', 'module' => 'alerts', 'status' => 'pending', 'next_attempt_at' => now('UTC'), 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        Cache::forever(OutboxDelivery::MARKER, true);

        $this->assertSame(1, $this->pass()['failed']);
        $this->assertSame(['failed', 'unavailable'], [DB::table('outgoing_mail')->sole()->status, DB::table('outgoing_mail')->sole()->last_error]);
    }

    public function test_the_core_mail_channel_queues_its_messages(): void
    {
        Mail::fake();

        $this->assertTrue(app(NotificationChannels::class)->send('core.mail', 'ops@example.com', $this->note()));

        Mail::assertNothingSent();
        $this->assertSame('core', DB::table('outgoing_mail')->sole()->module);
        $this->pass();
        Mail::assertSent(ModuleNotificationMail::class);
    }

    public function test_the_health_page_shows_the_queue_and_the_cap_is_set_on_the_mail_screen(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->outbox()->queueNotification('alerts', 'ops@example.com', $this->note());

        $this->actingAs($admin)->put('/settings/mail', ['enabled' => true, 'host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'starttls', 'username' => 'mailer', 'from_address' => 'noreply@example.com', 'from_name' => 'Acme', 'hourly_cap' => 40])->assertSessionHasNoErrors();
        $this->assertSame(40, app(MailSettings::class)->hourlyCap());
        $this->put('/settings/mail', ['enabled' => true, 'host' => 'smtp.example.com', 'encryption' => 'starttls', 'from_address' => 'noreply@example.com', 'hourly_cap' => 0])->assertSessionHasErrors('hourly_cap');

        $status = app(InstanceHealth::class)->snapshot()['mail_queue'];
        $this->assertSame(['pending' => 1, 'sent_24h' => 0, 'failed' => 0, 'capped' => false, 'suspended' => null, 'hourly_cap' => 40], $status);
    }
}
