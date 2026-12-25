<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Centres\Centre;
use App\Shop\Vendor;
use App\Updates\UpdateCounter;
use App\Updates\Updates;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Counts pages of a centre or a vendor while an update is on its way. After the answer has gone out, so nobody waits for it. */
final readonly class CountForUpdates
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('began', microtime(true));

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $centre = $request->attributes->get(Centre::class) ?? $request->attributes->get(Vendor::class);
        $began = $request->attributes->get('began');

        if (($centre instanceof Centre || $centre instanceof Vendor) && is_float($began)) {
            Updates::quietly(fn () => app(UpdateCounter::class)->count($centre, (string) ($request->route()?->getName() ?? $request->route()?->uri()), $response->getStatusCode() >= 500, (int) round(1000 * (microtime(true) - $began))));
        }
    }
}
