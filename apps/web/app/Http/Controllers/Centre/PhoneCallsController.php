<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\Diary\BookingWish;
use App\Diary\DiaryReport;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Packages\Modules;
use App\Patients\Patient;
use App\PhoneDesk\PhoneBook;
use App\PhoneDesk\PhoneCall;
use App\PhoneDesk\PhoneReport;
use App\Staff\PeopleWorkRules;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Calls and call-backs. Nothing is said, booked or moved before the check fits. */
final class PhoneCallsController extends CentreController
{
    /** Stands in place of the service of a visit: for people who only make calls it can tell too much. */
    private const string SAME = 'same';

    private const array PARTS = ['any', 'morning', 'afternoon'];

    public function index(Request $request): Response
    {
        $this->open($request);

        return Inertia::render('centre/Calls', [...$this->frame($request), 'board' => app(PhoneReport::class)->board($this->centre($request), $this->me($request)), 'mayStart' => $this->me($request)->may(Ability::AnswerCalls)]);
    }

    public function create(Request $request): Response
    {
        $this->open($request, Ability::AnswerCalls);
        $country = $this->country($request);

        return Inertia::render('centre/CallNew', [...$this->frame($request), 'today' => $country->today()->toDateString(), 'emergency' => $country->emergency]);
    }

    public function store(Request $request, PeopleWorkRules $rules): RedirectResponse
    {
        $this->open($request, Ability::AnswerCalls);
        $said = $request->validate([
            'key' => ['required', 'uuid'], 'way' => ['required', Rule::in(['in', 'out'])], 'name' => ['nullable', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:30'], 'about' => ['required', Rule::in($rules->calls['choose'])],
            'words' => ['nullable', 'string', 'max:200'], 'next' => ['nullable', 'date_format:Y-m-d'], 'part' => ['nullable', Rule::in(self::PARTS)],
        ], ['about.*' => 'Choose what it is about.', 'words.*' => 'Keep it under 200 letters.', 'next.*' => 'Choose the day.', 'name.*' => 'Keep it under 120 letters.']);
        $call = app(PhoneBook::class)->start($said['way'], $this->plain($said['name'] ?? ''), $said['phone'] ?? '', $said['about'], $this->plain($said['words'] ?? ''), $said['next'] ?? null, $said['part'] ?? 'any', $said['key'], $this->country($request), $this->me($request));

        return isset($said['next']) ? to_route('centre.calls')->with('message', $this->done('On the list', 'It comes to the top on that day.')) : to_route('centre.call', $call->id);
    }

    public function show(Request $request): Response
    {
        $this->open($request);

        return Inertia::render('centre/Call', [...$this->frame($request), 'file' => app(PhoneReport::class)->file($this->call($request), $this->centre($request), $this->me($request))]);
    }

    public function check(Request $request, PeopleWorkRules $rules): RedirectResponse
    {
        $this->open($request);
        $call = $this->call($request);
        $said = $request->validate(['name' => ['required', 'string', 'max:120'], 'born' => ['required', 'date_format:Y-m-d'], 'kind' => ['required', Rule::in(array_keys($rules->calls['proofs']))], 'value' => ['required', 'string', 'max:30']], ['name.*' => 'Type first and last name.', 'born.*' => 'Choose the birth date.', 'kind.*' => 'Choose what you ask.', 'value.*' => 'Type what the caller says.']);
        $fits = app(PhoneBook::class)->check($call, $this->plain($said['name']), $said['born'], $said['kind'], $said['value'], $this->country($request), $this->me($request));

        return to_route('centre.call', $call->id)->with('message', $fits ? $this->done('It fits', 'Now you can help. The check counts for half an hour.') : ['kind' => 'stopped', 'title' => 'This does not fit', 'text' => 'Do not say what was wrong, or if there is a file. Ask once more, or offer to call back.']);
    }

    public function visit(Request $request, DiaryReport $report): Response
    {
        $this->books($request);
        $call = $this->provenCall($request);
        $moving = $request->route('visit') === null ? null : $this->moving($request, $call);
        $said = $request->validate(['service' => ['nullable', 'string', 'max:36'], 'person' => ['nullable', 'uuid'], 'day' => ['nullable', 'date_format:Y-m-d']]);
        $hides = $moving !== null && ! $this->me($request)->may(Ability::SeePatients);
        $service = $said['service'] ?? null;
        $form = $report->form(Patient::query()->findOrFail($call->patient_id), $this->centre($request), $hides || $service === self::SAME || ($service !== null && ! str($service)->isUuid()) ? $moving?->service_id : ($service ?? $moving?->service_id), array_key_exists('person', $said) ? $said['person'] : $moving?->staff_member_id, $said['day'] ?? null, $moving);

        return Inertia::render('centre/BookVisit', [
            ...$this->frame($request), ...$form, ...($hides ? ['services' => [['id' => self::SAME, 'name' => 'The same as booked', 'minutes' => $moving->service->minutes]], 'service' => self::SAME] : []), 'rooms' => [],
            'visit' => $moving === null ? null : ['id' => $moving->id, 'day' => ($here = $moving->starts_at->copy()->setTimezone($this->country($request)->timezone))->toDateString(), 'time' => $here->format('H:i'), 'person' => $moving->person->name, 'roomId' => null, 'reason' => null],
            'call' => $call->id,
        ]);
    }

    public function book(Request $request): RedirectResponse
    {
        $this->books($request);
        $call = $this->call($request);
        $visit = app(PhoneBook::class)->book($call, $this->wish($request, null), $request->validate(['key' => ['required', 'uuid']])['key'], $this->centre($request), $this->me($request));

        return to_route('centre.call', $call->id)->with('message', $this->done('Booked', $visit->patient->messages === 'yes' ? 'Say the day and time once more. The patient gets a message too.' : 'Say the day and time once more. No message is sent: the patient did not say yes to messages.'));
    }

    public function move(Request $request): RedirectResponse
    {
        $this->books($request);
        $call = $this->call($request);
        $visit = $this->moving($request, $call);
        app(PhoneBook::class)->move($call, $visit, $this->wish($request, $visit), $this->centre($request), $this->me($request));

        return to_route('centre.call', $call->id)->with('message', $this->done('Moved', 'Say the new day and time once more.'));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $this->books($request);
        $call = $this->call($request);
        app(PhoneBook::class)->cancel($call, $this->moving($request, $call), $this->centre($request), $this->me($request));

        return to_route('centre.call', $call->id)->with('message', $this->done('The visit is cancelled', 'Ask if the caller wants another day.'));
    }

    public function later(Request $request, PeopleWorkRules $rules): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['what' => ['required', Rule::in(array_keys($rules->calls['tries']))], 'next' => ['required', 'date_format:Y-m-d'], 'part' => ['required', Rule::in(self::PARTS)]], ['what.*' => 'Choose what happened.', 'next.*' => 'Choose the day of the next call.', 'part.*' => 'Choose a part of the day.']);
        app(PhoneBook::class)->later($this->call($request), $said['what'], $said['next'], $said['part'], $this->country($request), $this->me($request));

