<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\Failures\FailDesk;
use App\Failures\FailPages;
use App\Failures\FailRules;
use App\Failures\NightDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Plans for the day without power, network or program, the practice of them, and the call to the support. */
final class FailuresController extends CentreController
{
    public function index(Request $request, FailPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/Failures', [...$this->frame($request), 'board' => $pages->board($this->centre($request), $this->me($request))]);
    }

    public function sheet(Request $request, FailPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/FailurePaper', [...$this->frame($request), 'sheet' => $pages->sheet($this->named($request, 'failplan'), $this->centre($request), $this->me($request))]);
    }

    public function plan(Request $request, FailDesk $desk, FailRules $rules): RedirectResponse
    {
        $this->open($request, Ability::LeadFailures);
        $n = $rules->number(...);
        $said = $request->validate(['kind' => ['required', Rule::in(array_keys($rules->kinds))], 'steps' => ['required', 'array', "max:{$n('mostSteps')}"], 'steps.*.key' => ['nullable', 'string', 'max:20', 'regex:/^[a-z0-9]+$/'], 'steps.*.words' => ['required', 'string', 'min:3', 'max:200'], 'steps.*.who' => ['required', 'string', 'min:2', 'max:80'], 'steps.*.minutes' => ['nullable', 'integer', "between:1,{$n('mostMinutes')}"], 'days' => ['required', 'integer', "between:{$n('leastDays')},{$n('mostDays')}"], 'words' => ['required', 'string', 'min:3', 'max:200'], 'key' => ['required', 'uuid']],
            ['steps.required' => 'Write at least one step.', 'steps.max' => "At most {$n('mostSteps')} steps. A long plan does not help in a hurry.", 'steps.*.words.*' => 'Write what has to be done, 3 to 200 letters.', 'steps.*.who.*' => 'Write who does it: a role, not a name.', 'steps.*.minutes.*' => "1 to {$n('mostMinutes')} minutes, or empty.", 'days.*' => "Write {$n('leastDays')} to {$n('mostDays')} days.", 'words.*' => 'Write who decided it.']);
        $desk->plan($said['kind'], array_values(array_map(fn (array $s): array => ['key' => $s['key'] ?? null, 'words' => $this->plain($s['words']), 'who' => $this->plain($s['who']), 'minutes' => isset($s['minutes']) ? (int) $s['minutes'] : null], $said['steps'])), (int) $said['days'], $this->plain($said['words']), $said['key'], $this->me($request));

        return $this->board('A second person has to say yes', 'Until then the plan before it counts.');
    }

    public function answer(Request $request, FailDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::LeadFailures);
        $yes = $request->route('step') === 'yes';
        $words = $yes ? null : $this->plain($request->validate(['words' => ['required', 'string', 'min:3', 'max:300']], ['words.*' => 'Say why not, 3 to 300 letters.'])['words']);
        $desk->answer($this->named($request, 'failplan'), $yes, $words, $this->me($request));

