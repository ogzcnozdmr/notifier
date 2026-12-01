<?php

namespace Ogzcnozdmr\Notifier\Tests;

use Ogzcnozdmr\Notifier\NotifierServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [NotifierServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('notifier.url', 'https://notify.test/');
        $app['config']->set('notifier.key', 'secret');
        $app['config']->set('queue.default', 'database');
        $app['config']->set('cache.default', 'array');
    }
}