        return to_route('centre.calls')->with('message', $this->done('The next call has a day', 'It comes to the top on that day.'));
    }

    public function care(Request $request): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['who' => ['nullable', 'uuid']]);
        app(PhoneBook::class)->care($this->call($request), $said['who'] ?? null, $this->centre($request), $this->me($request));

        return to_route('centre.calls')->with('message', $this->done('Given to the care team', isset($said['who']) ? 'The colleague gets a message now.' : 'It stands on the list of the care team. Nobody gets a message.'));
    }

    public function end(Request $request, PeopleWorkRules $rules): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['how' => ['required', Rule::in(array_keys($rules->calls['ends']))], 'note' => ['nullable', 'string', 'max:200']], ['how.*' => 'Choose what came of it.', 'note.*' => 'Keep it under 200 letters.']);
        app(PhoneBook::class)->end($this->call($request), $said['how'], $this->plain($said['note'] ?? ''), $this->me($request));

        return to_route('centre.calls')->with('message', $this->done('Finished', 'It is off the list.'));
    }

    private function wish(Request $request, ?Visit $moving): BookingWish
    {
        $said = $request->validate(['service' => ['required', 'string', 'max:36'], 'person' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i']], ['service.*' => 'Choose a service.', 'person.*' => 'Choose a time.', 'day.*' => 'Choose a day.', 'time.*' => 'Choose a time.']);
        $service = $moving !== null && ($said['service'] === self::SAME || ! $this->me($request)->may(Ability::SeePatients)) ? $moving->service_id : $said['service'];
        abort_unless(str($service)->isUuid(), 404);

        return new BookingWish($service, $said['person'], $said['day'], $said['time'], $moving?->room_id, (string) $moving?->reason);
    }

    /** Another call never opens the way to this patient. */
    private function provenCall(Request $request): PhoneCall
    {
        $call = $this->call($request);
        abort_unless($call->state === 'open' && app(PhoneBook::class)->isProven($call, $this->me($request)), 404);

        return $call;
    }

    private function moving(Request $request, PhoneCall $call): Visit
    {
        abort_if($call->patient_id === null, 404);

        return Visit::query()->with(['service', 'person'])->where(['patient_id' => $call->patient_id, 'state' => VisitState::Booked])->findOrFail($this->named($request, 'visit'));
    }

    private function call(Request $request): PhoneCall
    {
        $call = PhoneCall::query()->with('lines')->findOrFail($this->named($request, 'call'));
        abort_unless(app(PhoneBook::class)->sees($call, $this->me($request)), 404);

        return $call;
    }

    private function books(Request $request): void
    {
        $this->open($request);
        abort_unless(app(Modules::class)->open('diary'), 403);
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function country(Request $request): Country
    {
        return Country::of($this->centre($request)->country);
    }

    private function open(Request $request, Ability $ability = Ability::SeeCalls): void
    {
        $this->allow($request, $ability);
        abort_unless(app(Updates::class)->has(PhoneBook::UPDATE, $this->centre($request)), 404);
    }
}
