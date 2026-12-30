<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\SecondSite\SiteGate;
use Illuminate\Http\JsonResponse;
use Throwable;

/** The hosting asks both sites each few seconds, and sends people to the one that says yes. It says nothing else. */
final class WritesController extends Controller
{
    public function __invoke(SiteGate $gate): JsonResponse
    {
        try {
            $yes = $gate->open();
        } catch (Throwable) {
            $yes = false;
        }

        return response()->json(['writes' => $yes], $yes ? 200 : 503)->header('Cache-Control', 'no-store');
    }
}
