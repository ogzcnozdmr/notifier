<?php

namespace Ogzcnozdmr\Notifier\Channels;

use Illuminate\Support\Facades\Mail as Mailer;
use Ogzcnozdmr\Notifier\Notification;
use Ogzcnozdmr\Notifier\Outcome;
use Ogzcnozdmr\Notifier\Result;
use Ogzcnozdmr\Notifier\Text;

class Mail extends Channel
{
    public function __construct(
        private readonly string|array|null $to,
        private readonly ?string $mailer = null,
        private readonly ?string $from = null,
    ) {}

    public function configured(): bool
    {
        return filled($this->to);
    }

    protected function deliver(Notification $notification): Result
    {
        $text = Text::details($notification, 15) ?: $notification->title;

        Mailer::mailer($this->mailer)->raw($text, function ($message) use ($notification) {
            $message->to($this->list($this->to))->subject(Text::heading($notification));

            if ($this->from) {
                $message->from($this->from);
            }
        });

        return new Result(Outcome::Delivered);
    }
}
