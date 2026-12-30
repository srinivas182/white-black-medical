<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\Identity\Phone;
use App\LastDays\WordDesk;
use App\Wards\CallDesk;
use App\Wards\RoundDesk;
use App\Wards\RoundPages;
use App\Wards\WardRules;
use App\Wards\WardSetDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** The round of the ward doctor, sets of orders, and calls to a doctor. The care app uses the same steps. */
final class WardRoundController extends CentreController
{
    public function index(Request $request): Response|JsonResponse
    {
        $this->open($request, Ability::SeeRound);
        $page = app(RoundPages::class)->board($this->centre($request), $this->me($request));

        return $request->expectsJson() && ! $request->hasHeader('X-Inertia') ? response()->json(['page' => $page]) : Inertia::render('centre/WardRound', [...$this->frame($request), 'round' => $page]);
    }

    public function stay(Request $request): Response|JsonResponse
    {
        $this->open($request, Ability::SeeRound);
        $page = app(RoundPages::class)->stay($this->named($request, 'stay'), $this->centre($request), $this->me($request));

        return $request->expectsJson() && ! $request->hasHeader('X-Inertia') ? response()->json(['page' => $page]) : Inertia::render('centre/RoundStay', [...$this->frame($request), 'round' => $page, 'decision' => app(WordDesk::class)->on($this->centre($request)) ? app(WordDesk::class)->short($this->named($request, 'stay'), Country::of($this->centre($request)->country)) : null]);
    }

