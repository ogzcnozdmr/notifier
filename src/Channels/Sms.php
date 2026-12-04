<?php

namespace Ogzcnozdmr\Notifier\Channels;

use Illuminate\Support\Str;
use Ogzcnozdmr\Notifier\Notification;
use Ogzcnozdmr\Notifier\Text;

abstract class Sms extends Channel
{
    protected function text(Notification $notification): string
    {
        return Str::limit(trim(Text::heading($notification)."\n".Text::plain($notification->body)), 300);
    }

    /** @return list<string> */
    protected function numbers(string|array|null $to): array
    {
        return array_values(array_filter(array_map(
            fn ($number) => preg_replace('/\D+/', '', (string) $number),
            $this->list($to),
        )));
    }
}
