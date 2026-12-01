<?php

namespace Ogzcnozdmr\Notifier\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Ogzcnozdmr\Notifier\Notification;
use Ogzcnozdmr\Notifier\Notifier;
use Throwable;

class SendNotification implements ShouldQueue
{
    use InteractsWithQueue, Queueable;

    public const FIRST_DELAY = 60;

    private const BACKOFF = [300, 900, 3600, 21600];

    public int $tries = 0;

    public function __construct(
        public readonly string $channel,
        public readonly Notification $notification,
    ) {}

    public function handle(Notifier $notifier): void
    {
        try {
            $channel = $notifier->channel($this->channel);

            if (! $channel?->configured()) {
                return;
            }

            $result = $channel->notify($this->notification);
        } catch (Throwable $e) {
            Notifier::log("Notification dropped ({$this->channel}): ".$e->getMessage());

            return;
        }

        if ($result->delivered()) {
            return;
        }

        $delay = self::BACKOFF[$this->attempts() - 1] ?? null;

        if (! $result->shouldRetry() || $delay === null) {
            Notifier::log("Notification dropped ({$this->channel}): ".$result->describe());

            return;
        }

        $this->release(max($delay, $result->retryAfter ?? 0));
    }
}
