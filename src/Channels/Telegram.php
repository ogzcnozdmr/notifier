<?php

namespace Ogzcnozdmr\Notifier\Channels;

use Illuminate\Support\Str;
use Ogzcnozdmr\Notifier\Notification;
use Ogzcnozdmr\Notifier\Outcome;
use Ogzcnozdmr\Notifier\Result;
use Ogzcnozdmr\Notifier\Text;
use Throwable;

class Telegram extends Channel
{
    public function __construct(
        private readonly ?string $token,
        private readonly string|int|array|null $chatId,
        private readonly ?int $threadId = null,
    ) {}

    public function configured(): bool
    {
        return filled($this->token) && filled($this->chatId);
    }

    protected function deliver(Notification $notification): Result
    {
        $heading = '<b>'.e(Text::heading($notification), false).'</b>';
        $details = Text::details($notification, markup: true);

        foreach ([3000, 1500, 600, 0] as $limit) {
            $part = Str::limit($details, $limit);
            $text = $part === '' || $limit === 0 ? $heading : $heading."\n\n".Text::bold(e($part, false), '<b>', '</b>');

            if (mb_strlen($text) <= 4096) {
                break;
            }
        }

        return $this->post($text, 'HTML', $this->keyboard($notification));
    }

    public function api(string $method, array $params = []): array
    {
        try {
            $json = $this->http()->post("https://api.telegram.org/bot{$this->token}/{$method}", $params)->json();

            return is_array($json) ? $json : ['ok' => false, 'description' => 'Invalid response'];
        } catch (Throwable $e) {
            return ['ok' => false, 'description' => $e->getMessage()];
        }
    }

    public function sendText(string $text, ?string $parseMode = null): Result
    {
        try {
            return $this->post($text, $parseMode);
        } catch (Throwable $e) {
            return new Result(Outcome::Retry, message: $e->getMessage());
        }
    }

    private function keyboard(Notification $notification): ?array
    {
        $buttons = [];

        foreach ($notification->normalizedActions() as $action) {
            $data = $notification->id.':'.$action['id'];

            if (strlen($data) <= 64) {
                $buttons[] = ['text' => $action['label'], 'callback_data' => $data];
            }
        }

        return $buttons === [] ? null : ['inline_keyboard' => [$buttons]];
    }

    private function post(string $text, ?string $parseMode, ?array $replyMarkup = null): Result
    {
        $result = new Result(Outcome::Rejected, message: 'no chat id');

        foreach ($this->list($this->chatId) as $chatId) {
            $result = Result::fromResponse($this->http()->post(
                "https://api.telegram.org/bot{$this->token}/sendMessage",
                array_filter([
                    'chat_id' => $chatId,
                    'message_thread_id' => $this->threadId,
                    'text' => $text,
                    'parse_mode' => $parseMode,
                    'link_preview_options' => ['is_disabled' => true],
                    'reply_markup' => $replyMarkup,
                ]),
            ));

            if (! $result->delivered()) {
                break;
            }
        }

        return $result;
    }
}
