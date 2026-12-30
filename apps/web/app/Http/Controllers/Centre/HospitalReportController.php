<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Files\Table;
use App\HospitalReports\HospitalGoal;
use App\HospitalReports\HospitalLimits;
use App\HospitalReports\HospitalMonths;
use App\HospitalReports\HospitalReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as File;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Beds, waits and infections of a hospital, without names. */
final class HospitalReportController extends CentreController
{
    public function index(Request $request, HospitalReport $report, HospitalMonths $months, ActivityLog $log): Response
    {
        $this->open($request);
        [$centre, $me] = [$this->centre($request), $this->me($request)];
        $log->centre($me, 'hospital.opened');

        return Inertia::render('centre/HospitalReport', [
            ...$this->frame($request), 'report' => $report->page($centre, $this->period($request)),
            'together' => ['yes' => $centre->hospital_counted_since !== null, 'since' => $centre->hospital_counted_since?->toDateString(), 'may' => $me->may(Ability::ManageConnections), 'others' => $centre->hospital_counted_since === null ? null : $months->others()],
            'mayGoal' => $me->may(Ability::SetUpWards),
        ]);
    }

    public function file(Request $request, HospitalReport $report, ActivityLog $log): File
    {
        $this->open($request);
        $r = $report->page($this->centre($request), $this->period($request));
        $log->centre($this->me($request), 'hospital.taken');
        $say = fn (int|float|null $v): string => $v === null ? 'no number' : (string) $v;
        $lines = [['Beds, waits and infections'], ["{$r['from']} to {$r['to']}"], ['Made', $r['made']], ['No number means: nothing was written down, or fewer than '.$r['safe'].' patients. It is not zero.'], ['The rows stand by name, not by result.'], [],
            ['Ward', 'Patients', 'Nights', 'Beds in use, percent', 'Nights counted', 'Wait for a bed, minutes, middle', 'Wait for a bed, nine of ten', 'Wait to go, minutes, middle', 'Wait to go, nine of ten', 'Stay, nights, middle', 'Not planned, percent', 'Over 65, percent', 'Infections that began here', 'For 1000 nights']];

        foreach ([...$r['wards'], ['name' => 'Whole hospital', 'now' => $r['all']]] as $w) {
            $n = $w['now'];
            $lines[] = [$w['name'], $say($n['people']), $say($n['nights']), $say($n['beds']), "{$n['counted']} of {$r['nights']}", $say($n['bed']['middle'] ?? null), $say($n['bed']['nine'] ?? null), $say($n['going']['middle'] ?? null), $say($n['going']['nine'] ?? null), $say($n['stay']), $say($n['unplanned']), $say($n['older']), $say($n['infections']), $say($n['rate'])];
        }

        return Table::download($lines, "hospital-{$r['period']}-{$r['to']}");
    }

    public function goal(Request $request, HospitalLimits $limits, ActivityLog $log): RedirectResponse
    {
        $this->open($request, Ability::SetUpWards);
        $said = $request->validate(['kind' => ['required', Rule::in(HospitalGoal::KINDS)], 'minutes' => ['nullable', 'integer', 'min:1', "max:{$limits->longestMinutes}"]], ['minutes.*' => "Write whole minutes, from 1 to {$limits->longestMinutes}, or leave it empty."]);
        $minutes = isset($said['minutes']) ? (int) $said['minutes'] : null;
        HospitalGoal::create(['kind' => $said['kind'], 'minutes' => $minutes, 'made_by' => $this->me($request)->id]);
        $log->centre($this->me($request), 'hospital.goal', ['what' => $said['kind'] === 'bed' ? 'the wait for a bed' : 'the wait to go', 'minutes' => $minutes === null ? 'none' : (string) $minutes]);

        return back()->with('message', $this->done($minutes === null ? 'No goal any more' : 'The goal counts now', 'It stands next to the numbers. It is the goal of your hospital, not ours.'));
    }

    /** Only the owner says yes or no. */
    public function count(Request $request, HospitalMonths $months, ActivityLog $log): RedirectResponse
    {
        $this->open($request, Ability::ManageConnections);
        $yes = (bool) $request->validate(['yes' => ['required', 'boolean']])['yes'];
        $months->agree($this->centre($request), $yes, $this->me($request));
        $log->centre($this->me($request), $yes ? 'hospital.counted' : 'hospital.not_counted');

        return back()->with('message', $yes ? $this->done('Your hospital counts too', 'From the next whole month on, and only together with at least four others. You can stop at any time.') : $this->done('We stopped counting', 'What was not added up yet is deleted. Months that were added up have no hospital in them.'));
    }

    private function period(Request $request): string
    {
        $said = $request->string('period')->toString();

        return in_array($said, HospitalReport::PERIODS, true) ? $said : 'quarter';
    }

    private function open(Request $request, ?Ability $ability = null): void
    {
        $this->allow($request, Ability::SeeReports);
        $ability === null || $this->allow($request, $ability);
        abort_unless(app(HospitalReport::class)->on($this->centre($request)), 404);
    }
}
