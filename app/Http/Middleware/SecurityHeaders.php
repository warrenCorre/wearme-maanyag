<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    private const HEADERS = [
        // No other website may show the store's pages inside its own, where a click could be tricked.
        'X-Frame-Options' => 'DENY',
        'Content-Security-Policy' => "frame-ancestors 'none'; base-uri 'self'; form-action 'self'",
        // Files are what the server says they are; the browser must not guess.
        'X-Content-Type-Options' => 'nosniff',
        // Other websites learn at most the store's address, never the page.
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
    ];

    /**
     * Send the browser's safety rules with every page. A page that already set a stricter one keeps it.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        // Only over HTTPS, so a local http address keeps working.
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
