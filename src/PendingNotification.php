<?php

namespace Ogzcnozdmr\Notifier;

final class PendingNotification
{
    public function __construct(
        private readonly Notifier $notifier,
        private readonly Notification $notification,
    ) {}

    public function body(?string $body): static
    {
        $this->notification->body = $body;

        return $this;
    }

    public function url(?string $url): static
    {
        $this->notification->url = $url;

        return $this;
    }

    public function context(array $context): static
    {
        $this->notification->context = [...$this->notification->context, ...$context];

        return $this;
    }

    public function channels(string ...$channels): static
    {
        $this->notification->channels = $channels;

        return $this;
    }

    public function dedupeKey(?string $key): static
    {
        $this->notification->dedupeKey = $key;

        return $this;
    }

    /** @param  array<string, string>  $actions  Action id => button label. */
    public function actions(array $actions): static
    {
        $this->notification->actions = array_map(
            fn ($id, $label) => ['id' => (string) $id, 'label' => (string) $label],
            array_keys($actions),
            $actions,
        );

        return $this;
    }

    public function callbackUrl(?string $url): static
    {
        $this->notification->callbackUrl = $url;

        return $this;
    }

    public function notification(): Notification
    {
        return $this->notification;
    }

    public function send(): void
    {
        $this->notifier->dispatch($this->notification);
    }
}
