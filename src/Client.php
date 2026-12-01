<?php

namespace Ogzcnozdmr\Notifier;

use Composer\InstalledVersions;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Throwable;

class Client
{
    public function __construct(
        private readonly Factory $http,
        private readonly ?string $url,
        private readonly ?string $key,
        private readonly int|float $timeout = 3,
        private readonly int|float $connectTimeout = 1,
    ) {}

    public function configured(): bool
    {
        return filled($this->url) && filled($this->key);
    }

    public function send(array $payload, string $idempotencyKey): Result
    {
        return $this->attempt(fn (PendingRequest $request) => $request
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('notifications', $payload));
    }

    public function ping(): Result
    {
        return $this->attempt(fn (PendingRequest $request) => $request->get('ping'));
    }

    private function attempt(callable $callback): Result
    {
        try {
            return Result::fromResponse($callback($this->request()));
        } catch (Throwable $e) {
            return new Result(Outcome::Retry, message: $e->getMessage());
        }
    }

    private function request(): PendingRequest
    {
        return $this->http
            ->baseUrl(rtrim((string) $this->url, '/').'/api/v1')
            ->withToken((string) $this->key)
            ->withUserAgent('notifier-php/'.$this->version())
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeout)
            ->connectTimeout($this->connectTimeout);
    }

    private function version(): string
    {
        return rescue(fn () => InstalledVersions::getPrettyVersion('ogzcnozdmr/notifier'), null, false) ?? 'dev';
    }
}
