<?php

namespace Ogzcnozdmr\Notifier\Channels;

use Ogzcnozdmr\Notifier\Notification;
use Ogzcnozdmr\Notifier\Outcome;
use Ogzcnozdmr\Notifier\Result;

class IletiMerkezi extends Sms
{
    public function __construct(
        private readonly ?string $key,
        private readonly ?string $hash,
        private readonly ?string $sender,
        private readonly string|array|null $to,
    ) {}

    public function configured(): bool
    {
        return filled($this->key) && filled($this->hash) && filled($this->sender) && filled($this->to);
    }

    protected function deliver(Notification $notification): Result
    {
        $response = $this->http()->post('https://api.iletimerkezi.com/v1/send-sms/json', [
            'request' => [
                'authentication' => ['key' => $this->key, 'hash' => $this->hash],
                'order' => [
                    'sender' => $this->sender,
                    'iys' => '0',
                    'message' => [
                        'text' => $this->text($notification),
                        'receipents' => ['number' => $this->numbers($this->to)],
                    ],
                ],
            ],
        ]);

        $code = (int) ($response->json('response.status.code') ?? $response->status());
        $message = $response->json('response.status.message');
        $message = is_string($message) ? $message : null;

        if ($code === 200) {
            return new Result(Outcome::Delivered, $code, data: (array) $response->json('response'));
        }

        return new Result($code >= 500 || $code === 429 ? Outcome::Retry : Outcome::Rejected, $code, message: $message);
    }
}
