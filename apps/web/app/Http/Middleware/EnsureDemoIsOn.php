<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The clickable screens have no sign-in, so they are off unless the environment turns them on. */
final class EnsureDemoIsOn
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config()->boolean('platform.demo'), 404);

        return $next($request);
    }
}
