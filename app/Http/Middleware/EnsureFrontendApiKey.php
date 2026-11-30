<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only the Next.js website (which holds the shared secret) may call the inquiry API.
 */
class EnsureFrontendApiKey
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('inquiries.api_key');

        if ($expected === '') {
            abort(Response::HTTP_SERVICE_UNAVAILABLE, 'Inquiry API is not configured.');
        }

        $provided = (string) $request->bearerToken();

        if (! hash_equals($expected, $provided)) {
            abort(Response::HTTP_UNAUTHORIZED, 'Invalid API key.');
        }

        return $next($request);
    }
}
