<?php

namespace Ogzcnozdmr\Notifier\Tests;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Ogzcnozdmr\Notifier\Channels\Telegram;
use Ogzcnozdmr\Notifier\Facades\Notifier;
use Ogzcnozdmr\Notifier\Level;
use Ogzcnozdmr\Notifier\Notification;

class ActionsTest extends TestCase
{
    public function test_actions_and_callback_url_are_sent_to_the_service(): void
    {
        Http::fake(['*' => Http::response([], 202)]);

        Notifier::warning('Refund requested')
            ->actions(['approve' => 'Onayla', 'reject' => 'Reddet', 'bad id!' => 'Nope', 'empty' => ' '])
            ->callbackUrl('https://shop.test/hook')
            ->send();

        Http::assertSent(fn (Request $r) => $r['actions'] === [
            ['id' => 'approve', 'label' => 'Onayla'],
            ['id' => 'reject', 'label' => 'Reddet'],
        ] && $r['callback_url'] === 'https://shop.test/hook');
    }

    public function test_actions_are_omitted_when_empty(): void
    {
        $payload = new Notification(Level::Info, 'Hi')->toArray();

        $this->assertArrayNotHasKey('actions', $payload);
        $this->assertArrayNotHasKey('callback_url', $payload);
    }

    public function test_telegram_renders_an_inline_keyboard(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        $id = '9b2f6c1e-1d4a-4c8e-9f0a-3b5d7e9a1c2f';
        $notification = new Notification(Level::Warning, 'Refund requested', id: $id);
        $notification->actions = [
            ['id' => 'approve', 'label' => str_repeat('A', 40)],
            ['id' => 'reject_with_reason20', 'label' => 'Reddet'],
        ];

        $this->assertTrue(new Telegram('T', 5)->notify($notification)->delivered());

        Http::assertSent(fn (Request $r) => $r['reply_markup'] === ['inline_keyboard' => [[
            ['text' => str_repeat('A', 30), 'callback_data' => "$id:approve"],
            ['text' => 'Reddet', 'callback_data' => "$id:reject_with_reason20"],
        ]]]);
    }

    public function test_telegram_sends_no_keyboard_without_actions(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        new Telegram('T', 5)->send('Hi');

        Http::assertSent(fn (Request $r) => ! isset($r['reply_markup']));
    }

    public function test_api_calls_any_method_without_a_chat_id(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'result' => true])]);

        $response = new Telegram('TOKEN', null)->api('answerCallbackQuery', ['callback_query_id' => '42', 'text' => 'Onaylandı']);

        $this->assertSame(['ok' => true, 'result' => true], $response);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.telegram.org/botTOKEN/answerCallbackQuery'
            && $r['callback_query_id'] === '42');
    }

    public function test_api_returns_errors_instead_of_throwing(): void
    {
        Http::fake(['*' => Http::response(['ok' => false, 'error_code' => 400, 'description' => 'Bad Request'], 400)]);

        $this->assertSame('Bad Request', new Telegram('T', null)->api('getWebhookInfo')['description']);

        Http::fake(fn () => throw new ConnectionException('timed out'));

        $this->assertSame(['ok' => false, 'description' => 'timed out'], new Telegram('T', null)->api('getWebhookInfo'));
    }
}