    public function order(Request $request, RoundDesk $desk, WardRules $rules): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::RoundWards);
        $said = $request->validate([
            'key' => ['required', 'uuid'], 'set' => ['nullable', 'uuid'], 'tests' => ['present', 'array', "max:{$rules->mostLines}"], 'tests.*' => ['uuid'], 'tasks' => ['present', 'array', "max:{$rules->mostLines}"], 'tasks.*.words' => ['required', 'string', 'min:3', 'max:200'], 'tasks.*.due' => ['required', Rule::in(array_keys($rules->dues))],
            'reason' => ['nullable', 'string', 'max:300'], 'by' => ['nullable', Rule::in(['patient', 'parent', 'carer'])], 'who' => ['nullable', 'string', 'max:80'], 'urgent' => ['boolean'], 'sure' => ['boolean'],
        ], ['tasks.*.words.*' => 'Write each task in 3 to 200 letters.', 'tasks.*.due.*' => 'Choose when each task has to be done.', 'reason.*' => 'Write why. The laboratory reads it.', 'by.*' => 'Choose who said yes.', 'tests.*' => "At most {$rules->mostLines} tests.", 'tasks.max' => "At most {$rules->mostLines} tasks."]);
        $tasks = array_map(fn (array $t): array => ['words' => $this->plain($t['words']), 'due' => $t['due']], array_values($said['tasks']));
        $desk->order($this->named($request, 'stay'), ['set' => $said['set'] ?? null, 'tests' => array_values(array_unique($said['tests'])), 'tasks' => $tasks, 'reason' => $this->plain($said['reason'] ?? ''), 'by' => $said['by'] ?? '', 'who' => $this->plain($said['who'] ?? ''), 'urgent' => $request->boolean('urgent'), 'sure' => $request->boolean('sure'), 'key' => $said['key']], $this->centre($request), $this->me($request));

        return $this->back($request, 'Ordered', 'The ward sees it now, with your name.');
    }

    public function task(Request $request, RoundDesk $desk): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::SeeRound);
        $words = $request->validate(['words' => ['nullable', 'string', 'max:200']], ['words.*' => 'At most 200 letters.'])['words'] ?? '';
        $done = $request->route('end') === 'done';
        $desk->task($this->named($request, 'stay'), $this->named($request, 'wardtask'), $done, $this->plain($words) ?: null, $this->centre($request), $this->me($request));

        return $this->back($request, $done ? 'Done' : 'Taken back', $done ? 'With your name and the time.' : 'The ward does not have to do it any more.');
    }

    public function call(Request $request, CallDesk $desk, WardRules $rules): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::SeeRound);
        $said = $request->validate(['doctor' => ['required', 'uuid'], 'urgency' => ['required', Rule::in(array_keys($rules->urgencies))], 'what' => ['required', 'string', 'min:3', 'max:500'], 'now' => ['nullable', 'string', 'max:500'], 'ask' => ['required', 'string', 'min:3', 'max:300'], 'key' => ['required', 'uuid']],
            ['doctor.*' => 'Choose a doctor.', 'urgency.*' => 'Choose how soon.', 'what.*' => 'Write what happened.', 'now.*' => 'At most 500 letters.', 'ask.*' => 'Write what you need from the doctor.']);
        $desk->ask($this->named($request, 'stay'), ['doctor' => $said['doctor'], 'urgency' => $said['urgency'], 'what' => $this->plain($said['what']), 'now' => $this->plain($said['now'] ?? '') ?: null, 'ask' => $this->plain($said['ask']), 'key' => $said['key']], $this->centre($request), $this->me($request));

        return $this->back($request, 'The doctor is called', $said['urgency'] === 'today' ? 'It stands on the page of the round.' : 'A message is on its way. You see here when somebody answers.');
    }

    public function step(Request $request, CallDesk $desk): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::SeeRound);
        $said = $request->validate(['words' => ['nullable', 'string', 'max:500'], 'to' => ['nullable', 'uuid']], ['words.*' => 'At most 500 letters.', 'to.*' => 'Choose a doctor.']);
        $step = $request->route('step');
        in_array($step, ['coming', 'said', 'pass', 'here', 'off'], true) || abort(404);
        $desk->step($this->named($request, 'wardcall'), $step, $this->plain($said['words'] ?? '') ?: null, $said['to'] ?? null, $this->centre($request), $this->me($request));
        [$title, $text] = ['coming' => ['The ward knows that you come', 'Your name stands there.'], 'said' => ['The ward has your answer', 'It stands with your name.'], 'pass' => ['Given to a colleague', 'The time runs on. The ward sees who has it now.'], 'here' => ['Written down', 'The doctor was at the bed.'], 'off' => ['Nobody has to come', 'Your words stand there.']][$step];

        return $request->expectsJson() && ! $request->hasHeader('X-Inertia') ? response()->json(['message' => $this->done($title, $text)]) : back()->with('message', $this->done($title, $text));
    }

    public function rule(Request $request, CallDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetCallRules);
        $minutes = ['required', 'integer', 'between:1,1440'];
        $said = $request->validate(['minutes.now' => $minutes, 'minutes.soon' => $minutes, 'minutes.today' => $minutes, 'name' => ['required', 'string', 'min:2', 'max:80'], 'phone' => ['required', 'string', 'max:30'], 'words' => ['required', 'string', 'min:3', 'max:300']],
            ['minutes.*.*' => 'Write 1 to 1440 minutes.', 'name.*' => 'Write who is called next.', 'phone.*' => 'Write the phone number.', 'words.*' => 'Write who decided it.']);

        try {
            $phone = (string) Phone::from($said['phone']);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['phone' => 'This phone number does not look right. Look at it again.']);
        }

        $desk->write(['now' => (int) $said['minutes']['now'], 'soon' => (int) $said['minutes']['soon'], 'today' => (int) $said['minutes']['today']], $this->plain($said['name']), $phone, $this->plain($said['words']), $this->me($request));

        return to_route('centre.wardround')->with('message', $this->done('Saved', 'It counts for every new call.'));
    }

    public function sets(Request $request): Response
    {
        $this->open($request, Ability::SeeRound);

        return Inertia::render('centre/WardSets', [...$this->frame($request), 'page' => app(RoundPages::class)->setsPage($this->centre($request), $this->me($request))]);
    }

    public function saveSet(Request $request, WardSetDesk $desk, WardRules $rules): RedirectResponse
    {
        $this->open($request, Ability::WriteSets);
        $said = $request->validate(['replaces' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'min:3', 'max:120'], 'lines' => ['required', 'array', 'min:1', "max:{$rules->mostLines}"], 'lines.*.kind' => ['required', Rule::in(['test', 'task', 'think'])], 'lines.*.words' => ['nullable', 'required_unless:lines.*.kind,test', 'string', 'min:3', 'max:200'], 'lines.*.test' => ['nullable', 'required_if:lines.*.kind,test', 'uuid'], 'lines.*.due' => ['nullable', 'required_if:lines.*.kind,task', Rule::in(array_keys($rules->dues))]],
            ['name.*' => 'Give the set a name, 3 to 120 letters.', 'lines.*.words.*' => 'Write 3 to 200 letters.', 'lines.*.test.*' => 'Choose a test.', 'lines.*.due.*' => 'Choose when.', 'lines.*' => "Write 1 to {$rules->mostLines} lines."]);
        $desk->save($said['replaces'] ?? null, $this->plain($said['name']), array_map(fn (array $l): array => ['kind' => $l['kind'], 'words' => $this->plain($l['words'] ?? ''), 'test' => $l['test'] ?? null, 'due' => $l['due'] ?? ''], array_values($said['lines'])), $this->me($request));

        return to_route('centre.wardsets')->with('message', $this->done('Saved', 'Nobody can use it before another doctor has signed it.'));
    }

    public function signSet(Request $request, WardSetDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::RoundWards);
        $request->validate(['read' => ['accepted']], ['read.*' => 'Read every line, then tick the box.']);
        $desk->sign($this->named($request, 'wardset'), $this->me($request));

        return to_route('centre.wardsets')->with('message', $this->done('Signed', 'Doctors can use it from now on.'));
    }

    public function setOff(Request $request, WardSetDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteSets);
        $desk->off($this->named($request, 'wardset'), $this->me($request));

        return to_route('centre.wardsets')->with('message', $this->done('Taken away', 'What was ordered with it stays.'));
    }

    private function back(Request $request, string $title, string $text): RedirectResponse|JsonResponse
    {
        $to = ['shift' => 'centre.wardshift', 'chart' => 'centre.staychart'][$request->string('to')->toString()] ?? 'centre.stayround';

        return $request->expectsJson() && ! $request->hasHeader('X-Inertia') ? response()->json(['message' => $this->done($title, $text)]) : to_route($to, $to === 'centre.wardshift' ? [] : $this->named($request, 'stay'))->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $ability): void
    {
        abort_unless(app(RoundDesk::class)->on($this->centre($request)), 404);
        $this->allow($request, $ability);
    }
}
