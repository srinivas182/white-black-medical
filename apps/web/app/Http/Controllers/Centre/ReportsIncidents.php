<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\Patients\Patient;
use App\Safety\Incident;
use App\Safety\IncidentDesk;
use App\Safety\NoticeCentre;
use App\Safety\NoticeDesk;
use App\Safety\SafetyRules;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What everybody in a centre can do for safety: the same for the website and the care app. */
trait ReportsIncidents
{
    protected function reportIncident(Request $request, IncidentDesk $desk, SafetyRules $rules): Incident
    {
        $this->allow($request, Ability::ReportIncident);
        $data = $request->validate([
            'kind' => ['required', Rule::in($rules->kinds())], 'harm' => ['required', Rule::in($rules->harms())], 'words' => ['required', 'string', 'min:10', 'max:2000'], 'place' => ['nullable', 'string', 'max:120'],
            'day' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now(Country::zone())->toDateString(), 'after:'.now(Country::zone())->subYears(2)->toDateString()], 'patient' => ['nullable', 'uuid'], 'named' => ['required', 'boolean'],
        ], ['kind.*' => 'Choose what it was about.', 'harm.*' => 'Choose how bad it was.', 'words.*' => 'Say in a few words what happened.', 'place.*' => 'Use at most 120 letters.', 'day.*' => 'Choose the day. It cannot be in the future.']);
        $me = $this->me($request);
        $patient = ($data['patient'] ?? null) !== null && $me->may(Ability::SeePatients) ? Patient::query()->whereKey($data['patient'])->firstOrFail()->id : null;

        return $desk->report(['kind' => $data['kind'], 'harm' => $data['harm'], 'words' => trim($data['words']), 'place' => trim($data['place'] ?? ''), 'day' => $data['day']], $patient, $me, (bool) $data['named']);
    }

    /** Everybody may read a notice. It can save a patient. */
    protected function noticeFor(Request $request, string $id, NoticeDesk $desk): NoticeCentre
    {
        $this->allow($request, Ability::ReportIncident);
        $place = NoticeCentre::ofCentre($this->centre($request)->id)->with('notice')->where('notice_id', $id)->firstOrFail();
        $desk->seen($place, $this->me($request));

        return $place;
    }

    protected function answerNotice(Request $request, string $id, NoticeDesk $desk): void
    {
        $place = $this->noticeFor($request, $id, $desk);
        abort_unless($this->me($request)->may(Ability::HandleSafety) || ($place->notice->kind === 'recall' && $this->me($request)->may(Ability::SeeStore)), 403);
        $found = $request->validate(['found' => ['nullable', 'integer', 'between:0,100000']], ['found.*' => 'Type a number. 0 if none are left.'])['found'] ?? null;
        $desk->answer($place, $found === null ? null : (int) $found, $this->me($request));
    }
}