        return $yes ? $this->board('The plan counts now', 'Print it, and hang it up. Take the old one down.') : $this->board('This plan does not count', 'Write it again, with your words in mind.');
    }

    public function start(Request $request, FailDesk $desk, FailRules $rules): RedirectResponse
    {
        $this->open($request, Ability::LeadFailures);
        $said = $request->validate(['kind' => ['required', Rule::in(array_keys($rules->kinds))], 'places' => ['required', 'string', 'min:2', 'max:120'], 'people' => ['required', 'array', "max:{$rules->number('mostPeople')}"], 'people.*' => ['uuid', 'distinct'], 'safe' => ['accepted'], 'key' => ['required', 'uuid']],
            ['kind.*' => 'Choose what fails.', 'places.*' => 'Write where you practise.', 'people.*' => 'Choose who takes part.', 'safe.*' => 'Tick this first. Care goes on while you practise.']);
        $practice = $desk->start($said['kind'], $this->plain($said['places']), array_values($said['people']), $said['key'], $this->me($request));

        return $this->one($practice->id, 'The clock is running', 'Tap a step when it worked. The others use paper.');
    }

    public function practice(Request $request, FailPages $pages, FailDesk $desk): Response
    {
        $this->open($request);
        $lead = $this->me($request)->may(Ability::LeadFailures);

        return Inertia::render('centre/FailurePractice', [...$this->frame($request), 'practice' => $pages->practice($this->named($request, 'failpractice'), $this->centre($request), $this->me($request)), 'team' => $lead ? $pages->team() : [], 'may' => ['lead' => $lead, 'give' => $lead && $desk->gives($this->centre($request))]]);
    }

    public function mark(Request $request, FailDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['step' => ['required', 'string', 'max:20'], 'state' => ['required', Rule::in(['done', 'missing', 'open'])], 'words' => ['nullable', 'required_if:state,missing', 'string', 'min:3', 'max:300'], 'key' => ['required', 'uuid']], ['words.*' => 'Write in a few words what did not work.']);
        $desk->mark($this->named($request, 'failpractice'), $said['step'], $said['state'], $this->plain((string) ($said['words'] ?? '')) ?: null, $said['key'], $this->me($request));

        // No message for what worked: the page must not jump while the clock runs.
        return $said['state'] === 'missing' ? back()->with('message', $this->done('Written down', 'Go on. After the practice somebody gets it as a task.')) : back();
    }

    public function end(Request $request, FailDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::LeadFailures);
        $said = $request->validate(['stopped' => ['required', 'boolean'], 'words' => ['required', 'string', 'min:3', 'max:500'], 'key' => ['sometimes']], ['words.*' => 'Write a few words, 3 to 500 letters.']);
        $stopped = (bool) $said['stopped'];
        $desk->end($id = $this->named($request, 'failpractice'), $stopped, $this->plain($said['words']), $this->me($request));

        return $stopped ? $this->one($id, 'The practice is stopped', 'Tell everybody. It does not count as practised.') : $this->one($id, 'The practice is over', 'Tell everybody. Then give each thing that did not work to somebody.');
    }

    public function give(Request $request, FailDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::LeadFailures);
        $today = Country::of($this->centre($request)->country)->today()->toDateString();
        $said = $request->validate(['step' => ['required', 'string', 'max:20'], 'title' => ['required', 'string', 'min:3', 'max:300'], 'who' => ['required', 'uuid'], 'due' => ['required', 'date_format:Y-m-d', "after_or_equal:{$today}"], 'key' => ['required', 'uuid']], ['title.*' => 'Say what has to be done.', 'who.*' => 'Choose who does it.', 'due.*' => 'Choose a day from today on.']);
        $desk->give($id = $this->named($request, 'failpractice'), $said['step'], $this->plain($said['title']), $said['who'], $said['due'], $said['key'], $this->centre($request), $this->me($request));

        return $this->one($id, 'The task is given', 'It stands under Quality. When it is done, somebody else looks at it.');
    }

    public function look(Request $request, FailDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::LeadFailures);
        $said = $request->validate(['step' => ['required', 'string', 'max:20'], 'fine' => ['required', 'boolean'], 'words' => ['nullable', 'required_if:fine,false', 'string', 'min:3', 'max:300']], ['words.*' => 'Write what is still missing.']);
        $fine = (bool) $said['fine'];
        $desk->look($id = $this->named($request, 'failpractice'), $said['step'], $fine, $this->plain((string) ($said['words'] ?? '')), $this->me($request));

        return $fine ? $this->one($id, 'It is repaired', 'The next practice shows if it holds.') : $this->one($id, 'Not yet', 'The same person goes on with it.');
    }

    /** For real, or as a part of a practice. */
    public function call(Request $request, NightDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['phone' => ['required', 'string', 'regex:/^[0-9+() -]{6,30}$/'], 'words' => ['required', 'string', 'min:3', 'max:300'], 'key' => ['required', 'uuid']], ['phone.*' => 'Write the number where somebody answers now.', 'words.*' => 'Say what is gone and since when, 3 to 300 letters.']);
        $practice = $request->route('failpractice') === null ? null : app(FailDesk::class)->runs($this->named($request, 'failpractice'));
        $desk->call($this->centre($request), trim($said['phone']), $this->plain($said['words']), $practice, $said['key'], $this->me($request));

        return back()->with('message', $this->done('The support is being called', 'Look here who has it. Keep the phone free.'));
    }

    public function callBack(Request $request, NightDesk $desk): RedirectResponse
    {
        $this->open($request);
        $desk->back($this->named($request, 'nightcall'), $this->centre($request));

        return back()->with('message', $this->done('Written down', 'Tap It is over when everything works again.'));
    }

    public function callOver(Request $request, NightDesk $desk): RedirectResponse
    {
        $this->open($request);
        $words = $this->plain($request->validate(['words' => ['required', 'string', 'min:3', 'max:300']], ['words.*' => 'Say in a few words what it was.'])['words']);
        $desk->over($this->named($request, 'nightcall'), $words, $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('It is over', 'The support hears it too, and can sleep.'));
    }

    private function board(string $title, string $text): RedirectResponse
    {
        return to_route('centre.failures')->with('message', $this->done($title, $text));
    }

    private function one(string $id, string $title, string $text): RedirectResponse
    {
        return to_route('centre.failpractice', $id)->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $ability = Ability::SeeFailures): void
    {
        $this->allow($request, $ability);
        abort_unless(app(FailDesk::class)->on($this->centre($request)), 404);
    }
}
