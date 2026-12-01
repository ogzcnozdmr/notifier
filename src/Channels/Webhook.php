<?php

namespace Ogzcnozdmr\Notifier\Channels;

use Ogzcnozdmr\Notifier\Notification;
use Ogzcnozdmr\Notifier\Result;

class Webhook extends Channel
{
    public function __construct(
        private readonly ?string $url,
        private readonly ?string $secret = null,
        private readonly array $headers = [],
    ) {}

    public function configured(): bool
    {
        return filled($this->url);
    }

    protected function deliver(Notification $notification): Result
    {
        $body = json_encode($notification->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $headers = $this->headers;

        if ($this->secret) {
            $timestamp = time();
            $headers['X-Notifier-Timestamp'] = (string) $timestamp;
            $headers['X-Notifier-Signature'] = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $this->secret);
        }

        return Result::fromResponse(
            $this->http()->withHeaders($headers)->withBody($body, 'application/json')->post($this->url)
        );
    }
}
