<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Booking\BookingPlanner;
use App\Booking\BookingReport;
use App\Booking\IdentityCheck;
use App\Http\Requests\BookingSettingsRequest;
use App\Patients\Patient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** What patients may book themselves, and who they are. */
final class OnlineBookingController extends CentreController
{
    public function index(Request $request, BookingReport $report): Response
    {
        $this->allow($request, Ability::PlanDiary);

        return Inertia::render('centre/OnlineBooking', [...$this->frame($request), ...$report->page($this->centre($request))]);
    }

    public function update(BookingSettingsRequest $request, BookingPlanner $planner): RedirectResponse
    {
        $this->allow($request, Ability::PlanDiary);
        $data = $request->settings();
        $planner->save($data, $this->centre($request), $this->me($request));

        return to_route('centre.booking')->with('message', $data['open'] ? $this->done('Patients can book online', 'They find you by name or town in the patient app and on the website.') : $this->done('Saved. Online booking is closed', 'Visits that are booked already stay.'));
    }

    public function check(Request $request, string $patient, IdentityCheck $check): RedirectResponse
    {
        $this->allow($request, Ability::RegisterPatients);
        $data = $request->validate(['same' => ['nullable', 'uuid'], 'id_seen' => ['required', 'boolean']]);
        $found = Patient::query()->findOrFail($patient);

        if (isset($data['same'])) {
            $file = $check->isSame($found, $data['same'], $this->me($request));

            return to_route('centre.patient', $file->id)->with('message', $this->done('Both files are one now', "The visits are in file {$file->file_number}."));
        }

        $check->isNew($found, $request->boolean('id_seen'), $this->me($request));

        return to_route('centre.patient', $patient)->with('message', $this->done("{$found->name()} is checked", 'This person can book more visits online now.'));
    }

    public function code(Request $request, string $patient, IdentityCheck $check): RedirectResponse
    {
        $this->allow($request, Ability::RegisterPatients);

        return to_route('centre.patient', $patient)->with('code', $check->code(Patient::query()->findOrFail($patient), $this->me($request)));
    }

    public function endApp(Request $request, string $patient, IdentityCheck $check): RedirectResponse
    {
        $this->allow($request, Ability::RegisterPatients);
        $check->endApp(Patient::query()->findOrFail($patient), $this->me($request));

        return to_route('centre.patient', $patient)->with('message', $this->done('The app shows this file no longer', 'Give a new code to connect it again.'));
    }
}
