<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Watch\MinuteBook;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Counts pages of everybody, also of visitors and phone apps: only how many, how many broke, how many were slow. */
final class CountPages
{
    /** Pages where seconds count. Few people open them, so their trouble would be lost between all others. */
    private const array BOARD = ['centre/first-hour', 'centre/first-hour/*', 'centre/emergency-board', 'centre/emergency-board/*', 'centre/ambulances', 'centre/ambulances/*', 'ambulance', 'ambulance/*'];

    private const string BEGAN = 'page_began';

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set(self::BEGAN, microtime(true));

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $began = $request->attributes->get(self::BEGAN);

        // Machines that ask if we live are no visitors. They would hide errors behind many good answers.
        if (is_float($began) && ! $request->is('up', 'pulse', 'writes', 'api/cells/*', 'api/site/*')) {
            app(MinuteBook::class)->page($response->getStatusCode() >= 500, (int) round(1000 * (microtime(true) - $began)), $request->is(...self::BOARD));
        }
    }
}
