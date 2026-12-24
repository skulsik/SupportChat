<?php

namespace Tests\Feature;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase as BaseTestCase;

class ApiExceptionLoggingTest extends BaseTestCase
{
    public function test_api_exception_is_logged_with_correlation_id(): void
    {
        $correlationId = 'd964cc37-10b7-4b61-aac5-1c903c40c296';
        $exception = new RuntimeException('Test API exception');

        $this->app['request']->attributes->set('correlation_id', $correlationId);
        $this->app['request']->server->set('REQUEST_URI', '/api/test');

        Log::shouldReceive('error')
            ->once()
            ->with(
                'API request failed.',
                \Mockery::on(function (array $context) use ($correlationId, $exception): bool {
                    return ($context['event'] ?? null) === 'api.exception'
                        && ($context['correlation_id'] ?? null) === $correlationId
                        && ($context['exception'] ?? null) === $exception;
                })
            );

        $this->app->make(ExceptionHandler::class)->report($exception);
    }

    public function test_api_exception_logging_does_not_include_request_body(): void
    {
        $secretMessage = 'PRIVATE_MESSAGE_MUST_NOT_BE_LOGGED';

        $this->app['request']->attributes->set(
            'correlation_id',
            'd964cc37-10b7-4b61-aac5-1c903c40c296'
        );

        $this->app['request']->server->set('REQUEST_URI', '/api/test');
        $this->app['request']->merge([
            'message' => $secretMessage,
            'password' => 'PRIVATE_PASSWORD',
            'token' => 'PRIVATE_TOKEN',
        ]);

        Log::shouldReceive('error')
            ->once()
            ->with(
                'API request failed.',
                \Mockery::on(function (array $context): bool {
                    return ! array_key_exists('message', $context)
                        && ! array_key_exists('password', $context)
                        && ! array_key_exists('token', $context);
                })
            );

        $this->app->make(ExceptionHandler::class)->report(
            new RuntimeException('Test API exception')
        );
    }
}
