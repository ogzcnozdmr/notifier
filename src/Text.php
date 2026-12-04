<?php

namespace Ogzcnozdmr\Notifier;

use Illuminate\Support\Carbon;

final class Text
{
    public static function heading(Notification $notification): string
    {
        return '['.strtoupper($notification->level->value).'] '.$notification->title;
    }

    /** A body may mark words as bold with **double asterisks**; channels that can show bold do, the rest drop the marks. */
    private const BOLD = '/\*\*(?=\S)(.+?)(?<=\S)\*\*/u';

    /** The text without bold marks. */
    public static function plain(?string $text): ?string
    {
        return $text === null ? null : preg_replace(self::BOLD, '$1', $text);
    }

    /** The text with bold marks replaced by the channel's own bold syntax. */
    public static function bold(string $text, string $open, string $close): string
    {
        return (string) preg_replace(self::BOLD, $open.'$1'.$close, $text);
    }

    /** @param  bool  $markup  keep the **bold** marks of the body (for channels that turn them into real bold) */
    public static function details(Notification $notification, int $frames = 5, bool $markup = false): string
    {
        $blocks = [$markup ? $notification->body : self::plain($notification->body)];

        $context = [];

        foreach ($notification->toArray()['context'] ?? [] as $key => $value) {
            $context[] = $key.': '.(is_bool($value) ? ($value ? 'true' : 'false') : $value);
        }

        $blocks[] = implode("\n", $context);

        if ($exception = $notification->exception) {
            $lines = [$exception['class'], $exception['file'].':'.$exception['line']];

            if ($exception['request_url'] ?? null) {
                $lines[] = trim(($exception['request_method'] ?? '').' '.$exception['request_url']);
            }

            if ($exception['user_id'] ?? null) {
                $lines[] = 'user: '.$exception['user_id'];
            }

            $blocks[] = implode("\n", $lines);

            $trace = [];

            foreach (array_slice($exception['trace'] ?? [], 0, $frames) as $frame) {
                $trace[] = trim(($frame['file'] ?? '').':'.($frame['line'] ?? '').' '.($frame['call'] ?? ''), ': ');
            }

            $blocks[] = implode("\n", $trace);
        }

        $blocks[] = $notification->url;
        $blocks[] = implode(' / ', array_filter([
            $notification->source ?? rescue(fn () => config('app.name'), null, false),
            $notification->environment,
            self::delayedTime($notification),
        ]));

        return implode("\n\n", array_filter($blocks, fn ($block) => filled($block)));
    }

    private static function delayedTime(Notification $notification): ?string
    {
        return rescue(function () use ($notification) {
            $time = Carbon::parse($notification->occurredAt);

            if ($time->diffInSeconds(now(), true) < 120) {
                return null;
            }

            return $time->setTimezone(config('app.timezone', 'UTC'))->format('Y-m-d H:i');
        }, null, false);
    }
}
