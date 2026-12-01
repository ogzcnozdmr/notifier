<?php

namespace Ogzcnozdmr\Notifier\Tests;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Ogzcnozdmr\Notifier\Facades\Notifier;
use Ogzcnozdmr\Notifier\Level;
use RuntimeException;

class ExceptionTest extends TestCase
{
    public function test_it_reports_an_exception(): void
    {
        Http::fake(['*' => Http::response([], 202)]);

        Notifier::report(new RuntimeException('Order 1234 not found'));

        Http::assertSent(function (Request $request) {
            $exception = $request['exception'];

            return $request['level'] === 'error'
                && $request['title'] === 'RuntimeException: Order 1234 not found'
                && strlen($request['dedupe_key']) === 40
                && $exception['class'] === RuntimeException::class
                && $exception['message'] === 'Order 1234 not found'
                && str_ends_with($exception['file'], 'ExceptionTest.php')
                && is_int($exception['line'])
                && count($exception['trace']) > 0
                && count($exception['trace']) <= 15
                && array_keys($exception['trace'][0]) === ['file', 'line', 'call']
                && array_key_exists('request_url', $exception)
                && $exception['user_id'] === null;
        });
    }

    public function test_the_same_exception_is_throttled(): void
    {
        Http::fake(['*' => Http::response([], 202)]);

        foreach (['first', 'second', 'third'] as $message) {
            Notifier::report($this->failure($message));
        }

        Http::assertSentCount(1);
    }

    public function test_throttling_can_be_disabled(): void
    {
        config(['notifier.exceptions.throttle' => 0]);
        Http::fake(['*' => Http::response([], 202)]);

        Notifier::report($this->failure('first'));
        Notifier::report($this->failure('second'));

        Http::assertSentCount(2);
    }

    public function test_file_paths_are_relative_to_the_application(): void
    {
        $this->app->setBasePath(dirname(__DIR__));
        Notifier::fake();

        Notifier::exception(new RuntimeException('x'), Level::Critical)->send();

        Notifier::assertSent(fn ($notification) => $notification->level === Level::Critical
            && $notification->exception['file'] === 'tests/ExceptionTest.php');
    }

    public function test_reported_exceptions_reach_the_service_through_the_handler(): void
    {
        Http::fake(['*' => Http::response([], 202)]);

        Notifier::handles(new Exceptions($this->app->make(ExceptionHandler::class)));

        report(new RuntimeException('handled'));

        Http::assertSent(fn (Request $request) => $request['exception']['message'] === 'handled');
    }

    private function failure(string $message): RuntimeException
    {
        return new RuntimeException($message);
    }
}
