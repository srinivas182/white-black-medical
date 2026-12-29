<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Prices\Money;
use App\Wards\AdmissionDesk;
use App\Wards\PlanDesk;
use App\Wards\PlanReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Who comes for a stay, and what is still missing. */
final class ComingController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->open($request, Ability::SeeStays);

        return Inertia::render('centre/Coming', [...$this->frame($request), 'board' => app(PlanReport::class)->board($this->centre($request), $this->me($request))]);
    }

    public function create(Request $request): Response
    {
        $this->open($request, Ability::PlanStays);
        $said = $request->validate(['find' => ['nullable', 'string', 'max:60'], 'patient' => ['nullable', 'uuid']]);

        return Inertia::render('centre/ComingNew', [...$this->frame($request), 'page' => app(PlanReport::class)->create(trim($said['find'] ?? ''), $said['patient'] ?? null, $this->centre($request))]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->open($request, Ability::PlanStays);
        $said = $request->validate([
            'patient' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d'], 'time' => ['nullable', 'date_format:H:i'], 'nights' => ['nullable', 'integer', 'between:0,365'], 'ward' => ['nullable', 'uuid'], 'doctor' => ['nullable', 'uuid'],
            'why' => ['required', 'string', 'min:3', 'max:500'], 'key' => ['required', 'uuid'],
        ], ['patient.*' => 'Find the patient first.', 'day.*' => 'Choose the day.', 'time.*' => 'Write the time, like 07:30.', 'nights.*' => 'Write a number, or leave it empty.', 'why.*' => 'Write in a few words why this person comes.']);
        $done = app(PlanDesk::class)->plan($said['patient'], ['day' => $said['day'], 'time' => $said['time'] ?? null, 'nights' => isset($said['nights']) ? (int) $said['nights'] : null, 'ward' => $said['ward'] ?? null, 'doctor' => $said['doctor'] ?? null, 'why' => $this->plain($said['why'])], $said['key'], $this->centre($request), $this->me($request));

        return to_route('centre.coming', $done['plan']->id)->with('message', $this->done('It is planned', $done['told'] === '' ? 'The patient gets a message to prepare at home.' : "No message went out: {$done['told']}"));
    }

    public function show(Request $request): Response
    {
        $this->open($request, Ability::SeeStays);

        return Inertia::render('centre/ComingFile', [...$this->frame($request), 'plan' => app(PlanReport::class)->file($this->named($request, 'coming'), $this->centre($request), $this->me($request))]);
    }

    public function move(Request $request): RedirectResponse
    {
        $this->open($request, Ability::PlanStays);
        $said = $request->validate(['day' => ['required', 'date_format:Y-m-d'], 'time' => ['nullable', 'date_format:H:i']], ['day.*' => 'Choose the day.', 'time.*' => 'Write the time, like 07:30.']);

        return $this->back($request, 'The day is changed', app(PlanDesk::class)->move($this->named($request, 'coming'), $said['day'], $said['time'] ?? null, $this->centre($request), $this->me($request)));
    }

    public function off(Request $request): RedirectResponse
    {
        $this->open($request, Ability::PlanStays);
        $why = $this->plain((string) $request->validate(['why' => ['required', 'string', 'min:3', 'max:200']], ['why.*' => 'Write why, in a few words.'])['why']);

        return $this->back($request, 'It is called off', app(PlanDesk::class)->off($this->named($request, 'coming'), $why, $this->centre($request), $this->me($request)));
    }

    public function here(Request $request): RedirectResponse
    {
        $this->open($request, Ability::PlanStays);
        $stay = app(PlanDesk::class)->here($this->named($request, 'coming'), $this->centre($request), $this->me($request));

        return to_route('centre.stay', $stay->id)->with('message', $this->done('This person is here', 'Now somebody gives a bed.'));
    }

    public function cost(Request $request): RedirectResponse
    {
        $this->open($request, Ability::CountStays);
        $said = $request->validate(['total' => ['required', 'string', 'max:15'], 'least' => ['required', 'string', 'max:15'], 'most' => ['required', 'string', 'max:15'], 'words' => ['nullable', 'string', 'max:300']], ['total.*' => 'Write what the stay costs most likely.', 'least.*' => 'Write what the patient pays at least. 0 is fine.', 'most.*' => 'Write what the patient pays at most.']);
        app(PlanDesk::class)->cost($this->named($request, 'coming'), $this->money('total', $said['total']), $this->money('least', $said['least']), $this->money('most', $said['most']), $this->plain($said['words'] ?? ''), $this->me($request));

        return to_route('centre.coming', $this->named($request, 'coming'))->with('message', $this->done('Written down', 'The patient sees it as an estimate, never as a promise.'));
    }

    /** What somebody without the app says at the desk or by phone. */
    public function write(Request $request): RedirectResponse
    {
        $this->writes($request);
        $words = fn (int $most): array => ['nullable', 'string', "max:{$most}"];
        $said = $request->validate([
            'told' => ['required', 'string', 'min:3', 'max:100'], 'medicines' => $words(1000), 'allergies' => $words(1000), 'more' => $words(1000), 'callName' => ['required', 'string', 'max:80'], 'callPhone' => ['required', 'string', 'max:30', 'regex:/^[0-9+() .-]{6,30}$/'], 'callWho' => $words(40), 'food' => $words(200), 'help' => $words(300),
        ], ['told.*' => 'Write who told you.', 'callName.*' => 'Write whom you can call.', 'callPhone.*' => 'Write a phone number for this person.']);
        $of = fn (string $key): string => trim((string) ($said[$key] ?? ''));
        $reads = $this->me($request)->may(Ability::ReadStays);
        $full = app(PlanDesk::class)->write($this->named($request, 'coming'), $reads ? ['medicines' => $of('medicines'), 'allergies' => $of('allergies'), 'more' => $of('more')] : null, ['callName' => $of('callName'), 'callPhone' => $of('callPhone'), 'callWho' => $of('callWho'), 'food' => $of('food'), 'help' => $of('help')], $this->plain($said['told']), $this->me($request));

        return to_route('centre.coming', $this->named($request, 'coming'))->with('message', $this->done('Written down', $full ? 'It stands there with your name.' : 'Medicines and allergies are still open. Somebody who treats asks for them.'));
    }

    public function answer(Request $request): RedirectResponse
    {
        $this->writes($request);
        $said = $request->validate(['paper' => ['required', 'uuid'], 'yes' => ['required', 'boolean'], 'told' => ['required', 'string', 'min:3', 'max:100']], ['told.*' => 'Write who said it.']);
        app(PlanDesk::class)->answer($this->named($request, 'coming'), $said['paper'], (bool) $said['yes'], $this->plain($said['told']), $this->me($request));

        return to_route('centre.coming', $this->named($request, 'coming'))->with('message', $this->done($said['yes'] ? 'A yes is written down' : 'A no is written down', 'It stands there with both names.'));
    }

    public function papers(Request $request): Response
    {
        $this->open($request, Ability::SetUpWards);

        return Inertia::render('centre/ComingPapers', [...$this->frame($request), 'page' => app(PlanReport::class)->papers($this->centre($request))]);
    }

    public function savePaper(Request $request): RedirectResponse
    {
        $this->open($request, Ability::SetUpWards);
        $said = $request->validate(['id' => ['nullable', 'uuid'], 'title' => ['required', 'string', 'max:100'], 'body' => ['required', 'string', 'min:10', 'max:6000'], 'no' => ['required', 'string', 'min:3', 'max:300']], ['title.*' => 'Give the paper a name.', 'body.*' => 'Write the words of the paper.', 'no.*' => 'Write what happens when somebody says no. Else a no is no real choice.']);
        app(PlanDesk::class)->paper($said['id'] ?? null, $this->plain($said['title']), trim($said['body']), $this->plain($said['no']), $this->me($request));

        return back()->with('message', $this->done('The paper is saved', ($said['id'] ?? null) === null ? 'Everybody who comes is asked from now on.' : 'These are new words, so everybody who still comes is asked again.'));
    }

    public function paperOff(Request $request): RedirectResponse
    {
        $this->open($request, Ability::SetUpWards);
        app(PlanDesk::class)->paperOff($this->named($request, 'sheet'), $this->me($request));

        return back()->with('message', $this->done('Nobody is asked any more', 'Old answers stay.'));
    }

    public function addThing(Request $request): RedirectResponse
    {
        $this->open($request, Ability::SetUpWards);
        app(PlanDesk::class)->thing($this->plain((string) $request->validate(['words' => ['required', 'string', 'min:2', 'max:120']], ['words.*' => 'Write what to bring.'])['words']), $this->me($request));

        return back()->with('message', $this->done('It is on the list', 'Patients see it now.'));
    }

    public function thingOff(Request $request): RedirectResponse
    {
        $this->open($request, Ability::SetUpWards);
        app(PlanDesk::class)->thingOff($this->named($request, 'thing'), $this->me($request));

        return back()->with('message', $this->done('Off the list', 'Patients do not see it any more.'));
    }

    private function back(Request $request, string $title, string $told): RedirectResponse
    {
        return to_route('centre.coming', $this->named($request, 'coming'))->with('message', $this->done($title, $told === '' ? 'The patient gets a message.' : "Tell the patient yourself. No message went out: {$told}"));
    }

    private function money(string $field, string $typed): int
    {
        if (preg_match('/^0+([.,]0+)?$/', trim($typed)) === 1) {
            return 0;
        }

        try {
            return Money::parse(trim($typed));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    private function plain(string $typed): string
    {
        return str($typed)->squish()->toString();
    }

    private function writes(Request $request): void
    {
        $me = $this->me($request);
        abort_unless($me->may(Ability::PlanStays) || $me->may(Ability::AdmitPeople), 403);
        abort_unless(app(PlanDesk::class)->on($this->centre($request)) && app(AdmissionDesk::class)->on($this->centre($request)), 404);
    }

    private function open(Request $request, Ability $ability): void
    {
        $this->allow($request, $ability);
        abort_unless(app(PlanDesk::class)->on($this->centre($request)), 404);
    }
}
