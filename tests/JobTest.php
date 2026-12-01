<?php

namespace Ogzcnozdmr\Notifier\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Ogzcnozdmr\Notifier\Level;
use Ogzcnozdmr\Notifier\Notification;
use Ogzcnozdmr\Notifier\Notifier;
use Ogzcnozdmr\Notifier\Jobs\SendNotification;

class JobTest extends TestCase
{
    private ?Notification $notification = null;

    private function attempt(int $attempt = 1): SendNotification
    {
        $this->notification ??= new Notification(Level::Error, 'Down');

        $job = (new SendNotification('service', $this->notification))->withFakeQueueInteractions();
        $job->job->attempts = $attempt;
        $job->handle($this->app->make(Notifier::class));

        return $job;
    }

    public function test_it_resends_with_the_original_key(): void
    {
        Http::fake(['*' => Http::response([], 202)]);

        $this->attempt()->assertNotReleased();

        Http::assertSent(fn (Request $request) => $request->header('Idempotency-Key')[0] === $this->notification->id
            && $request['title'] === 'Down');
    }

    public function test_it_backs_off_on_failure(): void
    {
        Http::fake(['*' => Http::response([], 503)]);

        $this->attempt(1)->assertReleased(300);
        $this->attempt(4)->assertReleased(21600);
    }

    public function test_it_waits_at_least_retry_after(): void
    {
        Http::fake(['*' => Http::response([], 429, ['Retry-After' => '1000'])]);

        $this->attempt(1)->assertReleased(1000);
    }

    public function test_it_gives_up_after_the_last_attempt(): void
    {
        Http::fake(['*' => Http::response([], 503)]);

        $this->attempt(5)->assertNotReleased()->assertNotFailed();
    }

    public function test_it_gives_up_on_permanent_errors(): void
    {
        Http::fake(['*' => Http::response([], 422)]);

        $this->attempt()->assertNotReleased()->assertNotFailed();
    }
}
