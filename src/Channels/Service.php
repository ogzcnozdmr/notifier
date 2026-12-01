<?php

namespace Ogzcnozdmr\Notifier\Channels;

use Ogzcnozdmr\Notifier\Client;
use Ogzcnozdmr\Notifier\Notification;
use Ogzcnozdmr\Notifier\Result;

class Service extends Channel
{
    public function __construct(private readonly Client $client) {}

    public function configured(): bool
    {
        return $this->client->configured();
    }

    protected function deliver(Notification $notification): Result
    {
        return $this->client->send($notification->toArray(), $notification->id);
    }
}
