<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\OwnStart\TryingGate;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Inside a centre that HQ has not checked yet: only set-up and practice. */
final readonly class OnlySetUp
{
    public function __construct(private TryingGate $gate) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->gate->isHere() || TryingGate::mayGo($request->method(), $request->path())) {
            return $next($request);
        }

        return $request->is('centre')
            ? to_route('centre.begin')
            : to_route('centre.begin')->with('message', ['kind' => 'stopped', 'title' => 'This opens after our check', 'text' => 'Until then no real patient and no message. Everything on this page is open.']);
    }
}
