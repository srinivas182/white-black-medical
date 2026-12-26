<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Links in messages are made with the address of the request. A made-up address in a request would put the link
 * of a criminal into a real message of ours. The health check of the hosting comes without our name.
 */
final class OnlyOurAddress
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var list<string> $ours */
        $ours = config()->array('platform.hosts');
        abort_unless($ours === [] || $request->is('up') || in_array($request->getHost(), $ours, true), 400);

        return $next($request);
    }
}
