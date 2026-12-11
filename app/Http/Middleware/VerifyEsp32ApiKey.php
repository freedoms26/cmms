<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shared X-API-Key gate for stateless ESP32 sensor posts.
 */
class VerifyEsp32ApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = config('oil_monitoring.esp32_api_token');
        $provided = $request->header('X-API-Key');

        if (! is_string($expected) || $expected === '' || ! is_string($provided) || ! hash_equals($expected, $provided)) {
            return response()->json([
                'message' => 'Unauthorized ESP32 API key.',
            ], 401);
        }

        return $next($request);
    }
}
