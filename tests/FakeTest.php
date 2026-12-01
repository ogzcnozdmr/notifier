<?php

namespace Ogzcnozdmr\Notifier\Tests;

use Illuminate\Support\Facades\Http;
use Ogzcnozdmr\Notifier\Facades\Notifier;
use Ogzcnozdmr\Notifier\Notification;
use PHPUnit\Framework\ExpectationFailedException;

class FakeTest extends TestCase
{
    public function test_it_records_instead_of_sending(): void
    {
        Http::fake();
        Notifier::fake();

        Notifier::assertNothingSent();

        Notifier::critical('Payment failed', 'Declined')->context(['order' => 1])->send();
        Notifier::info('Deployed')->send();

        Http::assertNothingSent();

        Notifier::assertSentCount(2);
        Notifier::assertSent('Payment failed');
        Notifier::assertSent('Payment failed', 1);
        Notifier::assertSentWithLevel('critical', 'Payment failed');
        Notifier::assertSent(fn (Notification $n) => $n->context === ['order' => 1] && $n->body === 'Declined');
        Notifier::assertNotSent('Something else');
    }

    public function test_assertions_fail_when_expectations_are_not_met(): void
    {
        Notifier::fake();

        $this->expectException(ExpectationFailedException::class);

        Notifier::assertSent('Never sent');
    }
}
