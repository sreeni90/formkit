<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Headers for the cookie-free public form pages. Framing is decided per form
 * by the controller (Content-Security-Policy frame-ancestors).
 */
class PublicFormHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        // Each view carries a fresh nonce, so pages are never cached.
        $headers->set('Cache-Control', 'no-store, private');
        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', "frame-ancestors 'none'");
            $headers->set('X-Frame-Options', 'DENY');
        }

        return $response;
    }
}
