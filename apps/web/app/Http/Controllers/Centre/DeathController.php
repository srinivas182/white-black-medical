<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\Patients\Deaths;
use App\Patients\PatientBook;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Somebody told us that a patient has died. */
final class DeathController extends CentreController
{
    public const string UPDATE = 'has-died';

    public function tell(Request $request, Deaths $deaths, PatientBook $book): RedirectResponse
    {
        $this->open($request);
        $today = Country::of($this->centre($request)->country)->today()->toDateString();
        $said = $request->validate(['told' => ['required', 'string', 'min:2', 'max:200'], 'day' => ['nullable', 'date_format:Y-m-d', "before_or_equal:{$today}"], 'sure' => ['accepted']], ['told.*' => 'Write who told you.', 'day.*' => 'Choose a day that is not later than today, or leave it empty.', 'sure.*' => 'Look at the name and the birth date once more, and tick it.']);
        $patient = $book->open($this->named($request, 'patient'), $this->me($request));
        $out = $deaths->tell($patient, $said['day'] ?? null, str($said['told'])->squish()->toString(), $this->me($request));
        $stopped = array_filter([$out['visits'] > 0 ? "Visits taken out of the diary: {$out['visits']}." : '', $out['plans'] > 0 ? "Care programmes that ended: {$out['plans']}." : '', $out['stays'] > 0 ? 'A stay in hospital is still open. Look at it.' : '']);

        return to_route('centre.patient', $patient->id)->with('message', $this->calmly('It is written down', trim('Nothing is sent to this phone any more. '.implode(' ', $stopped))));
    }

    public function mistake(Request $request, Deaths $deaths, PatientBook $book): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['why' => ['required', 'string', 'min:3', 'max:200']], ['why.*' => 'Write how the mistake happened.']);
        $patient = $book->open($this->named($request, 'patient'), $this->me($request));
        $deaths->mistake($patient, str($said['why'])->squish()->toString(), $this->me($request));

        return to_route('centre.patient', $patient->id)->with('message', $this->calmly('Taken back', 'Messages can go out again. Visits and programmes do not come back by themselves: make them new.'));
    }

    private function open(Request $request): void
    {
        $this->allow($request, Ability::RegisterPatients);
        abort_unless(app(Updates::class)->has(self::UPDATE, $this->centre($request)), 404);
    }
}
