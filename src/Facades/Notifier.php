<?php

namespace Ogzcnozdmr\Notifier\Facades;

use Illuminate\Support\Facades\Facade;
use Ogzcnozdmr\Notifier\Testing\NotifierFake;

/**
 * @method static \Ogzcnozdmr\Notifier\PendingNotification info(string $title, ?string $body = null)
 * @method static \Ogzcnozdmr\Notifier\PendingNotification warning(string $title, ?string $body = null)
 * @method static \Ogzcnozdmr\Notifier\PendingNotification error(string $title, ?string $body = null)
 * @method static \Ogzcnozdmr\Notifier\PendingNotification critical(string $title, ?string $body = null)
 * @method static \Ogzcnozdmr\Notifier\PendingNotification notify(\Ogzcnozdmr\Notifier\Level $level, string $title, ?string $body = null)
 * @method static \Ogzcnozdmr\Notifier\PendingNotification exception(\Throwable $e, ?\Ogzcnozdmr\Notifier\Level $level = null)
 * @method static void report(\Throwable $e)
 * @method static void handles(\Illuminate\Foundation\Configuration\Exceptions $exceptions)
 * @method static \Ogzcnozdmr\Notifier\Channels\Channel|null channel(string $name)
 * @method static void extend(string $name, \Closure $factory)
 * @method static void assertSent(\Closure|string|null $filter = null, ?int $times = null)
 * @method static void assertSentWithLevel(\Ogzcnozdmr\Notifier\Level|string $level, ?string $title = null)
 * @method static void assertNotSent(\Closure|string $filter)
 * @method static void assertNothingSent()
 * @method static void assertSentCount(int $count)
 * @method static array sent(\Closure|string|null $filter = null)
 *
 * @see \Ogzcnozdmr\Notifier\Notifier
 */
class Notifier extends Facade
{
    public static function fake(): NotifierFake
    {
        static::swap($fake = new NotifierFake(static::getFacadeApplication()));

        return $fake;
    }

    protected static function getFacadeAccessor(): string
    {
        return \Ogzcnozdmr\Notifier\Notifier::class;
    }
}
