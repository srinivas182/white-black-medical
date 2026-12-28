<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\LabMachines\MachineDoor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The door for the small program beside a machine of a laboratory. It only takes. No session and no person: a key of its own. */
final class MachineDoorController extends Controller
{
    public function say(Request $request, MachineDoor $door): JsonResponse
    {
        $said = $request->json('said');

        return $this->answer($door->say($this->named($request, 'place'), (string) $request->bearerToken(), is_string($said) ? $said : '', $request->json('cut') === true));
    }

    public function beat(Request $request, MachineDoor $door): JsonResponse
    {
        [$queue, $trouble] = [$request->json('queue'), $request->json('trouble')];

        return $this->answer($door->beat($this->named($request, 'place'), (string) $request->bearerToken(), is_int($queue) ? $queue : 0, is_string($trouble) ? $trouble : ''));
    }

    /** @param  array{status: int, body: array<string, mixed>}  $said */
    private function answer(array $said): JsonResponse
    {
        return response()->json($said['body'], $said['status'], ['Cache-Control' => 'no-store']);
    }
}
