<?php

namespace Ogzcnozdmr\Notifier\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail as Mailer;
use Illuminate\Support\Facades\Queue;
use Ogzcnozdmr\Notifier\Channels\Channel;
use Ogzcnozdmr\Notifier\Channels\Discord;
use Ogzcnozdmr\Notifier\Channels\Mail;
use Ogzcnozdmr\Notifier\Channels\Slack;
use Ogzcnozdmr\Notifier\Channels\Telegram;
use Ogzcnozdmr\Notifier\Text;
use Ogzcnozdmr\Notifier\Channels\Webhook;
use Ogzcnozdmr\Notifier\Channels\WhatsApp;
use Ogzcnozdmr\Notifier\Facades\Notifier;
use Ogzcnozdmr\Notifier\Jobs\SendNotification;
use Ogzcnozdmr\Notifier\Level;
use Ogzcnozdmr\Notifier\Notification;
use Ogzcnozdmr\Notifier\Outcome;
use Ogzcnozdmr\Notifier\Result;

class ChannelsTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('notifier.url', null);
        $app['config']->set('notifier.default', 'telegram');
        $app['config']->set('notifier.channels.telegram', ['token' => 'T', 'chat_id' => '100']);
        $app['config']->set('notifier.channels.slack', ['webhook_url' => 'https://hooks.slack.test/x']);
        $app['config']->set('mail.default', 'array');
    }

    public function test_telegram_can_be_used_on_its_own(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        $sent = new Telegram('123:ABC', [10, 20])->send('Backup <done>', 'All & good', Level::Warning);

        $this->assertTrue($sent);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.telegram.org/bot123:ABC/sendMessage'
            && $request['chat_id'] === 10
            && $request['parse_mode'] === 'HTML'
            && str_starts_with($request['text'], '<b>[WARNING] Backup &lt;done&gt;</b>')
            && str_contains($request['text'], 'All &amp; good'));
    }


    public function test_bold_marks_in_the_body_become_real_bold_on_telegram_and_vanish_elsewhere(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);
        $body = "**Ad:** Ayşe <Y>\n**Telefon:** 0532\n2 ** 3 ** 4 ve tek **yıldız";

        (new Telegram('123:ABC', 10))->send('Form', $body, Level::Info);

        Http::assertSent(fn (Request $request) => $request['parse_mode'] === 'HTML'
            && str_contains($request['text'], "<b>Ad:</b> Ayşe &lt;Y&gt;\n<b>Telefon:</b> 0532\n2 ** 3 ** 4 ve tek **yıldız"));

        $notification = new Notification(Level::Info, 'Form');
        $notification->body = $body;
        $this->assertStringStartsWith("Ad: Ayşe <Y>\nTelefon: 0532\n2 ** 3 ** 4", Text::details($notification));
        $this->assertStringStartsWith('**Ad:** Ayşe', Text::details($notification, markup: true));
        $this->assertSame('*Ad:* Ayşe', Text::bold('**Ad:** Ayşe', '*', '*'));
        $this->assertNull(Text::plain(null));
    }

    public function test_a_failed_standalone_send_returns_false(): void
    {
        Http::fake(['*' => Http::response(['ok' => false, 'description' => 'Unauthorized'], 401)]);

        $telegram = new Telegram('bad', 1);

        $this->assertFalse($telegram->send('Hello'));
        $this->assertSame('HTTP 401 Unauthorized', $telegram->notify(new Notification(Level::Info, 'Hello'))->describe());
    }

    public function test_telegram_rate_limits_expose_retry_after(): void
    {
        Http::fake(['*' => Http::response(['ok' => false, 'parameters' => ['retry_after' => 17]], 429)]);

        $result = new Telegram('T', 1)->notify(new Notification(Level::Info, 'Hello'));

        $this->assertTrue($result->shouldRetry());
        $this->assertSame(17, $result->retryAfter);
    }

    public function test_slack_discord_and_webhook(): void
    {
        Http::fake(['*' => Http::response('ok')]);

        $this->assertTrue(new Slack('https://hooks.slack.test/a')->send('Deployed', 'v1.2'));
        $this->assertTrue(new Discord('https://discord.test/api/webhooks/a')->send('Deployed', 'v1.2'));
        $this->assertTrue(new Webhook('https://example.test/hook', headers: ['X-Secret' => 's'])->send('Deployed', 'v1.2'));

        Http::assertSent(fn (Request $r) => $r->url() === 'https://hooks.slack.test/a' && str_starts_with($r['text'], "*[INFO] Deployed*\n\nv1.2"));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'discord.test') && str_starts_with($r['content'], '**[INFO] Deployed**'));
        Http::assertSent(fn (Request $r) => $r->url() === 'https://example.test/hook'
            && $r->hasHeader('X-Secret', 's') && $r['title'] === 'Deployed' && $r['level'] === 'info');
    }

    public function test_whatsapp_sends_text_or_a_template(): void
    {
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid']]])]);

        new WhatsApp('TOKEN', '555', '905551112233')->send('Deployed', 'v1.2');
        new WhatsApp('TOKEN', '555', '905551112233', template: 'alert', language: 'tr')->send('Deployed', 'v1.2');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://graph.facebook.com/v23.0/555/messages'
            && $r->hasHeader('Authorization', 'Bearer TOKEN')
            && $r['to'] === '905551112233'
            && $r['type'] === 'text'
            && str_starts_with($r['text']['body'], '[INFO] Deployed'));

        Http::assertSent(fn (Request $r) => $r['type'] === 'template'
            && $r['template']['name'] === 'alert'
            && $r['template']['language']['code'] === 'tr'
            && $r['template']['components'][0]['parameters'][0]['text'] === '[INFO] Deployed');
    }

    public function test_mail_uses_the_application_mailer(): void
    {
        $this->assertTrue(new Mail(['ops@example.test'], from: 'alerts@example.test')->send('Disk full', '95% used', Level::Critical));

        $message = Mailer::mailer()->getSymfonyTransport()->messages()->first()->getOriginalMessage();

        $this->assertSame('[CRITICAL] Disk full', $message->getSubject());
        $this->assertSame('ops@example.test', $message->getTo()[0]->getAddress());
        $this->assertSame('alerts@example.test', $message->getFrom()[0]->getAddress());
        $this->assertStringContainsString('95% used', $message->getTextBody());
    }

    public function test_the_facade_sends_directly_without_a_service_url(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        Notifier::critical('Payment failed', 'Declined')->context(['order' => 1234])->send();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'api.telegram.org/botT/')
            && $r['chat_id'] === '100'
            && str_contains($r['text'], '[CRITICAL] Payment failed')
            && str_contains($r['text'], 'order: 1234'));
    }

    public function test_channels_can_be_chosen_per_notification(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        Notifier::info('Deployed')->channels('slack', 'telegram', 'discord', 'nope')->send();

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://hooks.slack.test/x');
    }

    public function test_one_failing_channel_is_queued_without_blocking_the_others(): void
    {
        Queue::fake();
        Http::fake([
            'api.telegram.org/*' => Http::response([], 502),
            'hooks.slack.test/*' => Http::response('ok'),
        ]);

        Notifier::error('Down')->channels('telegram', 'slack')->send();

        Http::assertSent(fn (Request $r) => $r->url() === 'https://hooks.slack.test/x');
        Queue::assertPushed(SendNotification::class, 1);
        Queue::assertPushed(fn (SendNotification $job) => $job->channel === 'telegram');
    }

    public function test_exceptions_are_reported_directly(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        Notifier::report(new \RuntimeException('Order missing'));

        Http::assertSent(fn (Request $r) => str_contains($r['text'], '[ERROR] RuntimeException: Order missing')
            && str_contains($r['text'], 'ChannelsTest.php:'));
    }

    public function test_custom_channels_can_be_registered(): void
    {
        $channel = new class extends Channel
        {
            public array $received = [];

            public function configured(): bool
            {
                return true;
            }

            protected function deliver(Notification $notification): Result
            {
                $this->received[] = $notification->title;

                return new Result(Outcome::Delivered);
            }
        };

        Notifier::extend('sms', fn () => $channel);
        Notifier::warning('Low stock')->channels('sms')->send();

        $this->assertSame(['Low stock'], $channel->received);
    }

    public function test_the_service_is_used_when_a_url_is_set(): void
    {
        config(['notifier.url' => 'https://notify.test']);
        Http::fake(['*' => Http::response([], 202)]);

        Notifier::info('Deployed')->channels('telegram')->send();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://notify.test/api/v1/notifications'
            && $r['channels'] === ['telegram']);
    }
}
