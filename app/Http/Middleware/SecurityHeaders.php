<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline browser security headers for every web response.
 * (No Content-Security-Policy: the storefront/admin rely on inline
 * styles and scripts, so a strict CSP would need a nonce refactor;
 * frame-ancestors via X-Frame-Options covers clickjacking.)
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        if ($request->secure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // PHP adds X-Powered-By by default; it only advertises the
        // runtime version to fingerprinting. header_remove() warns
        // (converted to an exception) once output has started, e.g.
        // when the kernel handles multiple requests in CLI/tests.
        if (! headers_sent() && function_exists('header_remove')) {
            header_remove('X-Powered-By');
        }

        return $response;
    }
}
