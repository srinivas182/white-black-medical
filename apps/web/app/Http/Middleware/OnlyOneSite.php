<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\SecondSite\SiteGate;
use App\SecondSite\SiteRules;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Of two sites only one works. The other one says so, and shows the steps for whoever is on call. */
final readonly class OnlyOneSite
{
    public function __construct(private SiteGate $gate, private SiteRules $rules) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('up', 'pulse', 'writes', 'api/site/*') || $this->gate->open()) {
            return $next($request);
        }

        $headers = ['Retry-After' => '30', 'Cache-Control' => 'no-store'];

        return $request->is('api/*') || $request->expectsJson()
            ? response()->json(['message' => ['kind' => 'failed', 'title' => 'Not at the moment', 'text' => 'This cannot be saved now. Write it on paper, and try again in a minute.']], 503, $headers)
            : response()->view('site-waits', ['steps' => $this->rules->steps], 503, $headers);
    }
}
