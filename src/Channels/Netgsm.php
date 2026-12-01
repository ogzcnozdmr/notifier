<?php

namespace Ogzcnozdmr\Notifier\Channels;

use Ogzcnozdmr\Notifier\Notification;
use Ogzcnozdmr\Notifier\Outcome;
use Ogzcnozdmr\Notifier\Result;

class Netgsm extends Sms
{
    public function __construct(
        private readonly ?string $username,
        private readonly ?string $password,
        private readonly ?string $header,
        private readonly string|array|null $to,
    ) {}

    public function configured(): bool
    {
        return filled($this->username) && filled($this->password) && filled($this->header) && filled($this->to);
    }

    protected function deliver(Notification $notification): Result
    {
        $text = $this->text($notification);

        $response = $this->http()
            ->withBasicAuth($this->username, $this->password)
            ->post('https://api.netgsm.com.tr/sms/rest/v2/send', [
                'msgheader' => $this->header,
                'encoding' => 'TR',
                'iysfilter' => '0',
                'messages' => array_map(fn ($number) => ['msg' => $text, 'no' => $number], $this->numbers($this->to)),
            ]);

        $code = (string) ($response->json('code') ?? '');

        if ($response->serverError() || $response->status() === 429) {
            return Result::fromResponse($response);
        }

        if ($code === '00') {
            return new Result(Outcome::Delivered, $response->status(), data: (array) $response->json());
        }

        return new Result(
            Outcome::Rejected,
            $response->status(),
            message: trim('code '.$code.' '.$response->json('description')),
        );
    }
}
