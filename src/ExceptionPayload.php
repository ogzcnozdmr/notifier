<?php

namespace Ogzcnozdmr\Notifier;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

final class ExceptionPayload
{
    public function __construct(
        private readonly Application $app,
        private readonly int $frames = 15,
        private readonly bool $withQueryString = false,
    ) {}

    public function make(Throwable $e): array
    {
        $request = $this->request();

        return [
            'class' => mb_substr($e::class, 0, 255),
            'message' => Str::limit($e->getMessage(), 997),
            'file' => $this->relative($e->getFile()),
            'line' => $e->getLine(),
            'trace' => $this->trace($e),
            'request_url' => $request === null ? null : mb_substr(
                $this->withQueryString ? $request->fullUrl() : $request->url(), 0, 2000
            ),
            'request_method' => $request?->method(),
            'user_id' => $this->userId($request),
        ];
    }

    public function fingerprint(Throwable $e): string
    {
        return sha1($e::class.'|'.$this->relative($e->getFile()).'|'.$e->getLine());
    }

    public function title(Throwable $e): string
    {
        return trim(class_basename($e).': '.$e->getMessage(), ': ');
    }

    public function command(): ?string
    {
        if (! $this->app->runningInConsole() || $this->app->runningUnitTests()) {
            return null;
        }

        $name = $_SERVER['argv'][1] ?? null;

        return is_string($name) ? $name : null;
    }

    private function trace(Throwable $e): array
    {
        $frames = [];

        foreach (array_slice($e->getTrace(), 0, $this->frames) as $frame) {
            $call = ($frame['class'] ?? '').($frame['type'] ?? '').($frame['function'] ?? '');

            $frames[] = [
                'file' => isset($frame['file']) ? $this->relative($frame['file']) : null,
                'line' => $frame['line'] ?? null,
                'call' => $call === '' ? null : mb_substr($call, 0, 255),
            ];
        }

        return $frames;
    }

    private function relative(string $path): string
    {
        $base = rtrim($this->app->basePath(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        return mb_substr(str_starts_with($path, $base) ? substr($path, strlen($base)) : $path, 0, 500);
    }

    private function request(): ?Request
    {
        if ($this->app->runningInConsole() || ! $this->app->bound('request')) {
            return null;
        }

        return $this->app->make('request');
    }

    private function userId(?Request $request): ?string
    {
        $id = rescue(fn () => $request?->user()?->getAuthIdentifier(), null, false);

        return $id === null ? null : (string) $id;
    }
}
