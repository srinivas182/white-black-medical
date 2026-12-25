<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Access\Ability;
use App\Booking\FormReader;
use App\Country\Country;
use App\Diary\Diary;
use App\Diary\DiaryReport;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Http\Controllers\Centre\CentreController as InsideCentre;
use App\Http\Requests\VisitRequest;
use App\Patients\Patient;
use App\VisitPackages\PackageReport;
use App\Ways\WayReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Working hours, rooms and the waiting list are planned on the website. */
final class DiaryController extends InsideCentre
{
    public function day(Request $request, DiaryReport $report): JsonResponse
    {
        $this->allow($request, Ability::SeeDiary);
        $day = $request->validate(['day' => ['nullable', 'date_format:Y-m-d']])['day'] ?? Country::of($this->centre($request)->country)->today()->toDateString();

        return response()->json($report->day($this->centre($request), $day));
    }

    public function form(Request $request, string $centre, string $patient, DiaryReport $report): JsonResponse
    {
        $this->allow($request, Ability::BookVisits);
        $data = $request->validate(['service' => ['nullable', 'uuid'], 'person' => ['nullable', 'uuid'], 'day' => ['nullable', 'date_format:Y-m-d'], 'visit' => ['nullable', 'uuid']]);
        $moving = isset($data['visit']) ? Visit::query()->where('patient_id', $patient)->whereKey($data['visit'])->firstOrFail() : null;

        return response()->json($report->form(Patient::query()->findOrFail($patient), $this->centre($request), $data['service'] ?? null, $data['person'] ?? null, $data['day'] ?? null, $moving));
    }

    public function store(VisitRequest $request, string $centre, string $patient, Diary $diary, DiaryReport $report): JsonResponse
    {
        $this->allow($request, Ability::BookVisits);
        $visit = $diary->book($request->wish(), $patient, $request->string('key')->toString(), $this->centre($request), $this->me($request));

        return response()->json(['visit' => $report->full($visit, $this->centre($request))], 201);
    }

    public function show(Request $request, string $centre, string $visit, DiaryReport $report, FormReader $forms): JsonResponse
    {
        $this->allow($request, Ability::SeeDiary);
        $found = Visit::query()->findOrFail($visit);

        return response()->json(['visit' => $report->full($found, $this->centre($request)), 'form' => $forms->read($found, $this->me($request)), 'steps' => app(WayReport::class)->short($found, $this->centre($request)), 'package' => app(PackageReport::class)->forVisit($found), 'mayTake' => $this->me($request)->may(Ability::MakeBills) || $this->me($request)->may(Ability::HoldOnline)]);
    }

    public function update(VisitRequest $request, string $centre, string $visit, Diary $diary, DiaryReport $report): JsonResponse
    {
        $this->allow($request, Ability::BookVisits);
        $found = Visit::query()->findOrFail($visit);
        $diary->move($found, $request->wish($found), $request->string('why')->squish()->toString(), $this->centre($request), $this->me($request));

        return response()->json(['visit' => $report->full($found->refresh(), $this->centre($request))]);
    }

    public function step(Request $request, string $centre, string $visit, Diary $diary, DiaryReport $report): JsonResponse
    {
        $this->allow($request, Ability::BookVisits);
        $to = VisitState::from($request->validate(['to' => ['required', Rule::in(['booked', 'arrived', 'inside', 'done', 'missed'])]])['to']);
        $found = Visit::query()->findOrFail($visit);
        $diary->step($found, $to, $this->centre($request), $this->me($request));

        return response()->json(['visit' => $report->full($found->refresh(), $this->centre($request))]);
    }

    public function cancel(Request $request, string $centre, string $visit, Diary $diary, DiaryReport $report): JsonResponse
    {
        $this->allow($request, Ability::BookVisits);
        $why = trim($request->validate(['reason' => ['required', 'string', 'max:200']], ['reason.*' => 'Type the reason.'])['reason']);
        $found = Visit::query()->findOrFail($visit);
        $diary->cancel($found, $why, $this->centre($request), $this->me($request));

        return response()->json(['visit' => $report->full($found->refresh(), $this->centre($request))]);
    }
}
