<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Access\Ability;
use App\Http\Controllers\Centre\CentreController as InsideCentre;
use App\Http\Requests\WalkInRequest;
use App\Queue\Place;
use App\Queue\QueueReport;
use App\Queue\WaitingRoom;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Each step answers with the whole queue, so the phone never shows an old one. Screens are connected on the website. */
final class QueueController extends InsideCentre
{
    public function index(Request $request, QueueReport $report): JsonResponse
    {
        $this->allow($request, Ability::SeeQueue);

        return response()->json($report->page($this->centre($request)));
    }

    public function store(WalkInRequest $request, string $centre, string $patient, WaitingRoom $room): JsonResponse
    {
        $this->allow($request, Ability::SeeQueue);
        $request->validate(['key' => ['required']]);
        $place = $room->walkIn($patient, $request->string('service')->toString(), $request->person(), $request->urgency(), $request->because(), $request->string('key')->toString(), $this->centre($request), $this->me($request));

        return response()->json(['number' => $place->number], 201);
    }

    public function call(Request $request, string $centre, string $place, WaitingRoom $waiting, QueueReport $report): JsonResponse
    {
        $this->allow($request, Ability::SeeQueue);
        $data = $request->validate(['room' => ['nullable', 'uuid']]);
        $waiting->call(Place::query()->findOrFail($place), $data['room'] ?? null, $this->centre($request), $this->me($request));

        return $this->index($request, $report);
    }

    public function again(Request $request, string $centre, string $place, WaitingRoom $waiting, QueueReport $report): JsonResponse
    {
        $this->allow($request, Ability::SeeQueue);
        $waiting->again(Place::query()->findOrFail($place));

        return $this->index($request, $report);
    }

    public function notThere(Request $request, string $centre, string $place, WaitingRoom $waiting, QueueReport $report): JsonResponse
    {
        $this->allow($request, Ability::SeeQueue);
        $waiting->notThere(Place::query()->findOrFail($place), $this->centre($request), $this->me($request));

        return $this->index($request, $report);
    }

    public function urgency(WalkInRequest $request, string $centre, string $place, WaitingRoom $waiting, QueueReport $report): JsonResponse
    {
        $this->allow($request, Ability::SeeQueue);
        $waiting->urgent(Place::query()->findOrFail($place), $request->urgency(), $request->because(), $this->me($request));

        return $this->index($request, $report);
    }
}
