<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Centres\CentreDoor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** App: the centre is in the address, /api/v1/centres/{centre}/... */
final readonly class EnterCentreByAddress
{
    public function __construct(private CentreDoor $door) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->route('centre');

        return $this->door->enter($request, is_string($id) ? $id : null, $request->routeIs('api.centre.arrive'), $next)
            ?? response()->json(['message' => ['kind' => 'stopped', 'title' => 'Choose where you work', 'text' => 'You have no open access there. Ask the owner if this is wrong.']], 404);
    }
}
