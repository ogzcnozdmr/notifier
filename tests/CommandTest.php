<?php

namespace Ogzcnozdmr\Notifier\Tests;

use Illuminate\Support\Facades\Http;

class CommandTest extends TestCase
{
    public function test_it_pings_the_service_and_sends_a_test_notification(): void
    {
        Http::fake([
            'notify.test/api/v1/ping' => Http::response(['ok' => true, 'project' => 'shop']),
            'notify.test/api/v1/notifications' => Http::response(['id' => 'abc', 'status' => 'queued'], 202),
        ]);

        $this->artisan('notifier:test')
            ->expectsOutputToContain('connected as project "shop"')
            ->expectsOutputToContain('service: test notification sent')
            ->assertSuccessful();

        Http::assertSentCount(2);
    }

    public function test_it_tests_a_named_channel(): void
    {
        config(['notifier.channels.telegram' => ['token' => 'T', 'chat_id' => '1']]);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);

        $this->artisan('notifier:test telegram')
            ->expectsOutputToContain('telegram: test notification sent')
            ->assertSuccessful();
    }

    public function test_it_fails_on_an_invalid_key(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Unauthenticated.'], 401)]);

        $this->artisan('notifier:test')
            ->expectsOutputToContain('HTTP 401 Unauthenticated.')
            ->assertFailed();
    }

    public function test_it_fails_when_a_channel_is_not_configured(): void
    {
        $this->artisan('notifier:test slack')
            ->expectsOutputToContain('slack: not configured')
            ->assertFailed();
    }
}
