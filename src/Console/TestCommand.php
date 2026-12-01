<?php

namespace Ogzcnozdmr\Notifier\Console;

use Illuminate\Console\Command;
use Ogzcnozdmr\Notifier\Client;
use Ogzcnozdmr\Notifier\Level;
use Ogzcnozdmr\Notifier\Notification;
use Ogzcnozdmr\Notifier\Notifier;

class TestCommand extends Command
{
    protected $signature = 'notifier:test {channel?* : Channels to test, defaults to the configured ones}';

    protected $description = 'Send a test notification through the configured channels';

    public function handle(Notifier $notifier, Client $client): int
    {
        $channels = $this->argument('channel') ?: $notifier->targets();

        if ($channels === []) {
            $this->components->error('No channels are configured.');

            return self::FAILURE;
        }

        $failed = false;

        foreach ($channels as $name) {
            $channel = $notifier->channel($name);

            if (! $channel?->configured()) {
                $this->components->error("$name: not configured.");
                $failed = true;

                continue;
            }

            if ($name === 'service') {
                $ping = $client->ping();

                if (! $ping->delivered()) {
                    $this->components->error('service: ping failed, '.$ping->describe());
                    $failed = true;

                    continue;
                }

                $this->components->info('service: connected as project "'.($ping->data['project'] ?? 'unknown').'".');
            }

            $notification = new Notification(Level::Info, 'Test notification');
            $notification->body = 'Sent by notifier:test.';
            $notification->environment = config('notifier.environment') ?: $this->laravel->environment();
            $notification->dedupeKey = 'notifier-test-'.$notification->id;

            $result = $channel->notify($notification);

            if ($result->delivered()) {
                $this->components->info("$name: test notification sent.");
            } else {
                $this->components->error("$name: ".$result->describe());
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
