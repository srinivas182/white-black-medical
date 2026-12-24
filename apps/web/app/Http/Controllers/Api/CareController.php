<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Access\Ability;
use App\Access\RoleBook;
use App\Care\CareBook;
use App\Care\CareReport;
use App\Country\Country;
use App\Http\Controllers\Centre\CentreController as InsideCentre;
use App\Http\Requests\TreatmentRequest;
use App\Http\Requests\VitalsRequest;
use App\Http\Requests\WalkInRequest;
use App\Patients\Patient;
use App\Queue\Place;
use App\Queue\WaitingRoom;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The same rules as on the website. Each step answers with the whole page. */
final class CareController extends InsideCentre
{
    public function __construct(RoleBook $roles, private readonly CareReport $report, private readonly CareBook $book)
    {
        parent::__construct($roles);
    }

    public function index(Request $request, string $centre, string $patient): JsonResponse
    {
        $this->allow($request, Ability::GiveCare);

        return response()->json($this->report->page(Patient::query()->findOrFail($patient), $this->centre($request), $this->me($request)));
    }

    public function measure(VitalsRequest $request, string $centre, string $patient): JsonResponse
    {
        $this->allow($request, Ability::GiveCare);
        $country = Country::of($this->centre($request)->country);
        $this->book->measure(Patient::query()->findOrFail($patient), $request->values(), $request->string('note')->trim()->toString(), $request->takenAt($country), $request->string('key')->toString(), $country, $this->me($request));

        return $this->index($request, $centre, $patient);
    }

    public function correct(VitalsRequest $request, string $centre, string $patient, string $set): JsonResponse
    {
        $this->allow($request, Ability::GiveCare);
        $this->book->correct($set, Patient::query()->findOrFail($patient), $request->values(), $request->string('note')->trim()->toString(), $request->string('why')->squish()->toString(), $request->string('key')->toString(), $this->me($request));

        return $this->index($request, $centre, $patient);
    }

    public function treat(TreatmentRequest $request, string $centre, string $patient): JsonResponse
    {
        $this->allow($request, Ability::GiveCare);
        $words = $this->book->treat(Patient::query()->findOrFail($patient), $request->service(), $request->string('what')->squish()->toString(), $request->items(), $request->string('key')->toString(), Country::of($this->centre($request)->country), $this->me($request));

        return response()->json([...(array) $this->index($request, $centre, $patient)->getData(true), 'words' => $words]);
    }

    public function urgency(WalkInRequest $request, string $centre, string $patient, WaitingRoom $room): JsonResponse
    {
        $this->allow($request, Ability::GiveCare);
        $this->allow($request, Ability::SeeQueue);
        $visit = $this->book->visitNow(Patient::query()->findOrFail($patient), Country::of($this->centre($request)->country));
        $room->urgent(Place::query()->where('visit_id', $visit?->id)->firstOrFail(), $request->urgency(), $request->because(), $this->me($request));

        return $this->index($request, $centre, $patient);
    }
}
