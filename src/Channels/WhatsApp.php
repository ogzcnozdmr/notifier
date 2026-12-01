<?php

namespace Ogzcnozdmr\Notifier\Channels;

use Illuminate\Support\Str;
use Ogzcnozdmr\Notifier\Notification;
use Ogzcnozdmr\Notifier\Outcome;
use Ogzcnozdmr\Notifier\Result;
use Ogzcnozdmr\Notifier\Text;

class WhatsApp extends Channel
{
    public function __construct(
        private readonly ?string $token,
        private readonly ?string $phoneNumberId,
        private readonly string|array|null $to,
        private readonly ?string $template = null,
        private readonly string $language = 'en',
        private readonly string $version = 'v23.0',
    ) {}

    public function configured(): bool
    {
        return filled($this->token) && filled($this->phoneNumberId) && filled($this->to);
    }

    protected function deliver(Notification $notification): Result
    {
        $result = new Result(Outcome::Rejected, message: 'no recipient');

        foreach ($this->list($this->to) as $to) {
            $result = Result::fromResponse($this->http()->withToken($this->token)->post(
                "https://graph.facebook.com/{$this->version}/{$this->phoneNumberId}/messages",
                ['messaging_product' => 'whatsapp', 'to' => $to] + $this->message($notification),
            ));

            if (! $result->delivered()) {
                break;
            }
        }

        return $result;
    }

    private function message(Notification $notification): array
    {
        if (! $this->template) {
            return ['type' => 'text', 'text' => [
                'body' => Str::limit(trim(Text::heading($notification)."\n\n".Text::details($notification)), 4000),
            ]];
        }

        $details = preg_replace('/\s*\n\s*/', ' | ', Text::details($notification, 0));

        return ['type' => 'template', 'template' => [
            'name' => $this->template,
            'language' => ['code' => $this->language],
            'components' => [[
                'type' => 'body',
                'parameters' => [
                    ['type' => 'text', 'text' => Str::limit(Text::heading($notification), 200)],
                    ['type' => 'text', 'text' => Str::limit($details ?: '-', 800)],
                ],
            ]],
        ]];
    }
}
