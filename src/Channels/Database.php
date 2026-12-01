<?php

namespace Ogzcnozdmr\Notifier\Channels;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Ogzcnozdmr\Notifier\Notification;
use Ogzcnozdmr\Notifier\Outcome;
use Ogzcnozdmr\Notifier\Result;

class Database extends Channel
{
    public function __construct(
        private readonly ?string $table = 'notifier_notifications',
        private readonly ?string $connection = null,
    ) {}

    public function configured(): bool
    {
        return filled($this->table);
    }

    protected function deliver(Notification $notification): Result
    {
        $data = $notification->toArray();
        $json = fn ($value) => $value === null ? null : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        DB::connection($this->connection)->table($this->table)->insertOrIgnore([
            'id' => $notification->id,
            'level' => $data['level'],
            'title' => $data['title'],
            'body' => $data['body'] ?? null,
            'url' => $data['url'] ?? null,
            'context' => $json($data['context'] ?? null),
            'exception' => $json($data['exception'] ?? null),
            'environment' => $data['environment'] ?? null,
            'occurred_at' => Carbon::parse($notification->occurredAt),
            'created_at' => now(),
        ]);

        return new Result(Outcome::Delivered);
    }
}
