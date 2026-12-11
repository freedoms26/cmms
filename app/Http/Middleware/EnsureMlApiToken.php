<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMlApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('services.ml.token');
        $given = (string) $request->bearerToken();

        // An empty configured token switches the API off; it must never match an empty header.
        if ($expected === '' || ! hash_equals($expected, $given)) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        return $next($request);
    }
}
