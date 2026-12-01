<?php

namespace Ogzcnozdmr\Notifier\Channels;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Ogzcnozdmr\Notifier\Level;
use Ogzcnozdmr\Notifier\Notification;
use Ogzcnozdmr\Notifier\Notifier;
use Ogzcnozdmr\Notifier\Outcome;
use Ogzcnozdmr\Notifier\Result;
use Throwable;

abstract class Channel
{
    public int|float $timeout = 5;

    public int|float $connectTimeout = 2;

    abstract public function configured(): bool;

    abstract protected function deliver(Notification $notification): Result;

    public function notify(Notification $notification): Result
    {
        try {
            return $this->deliver($notification);
        } catch (Throwable $e) {
            return new Result(Outcome::Retry, message: $e->getMessage());
        }
    }

    public function send(string $title, ?string $body = null, Level $level = Level::Info): bool
    {
        $notification = new Notification($level, $title);
        $notification->body = $body;

        $result = $this->notify($notification);

        if (! $result->delivered()) {
            Notifier::log(class_basename($this).' failed: '.$result->describe());
        }

        return $result->delivered();
    }

    /** @return list<mixed> */
    protected function list(string|int|array|null $value): array
    {
        if (is_string($value)) {
            $value = array_map('trim', explode(',', $value));
        }

        return array_values(array_filter((array) $value, fn ($item) => filled($item)));
    }

    protected function http(): PendingRequest
    {
        return Http::timeout($this->timeout)->connectTimeout($this->connectTimeout)->acceptJson()->asJson();
    }
}
