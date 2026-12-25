<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pages where camera, microphone and the call service may be used. Everywhere else the browser keeps them shut.
 * A browser reads these rules only with a fresh page, so a step inside the website becomes a real load.
 */
final class CallPage
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->hasHeader('X-Inertia')) {
            // The words for the person come with the fresh page, not with this answer.
            $request->hasSession() && $request->session()->reflash();

            return Inertia::location($request->fullUrl());
        }

        $request->attributes->set(self::class, true);

        return $next($request);
    }
}
