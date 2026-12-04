<?php

namespace Ogzcnozdmr\Notifier\Channels;

use Illuminate\Support\Str;
use Ogzcnozdmr\Notifier\Notification;
use Ogzcnozdmr\Notifier\Result;
use Ogzcnozdmr\Notifier\Text;

class Discord extends Channel
{
    public function __construct(private readonly ?string $webhookUrl) {}

    public function configured(): bool
    {
        return filled($this->webhookUrl);
    }

    protected function deliver(Notification $notification): Result
    {
        return Result::fromResponse($this->http()->post($this->webhookUrl, [
            'content' => Str::limit(trim('**'.Text::heading($notification)."**\n\n".Text::details($notification, markup: true)), 1990),
        ]));
    }
}
