<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class CorrelationIdMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $correlationId = $request->header('X-Correlation-ID');

        if (! is_string($correlationId) || ! Str::isUuid($correlationId)) {
            $correlationId = (string) Str::uuid();
        }

        $request->attributes->set('correlation_id', $correlationId);

        $logger = Log::channel();
        $logger->withContext([
            'correlation_id' => $correlationId,
        ]);

        try {
            $response = $next($request);
            $response->headers->set('X-Correlation-ID', $correlationId);

            return $response;
        } finally {
            $logger->withoutContext(['correlation_id']);
        }
    }
}
