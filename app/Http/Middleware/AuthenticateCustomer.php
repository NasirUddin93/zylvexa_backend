<?php

namespace App\Http\Middleware;

use App\Models\CustomerToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateCustomer
{
    /**
     * Authenticate a customer via the X-Customer-Token header sent by the Next.js BFF.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $rawToken = (string) $request->header('X-Customer-Token', '');
        $token = CustomerToken::findValidToken($rawToken);

        if ($token === null || $token->user === null) {
            abort(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        $token->forceFill(['last_used_at' => now()])->saveQuietly();
        $request->attributes->set('customer', $token->user);
        $request->attributes->set('customer_token', $token);

        return $next($request);
    }
}
