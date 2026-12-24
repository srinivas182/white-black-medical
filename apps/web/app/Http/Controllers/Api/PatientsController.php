<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Access\Ability;
use App\Booking\IdentityCheck;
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

    public function show(Request $request, string $centre, string $patient, PatientBook $book, PatientReport $report, IdentityCheck $check): JsonResponse
    {
        $this->allow($request, Ability::SeePatients);
        $file = $book->open($patient, $this->me($request));

        return response()->json(['patient' => $report->full($file), 'check' => $this->me($request)->may(Ability::RegisterPatients) ? $check->open($file) : null]);
    }

    /** Answers with the file that stays: the same one, or the older file of this person. */
    public function check(Request $request, string $centre, string $patient, IdentityCheck $check): JsonResponse
    {
        $this->allow($request, Ability::RegisterPatients);
        $data = $request->validate(['same' => ['nullable', 'uuid'], 'id_seen' => ['required', 'boolean']]);
        $found = Patient::query()->findOrFail($patient);

        if (isset($data['same'])) {
            return response()->json(['file' => $check->isSame($found, $data['same'], $this->me($request))->id]);
        }

        $check->isNew($found, $request->boolean('id_seen'), $this->me($request));

        return response()->json(['file' => $found->id]);
    }

    public function code(Request $request, string $centre, string $patient, IdentityCheck $check): JsonResponse
    {
        $this->allow($request, Ability::RegisterPatients);

        return response()->json(['code' => $check->code(Patient::query()->findOrFail($patient), $this->me($request))]);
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
