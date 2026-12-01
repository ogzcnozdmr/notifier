<?php

namespace Ogzcnozdmr\Notifier;

use Closure;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Ogzcnozdmr\Notifier\Channels\Channel;
use Ogzcnozdmr\Notifier\Jobs\SendNotification;
use Throwable;

class Notifier
{
    private bool $reporting = false;

    /** @var array<string, Closure> */
    private array $custom = [];

    public function __construct(protected readonly Application $app) {}

    public function info(string $title, ?string $body = null): PendingNotification
    {
        return $this->notify(Level::Info, $title, $body);
    }

    public function warning(string $title, ?string $body = null): PendingNotification
    {
        return $this->notify(Level::Warning, $title, $body);
    }

    public function error(string $title, ?string $body = null): PendingNotification
    {
        return $this->notify(Level::Error, $title, $body);
    }

    public function critical(string $title, ?string $body = null): PendingNotification
    {
        return $this->notify(Level::Critical, $title, $body);
    }

    public function notify(Level $level, string $title, ?string $body = null): PendingNotification
    {
        $notification = new Notification($level, $title);
        $notification->body = $body;
        $notification->environment = $this->config('environment') ?: $this->app->environment();

        return new PendingNotification($this, $notification);
    }

    public function exception(Throwable $e, ?Level $level = null): PendingNotification
    {
        $payload = new ExceptionPayload(
            $this->app,
            (int) $this->config('exceptions.trace_frames', 15),
            (bool) $this->config('exceptions.with_query_string', false),
        );

        $level ??= Level::tryFrom((string) $this->config('exceptions.level')) ?? Level::Error;

        $pending = $this->notify($level, $payload->title($e))->dedupeKey($payload->fingerprint($e));
        $pending->notification()->exception = $payload->make($e);

        if ($command = $payload->command()) {
            $pending->context(['command' => $command]);
        }

        return $pending;
    }

    public function report(Throwable $e): void
    {
        if ($this->reporting) {
            return;
        }

        $this->reporting = true;

        try {
            $pending = $this->exception($e);

            if (! $this->throttled($pending->notification()->dedupeKey)) {
                $pending->send();
            }
        } catch (Throwable $failure) {
            static::log('Exception report failed: '.$failure->getMessage());
        } finally {
            $this->reporting = false;
        }
    }

    public function handles(Exceptions $exceptions): void
    {
        $exceptions->reportable(function (Throwable $e) {
            $this->app->make(self::class)->report($e);
        });
    }

    public function dispatch(Notification $notification): void
    {
        try {
            if (! $this->config('enabled', true)) {
                return;
            }

            foreach ($this->targets($notification) as $name) {
                $this->deliver($name, $notification);
            }
        } catch (Throwable $e) {
            static::log('Notification failed: '.$e->getMessage());
        }
    }

    public function channel(string $name): ?Channel
    {
        if (isset($this->custom[$name])) {
            return ($this->custom[$name])($this->app);
        }

        $config = (array) $this->config('channels.'.$name, []);
        $list = fn ($value) => is_string($value) ? array_values(array_filter(array_map('trim', explode(',', $value)))) : $value;

        return match ($name) {
            'service' => new Channels\Service($this->app->make(Client::class)),
            'telegram' => new Channels\Telegram(
                $config['token'] ?? null,
                $list($config['chat_id'] ?? null),
                filled($config['thread_id'] ?? null) ? (int) $config['thread_id'] : null,
            ),
            'mail' => new Channels\Mail($list($config['to'] ?? null), $config['mailer'] ?? null, $config['from'] ?? null),
            'slack' => new Channels\Slack($config['webhook_url'] ?? null),
            'discord' => new Channels\Discord($config['webhook_url'] ?? null),
            'whatsapp' => new Channels\WhatsApp(
                $config['token'] ?? null,
                $config['phone_number_id'] ?? null,
                $list($config['to'] ?? null),
                $config['template'] ?? null,
                $config['language'] ?? 'en',
                $config['version'] ?? 'v23.0',
            ),
            'webhook' => new Channels\Webhook($config['url'] ?? null, $config['secret'] ?? null, $config['headers'] ?? []),
            'database' => new Channels\Database($config['table'] ?? null, $config['connection'] ?? null),
            'netgsm' => new Channels\Netgsm(
                $config['username'] ?? null,
                $config['password'] ?? null,
                $config['header'] ?? null,
                $list($config['to'] ?? null),
            ),
            'iletimerkezi' => new Channels\IletiMerkezi(
                $config['key'] ?? null,
                $config['hash'] ?? null,
                $config['sender'] ?? null,
                $list($config['to'] ?? null),
            ),
            'fcm' => new Channels\Fcm(
                $config['credentials'] ?? null,
                $list($config['tokens'] ?? null),
                $config['topic'] ?? null,
            ),
            default => null,
        };
    }

    public function extend(string $name, Closure $factory): void
    {
        $this->custom[$name] = $factory;
    }

    public function driver(): string
    {
        return $this->config('driver') ?: (filled($this->config('url')) ? 'service' : 'direct');
    }

    /** @return list<string> */
    public function targets(?Notification $notification = null): array
    {
        if ($this->driver() === 'service') {
            return ['service'];
        }

        $channels = $notification?->channels ?: $this->config('default', []);

        return is_string($channels)
            ? array_values(array_filter(array_map('trim', explode(',', $channels))))
            : array_values((array) $channels);
    }

    private function deliver(string $name, Notification $notification): void
    {
        try {
            $channel = $this->channel($name);

            if ($channel === null) {
                static::log("Unknown channel [$name].");

                return;
            }

            if (! $channel->configured()) {
                return;
            }

            $result = $channel->notify($notification);

            if ($result->shouldRetry()) {
                $this->queue($name, $notification, $result);
            } elseif (! $result->delivered()) {
                static::log("Notification rejected ($name): ".$result->describe());
            }
        } catch (Throwable $e) {
            static::log("Notification failed ($name): ".$e->getMessage());
        }
    }

    public static function log(string $message): void
    {
        try {
            logger()->warning('[notifier] '.$message);
        } catch (Throwable) {
        }
    }

    private function queue(string $channel, Notification $notification, Result $result): void
    {
        $connection = $this->config('queue.connection') ?: $this->app['config']->get('queue.default');

        if ($this->app['config']->get("queue.connections.$connection.driver") === 'sync') {
            static::log("Notification dropped, no queue to retry on ($channel): ".$result->describe());

            return;
        }

        $job = (new SendNotification($channel, $notification))
            ->onConnection($connection)
            ->onQueue($this->config('queue.name') ?: null)
            ->delay(max(SendNotification::FIRST_DELAY, $result->retryAfter ?? 0));

        $this->app->make(Dispatcher::class)->dispatch($job);
    }

    private function throttled(?string $key): bool
    {
        $seconds = (int) $this->config('exceptions.throttle', 60);

        if ($seconds <= 0 || $key === null) {
            return false;
        }

        try {
            return ! $this->app['cache']->add('notifier:throttle:'.$key, true, $seconds);
        } catch (Throwable) {
            return false;
        }
    }

    private function config(string $key, mixed $default = null): mixed
    {
        return $this->app['config']->get('notifier.'.$key, $default);
    }
}
