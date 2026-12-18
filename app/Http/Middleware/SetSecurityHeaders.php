<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser hardening headers on every web response (NFR-03, SDD 9).
 *
 * The Content-Security-Policy allows scripts only from this site, so injected inline script
 * cannot run even if escaping were ever missed. It is relaxed while debugging (Laravel's error
 * page and the Vite dev server need inline / other-origin scripts).
 */
class SetSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $csp = "frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'";
        if (! config('app.debug') && ! Vite::isRunningHot()) {
            // 'unsafe-inline' for styles only: the self-hosted @font-face rules are an inline <style>.
            $csp = "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; ".$csp;
        }

        $response->headers->add([
            'Content-Security-Policy' => $csp,
            'X-Frame-Options' => 'DENY',                       // clickjacking, for older browsers
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        ]);
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
