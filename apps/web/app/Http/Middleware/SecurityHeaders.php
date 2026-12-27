<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

final class SecurityHeaders
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->set('Cross-Origin-Resource-Policy', $request->is('api/*', 'looks/*', 'shop/photos/*') ? 'cross-origin' : 'same-origin');

        // Nothing of a signed-in person stays on the disk of a shared computer. Pictures say themselves how long they may stay.
        if (Auth::hasUser() && ! str_contains((string) $headers->get('Cache-Control'), 'max-age')) {
            $headers->set('Cache-Control', 'no-store, private');
        }
        // Pages with a code or a link of one time are stricter, and stay so.
        $headers->has('Referrer-Policy') || $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // Camera and microphone only on the pages with a call, and only for this site.
        $call = $request->attributes->get(CallPage::class) === true;
        // Speaking a note, or some words for a patient: only the microphone, only on this page, and only when somebody tapped it.
        $listen = $request->routeIs('story', 'centre.tests.result', 'centre.imaging.read') && $request->boolean('listen');
        $headers->set('Permissions-Policy', $listen ? 'camera=(), microphone=(self), geolocation=()' : ($call ? 'camera=(self), microphone=(self), geolocation=()' : 'camera=(), microphone=(), geolocation='.($request->attributes->get(PlacePage::class) === true ? '(self)' : '()')));

        // The Vite dev server needs its own origin and inline code; every built version gets the strict rule.
        if (! Vite::isRunningHot()) {
            $headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "img-src 'self' data:",
                "font-src 'self' data:",
                "object-src 'none'",
                "base-uri 'none'",
                "form-action 'self'",
                "frame-ancestors 'none'",
                // The own service of a centre can have any name, so we cannot list it. Pictures and sound are locked before they leave.
                ...($call ? ["connect-src 'self' wss: https:".(app()->isProduction() ? '' : ' ws://localhost:* http://localhost:*'), "media-src 'self' blob:", "worker-src 'self' blob:"] : []),
                // To hear the own words before they go to the patient.
                ...($listen && ! $call ? ["media-src 'self' blob:"] : []),
            ]));
        }

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
