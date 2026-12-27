<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Booking\FormReader;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\DaysAway;
use App\Diary\Diary;
use App\Diary\DiaryReport;
use App\Diary\Planner;
use App\Diary\Room;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Diary\Waiting;
use App\Diary\WorkHours;
use App\Http\Requests\VisitRequest;
use App\Look\Looks;
use App\OwnPart\LikelyCost;
use App\OwnPart\OwnMoney;
use App\Patients\Patient;
use App\Prices\Service;
use App\Updates\Updates;
use App\VisitPackages\PackageReport;
use App\Ways\WayReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class DiaryController extends CentreController
{
    public function index(Request $request, DiaryReport $report): Response
    {
        $this->allow($request, Ability::SeeDiary);

        return Inertia::render('centre/Diary', [...$this->frame($request), ...$report->day($this->centre($request), $this->dayOf($request)), 'mayPlan' => $this->me($request)->may(Ability::PlanDiary)]);
    }

    /** One day on paper. For when the power or the internet is off. */
    public function paper(Request $request, DiaryReport $report, Updates $updates, Looks $looks, ActivityLog $log): Response
    {
        $this->allow($request, Ability::SeeDiary);
        abort_unless($updates->has('day-list', $this->centre($request)), 404);
        $day = $this->dayOf($request);
        $visits = $report->paper($this->centre($request), $day);
        $log->centre($this->me($request), 'diary.paper', ['day' => $day]);

        return Inertia::render('centre/DiaryPaper', ['day' => $day, 'today' => $this->country($request)->today()->toDateString(), 'made' => now($this->country($request)->timezone)->format('j M Y, H:i'), 'by' => $this->me($request)->name, 'centre' => $looks->of($this->centre($request))->name(), 'look' => $looks->of($this->centre($request))->front(), 'visits' => $visits]);
    }

    public function create(Request $request, string $patient, DiaryReport $report): Response
    {
        $this->allow($request, Ability::BookVisits);

        return Inertia::render('centre/BookVisit', [...$this->frame($request), ...$this->choices($request, Patient::query()->findOrFail($patient), $report, null), 'visit' => null]);
    }

    public function store(VisitRequest $request, string $patient, Diary $diary): RedirectResponse
    {
        $this->allow($request, Ability::BookVisits);
        $visit = $diary->book($request->wish(), $patient, $request->string('key')->toString(), $this->centre($request), $this->me($request));
        $when = $diary->when($visit, $this->centre($request));

        return to_route('centre.visit', $visit->id)->with('message', $this->done("Booked for {$when['day']} at {$when['time']}", $visit->patient->messages === 'yes' ? 'The patient gets a message.' : 'No message is sent: the patient has not said yes to messages.'));
    }

    public function show(Request $request, string $visit, DiaryReport $report, FormReader $forms, PackageReport $packages): Response
    {
        $this->allow($request, Ability::SeeDiary);
        $found = Visit::query()->findOrFail($visit);

        return Inertia::render('centre/Visit', [...$this->frame($request), 'visit' => $report->full($found, $this->centre($request)), 'cost' => $this->cost($request, $found), 'form' => $forms->read($found, $this->me($request)), 'steps' => $this->steps($request, $found), 'package' => $packages->forVisit($found), 'mayTake' => $this->me($request)->may(Ability::MakeBills) || $this->me($request)->may(Ability::HoldOnline), 'mayUndo' => $this->me($request)->may(Ability::CorrectBills), 'mayBook' => $this->me($request)->may(Ability::BookVisits)]);
    }

    /** @return ?array{now: ?array<string, mixed>, told: ?array<string, mixed>} The likely cost, and what the patient saw when booking */
    private function cost(Request $request, Visit $visit): ?array
    {
        if (! app(OwnMoney::class)->on($this->centre($request)) || ! in_array($visit->state, [VisitState::Booked, VisitState::Arrived, VisitState::Inside], true)) {
            return null;
        }

        $country = Country::of($this->centre($request)->country);

        return ['now' => app(LikelyCost::class)->visit($visit, $visit->patient, $country), 'told' => app(LikelyCost::class)->told($visit, $country)];
    }

    /** @return ?array{next: ?string, who: ?string, done: int, of: int} */
    private function steps(Request $request, Visit $visit): ?array
    {
        return app(WayReport::class)->short($visit, $this->centre($request));
    }

    public function edit(Request $request, string $visit, DiaryReport $report): Response
    {
        $this->allow($request, Ability::BookVisits);
        $found = Visit::query()->findOrFail($visit);

        return Inertia::render('centre/BookVisit', [...$this->frame($request), ...$this->choices($request, $found->patient, $report, $found), 'visit' => $report->full($found, $this->centre($request))]);
    }

    public function update(VisitRequest $request, string $visit, Diary $diary): RedirectResponse
    {
        $this->allow($request, Ability::BookVisits);
        $found = Visit::query()->findOrFail($visit);
        $diary->move($found, $request->wish(), $request->string('why')->squish()->toString(), $this->centre($request), $this->me($request));
        $when = $diary->when($found, $this->centre($request));

        return to_route('centre.visit', $visit)->with('message', $this->done("Moved to {$when['day']} at {$when['time']}", 'The old time is free again.'));
    }

    public function step(Request $request, string $visit, Diary $diary): RedirectResponse
    {
        $this->allow($request, Ability::BookVisits);
        $to = VisitState::from($request->validate(['to' => ['required', Rule::in(['booked', 'arrived', 'inside', 'done', 'missed'])]])['to']);
        $diary->step(Visit::query()->findOrFail($visit), $to, $this->centre($request), $this->me($request));

        return back();
    }

    public function cancel(Request $request, string $visit, Diary $diary): RedirectResponse
    {
        $this->allow($request, Ability::BookVisits);
        $why = trim($request->validate(['reason' => ['required', 'string', 'max:200']], ['reason.*' => 'Type the reason.'])['reason']);
        $diary->cancel(Visit::query()->findOrFail($visit), $why, $this->centre($request), $this->me($request));

        return to_route('centre.visit', $visit)->with('message', $this->done('The visit is cancelled', 'The time is free again.'));
    }

    public function offer(Request $request, string $visit, string $waiting, Diary $diary): RedirectResponse
    {
        $this->allow($request, Ability::BookVisits);
        $freed = Visit::query()->where('state', 'cancelled')->findOrFail($visit);
        $diary->offer(Waiting::query()->findOrFail($waiting), $freed, $this->centre($request), $this->me($request));

        return to_route('centre.visit', $visit)->with('message', $this->done('The time is offered', 'Book it for the first person who calls.'));
    }

    public function wait(Request $request, string $patient): RedirectResponse
    {
        $this->allow($request, Ability::BookVisits);
        $found = Patient::query()->findOrFail($patient);
        $data = $request->validate([
            'service' => ['required', 'uuid'], 'person' => ['nullable', 'uuid'], 'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'], 'part' => ['required', Rule::in(['any', 'morning', 'afternoon'])],
        ], ['until.*' => 'Choose until which day the patient wants to wait.', 'service.*' => 'Choose a service.', 'part.*' => 'Choose a part of the day.']);
        Service::query()->findOrFail($data['service']);
        isset($data['person']) && StaffMember::query()->findOrFail($data['person']);
        Waiting::query()->updateOrCreate(['patient_id' => $found->id, 'service_id' => $data['service']], ['staff_member_id' => $data['person'] ?? null, 'until' => $data['until'], 'part' => $data['part'], 'offered_at' => null]);

        return to_route('centre.waiting')->with('message', $this->done("{$found->name()} is on the waiting list", 'When somebody cancels, you see who could take the time.'));
    }

    public function waiting(Request $request): Response
    {
        $this->allow($request, Ability::SeeDiary);
        $names = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);

        return Inertia::render('centre/WaitingList', [
            ...$this->frame($request), 'mayBook' => $this->me($request)->may(Ability::BookVisits),
            'waiting' => Waiting::query()->with(['patient', 'service'])->where('until', '>=', $this->country($request)->today()->toDateString())->oldest()->limit(200)->get()->map(fn (Waiting $w): array => [
                'id' => $w->id, 'patient' => $w->patient->name(), 'patientId' => $w->patient_id, 'phone' => $w->patient->phone, 'service' => $w->service->name, 'serviceId' => $w->service_id,
                'person' => $w->staff_member_id === null ? null : $names[$w->staff_member_id], 'until' => $w->until, 'part' => $w->part, 'offered' => $w->offered_at !== null,
            ])->all(),
        ]);
    }

    public function leaveWaiting(Request $request, string $waiting): RedirectResponse
    {
        $this->allow($request, Ability::BookVisits);
        Waiting::query()->findOrFail($waiting)->delete();

        return to_route('centre.waiting')->with('message', $this->done('Taken off the list', 'The patient can be put on it again.'));
    }

    public function plan(Request $request, Diary $diary): Response
    {
        $this->allow($request, Ability::PlanDiary);
        $hours = WorkHours::query()->orderBy('weekday')->orderBy('starts')->get()->groupBy('staff_member_id');
        $away = DaysAway::query()->where('last_day', '>=', $this->country($request)->today()->toDateString())->orderBy('first_day')->get()->groupBy('staff_member_id');

        return Inertia::render('centre/DiaryPlan', [
            ...$this->frame($request),
            'people' => $diary->people()->map(fn (StaffMember $m): array => [
                'id' => $m->id, 'name' => $m->name,
                'hours' => ($hours->get($m->id) ?? collect())->map(fn (WorkHours $h): array => ['weekday' => $h->weekday, 'starts' => substr($h->starts, 0, 5), 'ends' => substr($h->ends, 0, 5)])->values()->all(),
                'away' => ($away->get($m->id) ?? collect())->map(fn (DaysAway $a): array => ['id' => $a->id, 'first' => $a->first_day, 'last' => $a->last_day])->values()->all(),
            ])->all(),
            'rooms' => Room::query()->where('active', true)->orderBy('name')->get()->map(fn (Room $r): array => ['id' => $r->id, 'name' => $r->name])->all(),
        ]);
    }

    public function hours(Request $request, string $member, Planner $planner): RedirectResponse
    {
        $this->allow($request, Ability::PlanDiary);
        $time = ['date_format:H:i'];
        $days = $request->validate([
            'days' => ['present', 'array', 'max:7'], 'days.*.weekday' => ['required', 'integer', 'between:1,7', 'distinct'], 'days.*.starts' => ['required', ...$time], 'days.*.ends' => ['required', ...$time],
            'days.*.break_from' => ['nullable', 'required_with:days.*.break_to', ...$time], 'days.*.break_to' => ['nullable', 'required_with:days.*.break_from', ...$time],
        ], ['days.*' => 'Fill in both times of each day, for example 08:00 and 17:00.'])['days'];
        $planner->hours($member, array_values(array_map(fn (array $d): array => ['weekday' => (int) $d['weekday'], 'starts' => $d['starts'], 'ends' => $d['ends'], 'break_from' => $d['break_from'] ?? null, 'break_to' => $d['break_to'] ?? null], $days)), $this->me($request));

        return to_route('centre.diary.plan')->with('message', $this->done('Working hours are saved', 'Visits that are booked already stay as they are.'));
    }

    public function away(Request $request, string $member, Planner $planner): RedirectResponse
    {
        $this->allow($request, Ability::PlanDiary);
        $data = $request->validate(['first' => ['required', 'date_format:Y-m-d'], 'last' => ['required', 'date_format:Y-m-d']], ['first.*' => 'Choose the first day.', 'last.*' => 'Choose the last day.']);
        $count = $planner->away($member, $data['first'], $data['last'], $this->centre($request), $this->me($request));

        return to_route('centre.diary.plan')->with('message', $count === 0 ? $this->done('Saved', 'Nobody can book on these days.') : ['kind' => 'stopped', 'title' => "{$count} ".($count === 1 ? 'visit is' : 'visits are').' booked on these days', 'text' => 'The days are saved. Now open the diary and move these visits.']);
    }

    public function back(Request $request, string $away, Planner $planner): RedirectResponse
    {
        $this->allow($request, Ability::PlanDiary);
        $planner->back($away, $this->me($request));

        return to_route('centre.diary.plan')->with('message', $this->done('Taken back', 'These days can be booked again.'));
    }

    public function room(Request $request, Planner $planner): RedirectResponse
    {
        $this->allow($request, Ability::PlanDiary);
        $name = trim($request->validate(['name' => ['required', 'string', 'max:60']], ['name.*' => 'Type the name of the room.'])['name']);
        $planner->room($name, $this->me($request));

        return to_route('centre.diary.plan')->with('message', $this->done("{$name} is added", 'Choose it when you book a visit.'));
    }

    public function closeRoom(Request $request, string $room, Planner $planner): RedirectResponse
    {
        $this->allow($request, Ability::PlanDiary);
        $planner->closeRoom($room, $this->me($request));

        return to_route('centre.diary.plan')->with('message', $this->done('The room is taken off', 'Visits that are booked there stay as they are.'));
    }

    /** @return array<string, mixed> */
    private function choices(Request $request, Patient $patient, DiaryReport $report, ?Visit $moving): array
    {
        $data = $request->validate(['service' => ['nullable', 'uuid'], 'person' => ['nullable', 'uuid'], 'day' => ['nullable', 'date_format:Y-m-d']]);

        return $report->form($patient, $this->centre($request), $data['service'] ?? $moving?->service_id, array_key_exists('person', $data) ? $data['person'] : $moving?->staff_member_id, $data['day'] ?? null, $moving);
    }

    private function dayOf(Request $request): string
    {
        $day = $request->string('day')->toString();

        return Carbon::canBeCreatedFromFormat($day, 'Y-m-d') ? $day : $this->country($request)->today()->toDateString();
    }

    private function country(Request $request): Country
    {
        return Country::of($this->centre($request)->country);
    }
}
