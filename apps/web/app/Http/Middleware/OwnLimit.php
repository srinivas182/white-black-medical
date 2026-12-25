<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * Each page counts for itself. As it comes, all pages with "throttle:30,1" share one counter per address:
 * the screen in a waiting room, which asks all the time, would shut the call links of everybody in the same building.
 */
final class OwnLimit extends ThrottleRequests
{
    /** @param  Request  $request */
    protected function resolveRequestSignature($request): string
    {
        return hash('sha256', parent::resolveRequestSignature($request).'|'.$request->method().'|'.$request->route()?->uri());
    }
}
