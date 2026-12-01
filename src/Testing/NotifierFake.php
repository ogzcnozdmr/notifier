<?php

namespace Ogzcnozdmr\Notifier\Testing;

use Closure;
use Ogzcnozdmr\Notifier\Level;
use Ogzcnozdmr\Notifier\Notification;
use Ogzcnozdmr\Notifier\Notifier;
use PHPUnit\Framework\Assert;

class NotifierFake extends Notifier
{
    /** @var list<Notification> */
    private array $sent = [];

    public function dispatch(Notification $notification): void
    {
        $this->sent[] = $notification;
    }

    /** @return list<Notification> */
    public function sent(Closure|string|null $filter = null): array
    {
        if ($filter === null) {
            return $this->sent;
        }

        if (is_string($filter)) {
            $title = $filter;
            $filter = fn (Notification $notification) => $notification->title === $title;
        }

        return array_values(array_filter($this->sent, $filter));
    }

    public function assertSent(Closure|string|null $filter = null, ?int $times = null): void
    {
        $count = count($this->sent($filter));

        if ($times === null) {
            Assert::assertGreaterThan(0, $count, 'The expected notification was not sent.');

            return;
        }

        Assert::assertSame($times, $count, "The expected notification was sent {$count} times instead of {$times} times.");
    }

    public function assertSentWithLevel(Level|string $level, ?string $title = null): void
    {
        $level = $level instanceof Level ? $level : Level::from($level);

        $this->assertSent(fn (Notification $notification) => $notification->level === $level
            && ($title === null || $notification->title === $title));
    }

    public function assertNotSent(Closure|string $filter): void
    {
        Assert::assertCount(0, $this->sent($filter), 'An unexpected notification was sent.');
    }

    public function assertNothingSent(): void
    {
        Assert::assertCount(0, $this->sent, 'Notifications were sent unexpectedly.');
    }

    public function assertSentCount(int $count): void
    {
        Assert::assertCount($count, $this->sent);
    }
}
