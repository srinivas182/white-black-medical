<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Monitors\MonitorDoor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The door for the small program beside the monitors. It only takes. No session and no person: a key of its own. */
final class MonitorDoorController extends Controller
{
    public function say(Request $request, MonitorDoor $door): JsonResponse
    {
        $said = $door->say($this->named($request, 'place'), (string) $request->bearerToken(), $request->json('now'), $request->json('said'));

        return response()->json($said['body'], $said['status'], ['Cache-Control' => 'no-store']);
    }
}
