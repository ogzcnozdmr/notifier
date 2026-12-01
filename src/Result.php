<?php

namespace Ogzcnozdmr\Notifier;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;

final readonly class Result
{
    public function __construct(
        public Outcome $outcome,
        public ?int $status = null,
        public ?int $retryAfter = null,
        public ?string $message = null,
        public array $data = [],
    ) {}

    public static function fromResponse(Response $response): self
    {
        $status = $response->status();
        $json = rescue(fn () => $response->json(), null, false);
        $data = is_array($json) ? $json : [];
        $message = $data['message'] ?? $data['description'] ?? $data['error']['message'] ?? null;
        $message = is_string($message) ? Str::limit($message, 300) : null;

        if ($response->successful()) {
            return new self(Outcome::Delivered, $status, data: $data);
        }

        if ($status === 408 || $status === 429 || $status >= 500) {
            $retryAfter = $response->header('Retry-After');

            if (! ctype_digit($retryAfter)) {
                $retryAfter = $data['parameters']['retry_after'] ?? $data['retry_after'] ?? null;
            }

            return new self(
                Outcome::Retry,
                $status,
                is_numeric($retryAfter) ? (int) ceil((float) $retryAfter) : null,
                $message,
            );
        }

        return new self(Outcome::Rejected, $status, message: $message);
    }

    public function delivered(): bool
    {
        return $this->outcome === Outcome::Delivered;
    }

    public function shouldRetry(): bool
    {
        return $this->outcome === Outcome::Retry;
    }

    public function describe(): string
    {
        return trim(($this->status === null ? 'failed' : 'HTTP '.$this->status).' '.$this->message);
    }
}
