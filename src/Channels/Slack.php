<?php

namespace Ogzcnozdmr\Notifier\Channels;

use Ogzcnozdmr\Notifier\Notification;
use Ogzcnozdmr\Notifier\Result;
use Ogzcnozdmr\Notifier\Text;

class Slack extends Channel
{
    public function __construct(private readonly ?string $webhookUrl) {}

    public function configured(): bool
    {
        return filled($this->webhookUrl);
    }

    protected function deliver(Notification $notification): Result
    {
        return Result::fromResponse($this->http()->post($this->webhookUrl, [
            'text' => trim('*'.Text::heading($notification)."*\n\n".Text::bold(Text::details($notification, markup: true), '*', '*')),
        ]));
    }
}
