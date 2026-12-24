<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Access\Ability;
use App\Country\Country;
use App\Http\Controllers\Centre\CentreController as InsideCentre;
use App\Http\Requests\PatientRequest;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PatientsController extends InsideCentre
{
    /** A search is sent in the body, so a name or ID number never ends up in the log of a server. */
    public function find(Request $request, PatientBook $book, PatientReport $report): JsonResponse
    {
        $this->allow($request, Ability::SeePatients);
        $centre = $this->centre($request);

        return response()->json([
            'patients' => $book->find(mb_substr($request->string('find')->toString(), 0, 80), $centre->country)->map($report->line(...))->all(),
            'numbers' => $report->numbers(),
            'medicalAids' => Country::of($centre->country)->medicalAids,
        ]);
    }

    public function show(Request $request, string $centre, string $patient, PatientBook $book, PatientReport $report): JsonResponse
    {
        $this->allow($request, Ability::SeePatients);

        return response()->json(['patient' => $report->full($book->open($patient, $this->me($request)))]);
    }

    public function store(PatientRequest $request, PatientBook $book, PatientReport $report): JsonResponse
    {
        $this->allow($request, Ability::RegisterPatients);
        $patient = $book->register($request->details(), $request->notSame(), $request->seconds(), $this->me($request));

        return response()->json(['patient' => $report->full($patient)], 201);
    }

    public function update(PatientRequest $request, string $centre, string $patient, PatientBook $book, PatientReport $report): JsonResponse
    {
        $this->allow($request, Ability::RegisterPatients);
        $found = Patient::query()->findOrFail($patient);
        $book->correct($found, $request->details(), $request->notSame(), $this->me($request));

        return response()->json(['patient' => $report->full($found)]);
    }
}
