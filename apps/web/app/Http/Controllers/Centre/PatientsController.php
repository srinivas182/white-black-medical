<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Bills\BillReport;
use App\Booking\IdentityCheck;
use App\Country\Country;
use App\Diary\DiaryReport;
use App\Http\Requests\PatientRequest;
use App\Patients\Deaths;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientReport;
use App\Quality\QualityReport;
use App\Quality\TaskDesk;
use App\Specialists\SpecialistCards;
use App\Updates\Updates;
use App\VisitPackages\PackageDesk;
use App\VisitPackages\PackageReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PatientsController extends CentreController
{
    public function index(Request $request, PatientBook $book, PatientReport $report): Response
    {
        $this->allow($request, Ability::SeePatients);
        $centre = $this->centre($request);
        $kept = $request->session()->get('find');
        $find = is_string($kept) ? $kept : '';

        return Inertia::render('centre/Patients', [
            ...$this->frame($request),
            'find' => $find,
            'patients' => $book->find($find, $centre->country)->map($report->line(...))->all(),
            'numbers' => $report->numbers(),
            'medicalAids' => Country::of($centre->country)->medicalAids,
            'doubles' => $request->session()->get('doubles'),
        ]);
    }

    /** A name or ID number never stands in the address of a page: addresses end up in logs. */
    public function find(Request $request): RedirectResponse
    {
        $this->allow($request, Ability::SeePatients);

        return to_route('centre.patients')->with('find', mb_substr($request->string('find')->toString(), 0, 80));
    }

    public function show(Request $request, string $patient, PatientBook $book, PatientReport $report, BillReport $bills, DiaryReport $diary, IdentityCheck $check): Response
    {
        $this->allow($request, Ability::SeePatients);
        $centre = $this->centre($request);
        $file = $book->open($patient, $this->me($request));

        $infections = $this->me($request)->may(Ability::SeeInfections) && app(Updates::class)->has(TaskDesk::UPDATE, $centre);

        return Inertia::render('centre/Patient', [
            // Null: this person does not look after infections, or the centre has no list.
            'apart' => $infections ? app(QualityReport::class)->apart($file) : null,
            ...$this->frame($request),
            // Null: nobody told us that this person has died.
            'died' => app(Deaths::class)->card($file, Country::of($centre->country)->timezone), 'mayTell' => $this->me($request)->may(Ability::RegisterPatients) && app(Updates::class)->has(DeathController::UPDATE, $centre),
            'visits' => $this->me($request)->may(Ability::SeeDiary) ? $diary->ofPatient($patient, $centre) : null,
            'bills' => $this->me($request)->may(Ability::SeeBills) ? $bills->ofPatient($patient) : null,
            'patient' => $report->full($file),
            'packages' => $this->me($request)->may(Ability::SeeBills) && ($sold = app(PackageDesk::class))->known($centre) ? ['mine' => app(PackageReport::class)->ofPatient($file, $centre), 'offers' => $sold->sells($centre) && ! $file->unchecked && $this->me($request)->may(Ability::MakeBills) ? app(PackageReport::class)->offers($centre, true) : []] : null,
            'check' => $this->me($request)->may(Ability::RegisterPatients) ? $check->open($file) : null,
            'specialists' => $this->me($request)->may(Ability::ReadNotes) ? app(SpecialistCards::class)->of($file, $centre, $this->me($request)) : [],
            'code' => $request->session()->get('code'),
            'medicalAids' => Country::of($centre->country)->medicalAids,
            'doubles' => $request->session()->get('doubles'),
        ]);
    }

    public function store(PatientRequest $request, PatientBook $book): RedirectResponse
    {
        $this->allow($request, Ability::RegisterPatients);
        $patient = $book->register($request->details(), $request->notSame(), $request->seconds(), $this->me($request));

        return to_route('centre.patient', $patient->id)->with('message', $this->done("{$patient->name()} is registered", "File number {$patient->file_number}."));
    }

    public function update(PatientRequest $request, string $patient, PatientBook $book): RedirectResponse
    {
        $this->allow($request, Ability::RegisterPatients);
        $found = Patient::query()->findOrFail($patient);
        $book->correct($found, $request->details(), $request->notSame(), $this->me($request));

        return to_route('centre.patient', $found->id)->with('message', $this->done('Saved', 'The correction is in the log.'));
    }
}
