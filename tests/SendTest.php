<?php

namespace Ogzcnozdmr\Notifier\Tests;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Ogzcnozdmr\Notifier\Facades\Notifier;
use Ogzcnozdmr\Notifier\Jobs\SendNotification;

class SendTest extends TestCase
{
    public function test_it_posts_the_notification(): void
    {
        Http::fake(['*' => Http::response(['id' => 'abc', 'status' => 'queued'], 202)]);

        Notifier::critical('Payment failed', 'Bank declined order #1234')
            ->url('https://shop.test/orders/1234')
            ->context(['order' => 1234, 'items' => ['a', 'b']])
            ->channels('telegram', 'mail')
            ->send();

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://notify.test/api/v1/notifications'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer secret')
                && Str::isUuid($request->header('Idempotency-Key')[0])
                && str_starts_with($request->header('User-Agent')[0], 'notifier-php/')
                && $request['level'] === 'critical'
                && $request['title'] === 'Payment failed'
                && $request['body'] === 'Bank declined order #1234'
                && $request['url'] === 'https://shop.test/orders/1234'
                && $request['context'] === ['order' => 1234, 'items' => '["a","b"]']
                && $request['channels'] === ['telegram', 'mail']
                && $request['environment'] === 'testing'
                && isset($request['occurred_at'])
                && ! isset($request['exception'])
                && ! isset($request['dedupe_key']);
        });
    }

    public function test_it_truncates_to_the_contract_limits(): void
    {
        Http::fake(['*' => Http::response([], 202)]);

        Notifier::info(str_repeat('a', 500), str_repeat('b', 9000))
            ->context(array_fill_keys(range(1, 50), str_repeat('c', 900)))
            ->send();

        Http::assertSent(fn (Request $request) => mb_strlen($request['title']) === 200
            && mb_strlen($request['body']) === 4000
            && count($request['context']) === 30
            && mb_strlen($request['context'][1]) === 500);
    }

    public function test_server_errors_are_queued_with_the_same_idempotency_key(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response('Bad Gateway', 502)]);

        Notifier::error('Down')->send();

        $key = Http::recorded()[0][0]->header('Idempotency-Key')[0];

        Queue::assertPushed(fn (SendNotification $job) => $job->channel === 'service'
            && $job->notification->id === $key
            && $job->notification->title === 'Down'
            && $job->delay === 60);
    }

    public function test_connection_failures_are_queued(): void
    {
        Queue::fake();
        Http::fake(fn () => throw new ConnectionException('timed out'));

        Notifier::error('Down')->send();

        Queue::assertPushed(SendNotification::class);
    }

    public function test_rate_limits_respect_retry_after(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response([], 429, ['Retry-After' => '120'])]);

        Notifier::error('Busy')->send();

        Queue::assertPushed(fn (SendNotification $job) => $job->delay === 120);
    }

    public function test_client_errors_are_not_retried(): void
    {
        Queue::fake();

        foreach ([401, 403, 413, 422] as $status) {
            Http::fake(['*' => Http::response('<html>nope</html>', $status)]);
            Notifier::error('Rejected')->send();
        }

        Queue::assertNothingPushed();
    }

    public function test_nothing_is_queued_on_the_sync_driver(): void
    {
        config(['queue.default' => 'sync']);
        Http::fake(['*' => Http::response([], 500)]);

        Notifier::error('Down')->send();

        Http::assertSentCount(1);
    }

    public function test_it_does_nothing_when_not_configured(): void
    {
        Http::fake();
        config(['notifier.key' => null]);

        Notifier::error('Ignored')->send();

        config(['notifier.key' => 'secret', 'notifier.enabled' => false]);

        Notifier::error('Ignored')->send();

        Http::assertNothingSent();
    }

    public function test_it_never_throws(): void
    {
        Http::fake(fn () => throw new \RuntimeException('boom'));
        Queue::shouldReceive('connection')->andThrow(new \RuntimeException('queue down'));

        Notifier::error('Down')->send();

        $this->assertTrue(true);
    }
}
