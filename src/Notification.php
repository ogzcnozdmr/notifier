<?php

namespace Ogzcnozdmr\Notifier;

use Illuminate\Support\Str;

final class Notification
{
    public readonly string $id;

    public readonly string $occurredAt;

    public ?string $body = null;

    public ?string $url = null;

    public array $context = [];

    public array $channels = [];

    public ?string $dedupeKey = null;

    public ?string $environment = null;

    public ?array $exception = null;

    /** @var list<array{id: string, label: string}> */
    public array $actions = [];

    public ?string $callbackUrl = null;

    // Name of the application the notification came from, shown instead of app.name.
    public ?string $source = null;

    public function __construct(
        public readonly Level $level,
        public readonly string $title,
        ?string $occurredAt = null,
        ?string $id = null,
    ) {
        $this->id = $id ?? (string) Str::uuid();
        $this->occurredAt = $occurredAt ?? now()->toIso8601String();
    }

    public function toArray(): array
    {
        return array_filter([
            'level' => $this->level->value,
            'title' => Str::limit($this->title, 197),
            'body' => $this->body === null ? null : Str::limit($this->body, 3997),
            'url' => $this->url === null ? null : mb_substr($this->url, 0, 2000),
            'context' => $this->normalizedContext(),
            'channels' => array_slice(array_values($this->channels), 0, 10),
            'dedupe_key' => $this->dedupeKey === null ? null : mb_substr($this->dedupeKey, 0, 100),
            'environment' => $this->environment === null ? null : mb_substr($this->environment, 0, 50),
            'occurred_at' => $this->occurredAt,
            'exception' => $this->exception,
            'actions' => $this->normalizedActions(),
            'callback_url' => $this->callbackUrl === null ? null : mb_substr($this->callbackUrl, 0, 2000),
        ], fn ($value) => $value !== null && $value !== []);
    }

    /** @return list<array{id: string, label: string}> */
    public function normalizedActions(): array
    {
        $actions = [];

        foreach ($this->actions as $action) {
            $id = (string) ($action['id'] ?? '');
            $label = trim((string) ($action['label'] ?? ''));

            if (preg_match('/^[A-Za-z0-9_-]{1,20}$/', $id) && $label !== '') {
                $actions[] = ['id' => $id, 'label' => mb_substr($label, 0, 30)];
            }
        }

        return $actions;
    }

    private function normalizedContext(): array
    {
        $context = [];

        foreach (array_slice($this->context, 0, 30, true) as $key => $value) {
            if ($value instanceof \BackedEnum) {
                $value = $value->value;
            } elseif ($value instanceof \Stringable) {
                $value = (string) $value;
            }

            if ($value !== null && ! is_scalar($value)) {
                $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
            }

            if (is_string($value)) {
                $value = Str::limit($value, 497);
            }

            $context[mb_substr((string) $key, 0, 50)] = $value;
        }

        return $context;
    }
}
