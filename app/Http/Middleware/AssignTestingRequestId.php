<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AssignTestingRequestId
{
    public const ATTRIBUTE = 'testing_request_id';

    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment('testing')) {
            return $next($request);
        }

        $requestId = (string) Str::uuid();
        $request->attributes->set(self::ATTRIBUTE, $requestId);

        $response = $next($request);
        $response->headers->set('X-Request-ID', $requestId);

        return $response;
    }
}
