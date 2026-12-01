<?php

namespace Ogzcnozdmr\Notifier;

use Illuminate\Http\Client\Factory;
use Illuminate\Support\ServiceProvider;
use Ogzcnozdmr\Notifier\Console\TestCommand;

class NotifierServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/notifier.php', 'notifier');

        $this->app->singleton(Notifier::class, fn ($app) => new Notifier($app));

        $this->app->bind(Client::class, fn ($app) => new Client(
            $app->make(Factory::class),
            $app['config']->get('notifier.url'),
            $app['config']->get('notifier.key'),
            $app['config']->get('notifier.timeout', 3),
            $app['config']->get('notifier.connect_timeout', 1),
        ));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/notifier.php' => config_path('notifier.php'),
            ], 'notifier-config');

            $this->publishesMigrations([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'notifier-migrations');

            $this->commands([TestCommand::class]);
        }
    }
}
