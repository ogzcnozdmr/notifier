<?php

namespace Ogzcnozdmr\Notifier\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Ogzcnozdmr\Notifier\Channels\Database;
use Ogzcnozdmr\Notifier\Channels\Fcm;
use Ogzcnozdmr\Notifier\Channels\IletiMerkezi;
use Ogzcnozdmr\Notifier\Channels\Netgsm;
use Ogzcnozdmr\Notifier\Channels\Telegram;
use Ogzcnozdmr\Notifier\Channels\Webhook;
use Ogzcnozdmr\Notifier\Facades\Notifier;
use Ogzcnozdmr\Notifier\Level;
use Ogzcnozdmr\Notifier\Notification;

class MoreChannelsTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('notifier.url', null);
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    }

    public function test_webhooks_are_signed(): void
    {
        Http::fake(['*' => Http::response('ok')]);

        new Webhook('https://example.test/hook', 'top-secret')->send('Deployed', 'v1.2');

        Http::assertSent(function (Request $request) {
            $timestamp = $request->header('X-Notifier-Timestamp')[0];
            $expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$request->body(), 'top-secret');

            return $request->header('X-Notifier-Signature')[0] === $expected
                && $request->header('Content-Type')[0] === 'application/json'
                && $request['title'] === 'Deployed';
        });
    }

    public function test_database_stores_the_notification(): void
    {
        $migration = require __DIR__.'/../database/migrations/create_notifier_notifications_table.php';
        $migration->up();

        config(['notifier.default' => 'database']);

        Notifier::warning('Low stock', 'Only 3 left')->context(['sku' => 'A-42'])->send();
        $this->assertTrue(new Database()->send('Second'));

        $rows = DB::table('notifier_notifications')->orderBy('title')->get();

        $this->assertCount(2, $rows);
        $this->assertSame('warning', $rows[0]->level);
        $this->assertSame('Low stock', $rows[0]->title);
        $this->assertSame('Only 3 left', $rows[0]->body);
        $this->assertSame(['sku' => 'A-42'], json_decode($rows[0]->context, true));
        $this->assertNull($rows[0]->read_at);
    }

    public function test_netgsm(): void
    {
        Http::fake(['*' => Http::response(['code' => '00', 'jobid' => '123', 'description' => 'queued'])]);

        $this->assertTrue(new Netgsm('850111', 'pass', 'FIRMA', ['0555 111 22 33', '905554445566'])
            ->send('Ödeme başarısız', 'Sipariş #1234', Level::Critical));

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.netgsm.com.tr/sms/rest/v2/send'
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('850111:pass'))
            && $r['msgheader'] === 'FIRMA'
            && $r['encoding'] === 'TR'
            && $r['messages'][0] === ['msg' => "[CRITICAL] Ödeme başarısız\nSipariş #1234", 'no' => '05551112233']
            && $r['messages'][1]['no'] === '905554445566');
    }

    public function test_netgsm_error_codes_are_rejected(): void
    {
        Http::fake(['*' => Http::response(['code' => '30', 'description' => 'credentialError'], 406)]);

        $result = new Netgsm('u', 'p', 'H', '5551112233')->notify(new Notification(Level::Info, 'Hi'));

        $this->assertFalse($result->delivered());
        $this->assertFalse($result->shouldRetry());
        $this->assertStringContainsString('code 30', $result->describe());
    }

    public function test_iletimerkezi(): void
    {
        Http::fake(['*' => Http::response(['response' => ['status' => ['code' => 200, 'message' => 'İşlem başarılı'], 'order' => ['id' => '1']]])]);

        $this->assertTrue(new IletiMerkezi('KEY', 'HASH', 'FIRMA', '+90 555 111 22 33')->send('Deployed'));

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.iletimerkezi.com/v1/send-sms/json'
            && $r['request']['authentication'] === ['key' => 'KEY', 'hash' => 'HASH']
            && $r['request']['order']['sender'] === 'FIRMA'
            && $r['request']['order']['iys'] === '0'
            && $r['request']['order']['message']['text'] === '[INFO] Deployed'
            && $r['request']['order']['message']['receipents']['number'] === ['905551112233']);
    }

    public function test_iletimerkezi_errors(): void
    {
        Http::fake(['*' => Http::response(['response' => ['status' => ['code' => 402, 'message' => 'Bakiye yetersiz']]])]);

        $result = new IletiMerkezi('K', 'H', 'S', '5551112233')->notify(new Notification(Level::Info, 'Hi'));

        $this->assertFalse($result->shouldRetry());
        $this->assertSame('HTTP 402 Bakiye yetersiz', $result->describe());
    }

    public function test_fcm_authenticates_and_sends_to_tokens_and_topic(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        $public = openssl_pkey_get_details($key)['key'];

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.token', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => Http::response(['name' => 'projects/shop/messages/1']),
        ]);

        $fcm = new Fcm(
            ['project_id' => 'shop', 'client_email' => 'svc@shop.iam.gserviceaccount.com', 'private_key' => $pem],
            tokens: ['device-1'],
            topic: 'alerts',
        );

        $this->assertTrue($fcm->send('Disk full', '95% used', Level::Critical));
        $this->assertTrue($fcm->send('Again'));

        Http::assertSent(function (Request $r) use ($public) {
            if (! str_contains($r->url(), 'oauth2.googleapis.com/token')) {
                return false;
            }

            [$header, $claims, $signature] = explode('.', $r['assertion']);
            $decoded = json_decode(base64_decode(strtr($claims, '-_', '+/')), true);

            return $decoded['iss'] === 'svc@shop.iam.gserviceaccount.com'
                && $decoded['scope'] === 'https://www.googleapis.com/auth/firebase.messaging'
                && openssl_verify("$header.$claims", base64_decode(strtr($signature, '-_', '+/')), $public, OPENSSL_ALGO_SHA256) === 1;
        });

        Http::assertSent(fn (Request $r) => $r->url() === 'https://fcm.googleapis.com/v1/projects/shop/messages:send'
            && $r->hasHeader('Authorization', 'Bearer ya29.token')
            && ($r['message']['token'] ?? null) === 'device-1'
            && $r['message']['notification'] === ['title' => 'Disk full', 'body' => '95% used']
            && $r['message']['data']['level'] === 'critical');

        Http::assertSent(fn (Request $r) => ($r['message']['topic'] ?? null) === 'alerts');

        // one token request (cached), two sends per notification
        Http::assertSentCount(5);
    }

    public function test_telegram_stays_within_the_message_limit_after_escaping(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        new Telegram('T', 5)->send(str_repeat('<', 200), str_repeat('&<>', 3000));

        Http::assertSent(fn (Request $r) => mb_strlen($r['text']) <= 4096 && str_starts_with($r['text'], '<b>[INFO] &lt;'));
    }

    public function test_source_and_original_time_are_shown(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        $notification = new Notification(Level::Error, 'Down', '2026-11-30T10:15:00+00:00', 'fixed-id');
        $notification->source = 'shop';
        $notification->environment = 'production';

        new Telegram('T', '5, 6')->notify($notification);

        $this->assertSame('fixed-id', $notification->id);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => str_ends_with($r['text'], 'shop / production / 2026-11-30 10:15')
            && ! str_contains($r['text'], 'Laravel'));
    }

    public function test_mail_accepts_a_comma_separated_list(): void
    {
        config(['mail.default' => 'array']);

        new \Ogzcnozdmr\Notifier\Channels\Mail('a@example.test, b@example.test')->send('Hi');

        $message = \Illuminate\Support\Facades\Mail::mailer()->getSymfonyTransport()->messages()->first()->getOriginalMessage();

        $this->assertCount(2, $message->getTo());
    }

    public function test_telegram_can_send_preformatted_text(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        $result = new Telegram('T', 5)->sendText('*bold*', 'MarkdownV2');

        $this->assertTrue($result->delivered());
        Http::assertSent(fn (Request $r) => $r['text'] === '*bold*' && $r['parse_mode'] === 'MarkdownV2');
    }
}
