<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Sleep\SleepDesk;
use App\Sleep\SleepPages;
use App\Sleep\SleepRule;
use App\Sleep\SleepRuleDesk;
use App\Sleep\SleepRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as LaravelValidator;
use Inertia\Inertia;
use Inertia\Response;

/** The anaesthetist and the recovery room. */
final class SleepController extends CentreController
{
    private const array KEY = ['key' => ['required', 'uuid']];

    private const array AT = ['at' => ['nullable', 'date_format:Y-m-d H:i']];

    public function index(Request $request, SleepPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/Sleep', [...$this->frame($request), 'board' => $pages->board($this->centre($request), $this->me($request))]);
    }

    public function show(Request $request, SleepPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/SleepCase', [...$this->frame($request), 'file' => $pages->case($this->id($request), $this->centre($request), $this->me($request))]);
    }

    public function look(Request $request, SleepDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::GiveSleep);
        // Everything that is missing at once, not in two rounds.
        $said = Validator::make($request->all(), ['version' => ['required', 'integer'], 'rule' => ['nullable', 'uuid'], 'answers' => ['present', 'array'], 'answers.*' => ['nullable', 'string', 'max:10'], 'notes' => ['present', 'array'], 'notes.*' => ['nullable', 'string', 'max:300'], 'found' => ['nullable', 'string', 'max:1000'], 'plan' => ['required', 'string', 'min:3', 'max:1000'], 'told' => ['required', 'string', 'min:3', 'max:500'], 'go' => ['required', 'boolean'], 'why' => [Rule::requiredIf(! $request->boolean('go', true)), 'nullable', 'string', 'min:3', 'max:300'], ...self::KEY],
            ['plan.*' => 'Write what you plan.', 'told.*' => 'Write what you talked about with this person, or why you could not.', 'go.*' => 'Can it go ahead? Choose one.', 'why.*' => 'Write what has to happen first.', 'notes.*' => 'Use at most 300 letters.', 'found.*' => 'Use at most 1000 letters.'])->after(function (LaravelValidator $v) use ($request): void {
                foreach (SleepDesk::missing(SleepRule::now('look'), $request->array('answers'), $request->array('notes')) as $field => $words) {
                    $v->errors()->add($field, $words);
                }
            })->validate();
        $desk->look($id = $this->id($request), ['version' => (int) $said['version'], 'rule' => $said['rule'] ?? null, 'answers' => array_map(strval(...), $said['answers']), 'notes' => array_map(fn (?string $n): string => $this->plain((string) $n), $said['notes']), 'found' => trim((string) ($said['found'] ?? '')), 'plan' => trim($said['plan']), 'told' => trim($said['told']), 'go' => (bool) $said['go'], 'why' => $this->plain((string) ($said['why'] ?? ''))], $said['key'], $this->me($request));

        return $this->one($id, 'Written down, with your name', $request->boolean('go') ? 'It counts for exactly this operation.' : 'Tell the surgeon by voice that it has to wait.');
    }

    public function unseen(Request $request, SleepDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::GiveSleep);
        $said = $request->validate(['why' => ['required', 'string', 'min:3', 'max:300'], ...self::KEY], ['why.*' => 'Write in a few words why it cannot wait.']);
        $desk->unseen($id = $this->id($request), $this->plain($said['why']), $said['key'], $this->me($request));

        return $this->one($id, 'Go on', 'The reason stands in the record.');
    }

    public function begin(Request $request, SleepDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::GiveSleep);
        $said = $request->validate(['how' => ['required', 'string', 'min:3', 'max:300'], ...self::AT, ...self::KEY], ['how.*' => 'Write which kind of anaesthesia.', 'at.*' => 'Choose a day and a time.']);
        $desk->begin($id = $this->id($request), $this->plain($said['how']), $said['at'] ?? null, $said['key'], $this->centre($request), $this->me($request));

        return $this->one($id, 'It has begun', 'Numbers of a connected monitor come by themselves. Write what you give.');
    }

    public function given(Request $request, SleepDesk $desk, SleepRules $rules): RedirectResponse
    {
        $this->open($request, Ability::WatchWaking);
        $said = $request->validate(['what' => ['required', 'string', 'min:2', 'max:120'], 'amount' => ['required', 'string', 'min:1', 'max:60'], 'way' => ['required', Rule::in(array_keys($rules->ways))], ...self::AT, ...self::KEY], ['what.*' => 'Write what was given.', 'amount.*' => 'Write how much, with the unit.', 'way.*' => 'Choose how it was given.', 'at.*' => 'Choose a day and a time.']);
        $desk->given($id = $this->id($request), $this->plain($said['what']), $this->plain($said['amount']), $said['way'], $said['at'] ?? null, $said['key'], $this->centre($request), $this->me($request));

        return $this->one($id, 'Written down', 'Read it once more. A mistake can be crossed out.');
    }

    public function note(Request $request, SleepDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WatchWaking);
        $said = $request->validate(['words' => ['required', 'string', 'min:2', 'max:500'], ...self::AT, ...self::KEY], ['words.*' => 'Write what happened.', 'at.*' => 'Choose a day and a time.']);
        $desk->note($id = $this->id($request), $this->plain($said['words']), $said['at'] ?? null, $said['key'], $this->centre($request), $this->me($request));

        return $this->one($id, 'Written down', 'It stands in the record with your name.');
    }

    public function undo(Request $request, SleepDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WatchWaking);
        $said = $request->validate(['line' => ['required', 'integer'], 'why' => ['required', 'string', 'min:3', 'max:200'], ...self::KEY], ['why.*' => 'Write why it is wrong.']);
        $desk->undo($id = $this->id($request), (int) $said['line'], $this->plain($said['why']), $said['key'], $this->me($request));

        return $this->one($id, 'Crossed out', 'It stays readable. Write the right one now.');
    }

    public function end(Request $request, SleepDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::GiveSleep);
        $said = $request->validate([...self::AT, ...self::KEY], ['at.*' => 'Choose a day and a time.']);
        $desk->end($id = $this->id($request), $said['at'] ?? null, $said['key'], $this->centre($request), $this->me($request));

        return $this->one($id, 'It has ended', 'Next: hand over in recovery, by voice and here.');
    }

    public function came(Request $request, SleepDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WatchWaking);
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:1000'], 'taker' => ['required', 'string', 'min:2', 'max:120'], ...self::AT, ...self::KEY], ['words.*' => 'Write what recovery has to know.', 'taker.*' => 'Write the name of who takes over.', 'at.*' => 'Choose a day and a time.']);
        $desk->came($id = $this->id($request), trim($said['words']), $this->plain($said['taker']), $said['at'] ?? null, $said['key'], $this->centre($request), $this->me($request));

        return $this->one($id, 'In recovery', 'Take the first score now.');
    }

    public function score(Request $request, SleepDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WatchWaking);
        $said = $request->validate(['rule' => ['required', 'uuid'], 'picked' => ['present', 'array'], 'picked.*' => ['nullable', 'integer'], 'words' => ['nullable', 'string', 'max:300'], ...self::KEY]);
        $enough = $desk->score($id = $this->id($request), $said['rule'], array_map(intval(...), array_filter($said['picked'], is_numeric(...))), $this->plain((string) ($said['words'] ?? '')), $said['key'], $this->me($request));

        return $this->one($id, $enough ? 'Enough points' : 'Not enough points', $enough ? 'Whether this person can leave, a person decides.' : 'Look at this person. Call the anaesthetist when you are not sure.');
    }

    public function left(Request $request, SleepDesk $desk, SleepRules $rules): RedirectResponse
    {
        $this->open($request, Ability::WatchWaking);
        $said = $request->validate(['to' => ['required', Rule::in(array_keys($rules->to))], 'taker' => ['required', 'string', 'min:2', 'max:120'], 'words' => ['required', 'string', 'min:3', 'max:1000'], ...self::KEY], ['to.*' => 'Choose where this person goes.', 'taker.*' => 'Write the name of who takes over.', 'words.*' => 'Write what the next place has to know.']);
        $desk->left($id = $this->id($request), $said['to'], $this->plain($said['taker']), trim($said['words']), $said['key'], $this->me($request));

        return $this->one($id, 'Left recovery, with the score', 'The anaesthetist signs the record now.');
    }

    public function without(Request $request, SleepDesk $desk, SleepRules $rules): RedirectResponse
    {
        $this->open($request, Ability::WatchWaking);
        $said = $request->validate(['to' => ['required', Rule::in(array_keys($rules->to))], 'taker' => ['required', 'string', 'min:2', 'max:120'], 'why' => ['required', 'string', 'min:10', 'max:400'], 'second' => ['required', 'string', 'min:2', 'max:120'], ...self::KEY], ['to.*' => 'Choose where this person goes.', 'taker.*' => 'Write the name of who takes over.', 'why.*' => 'Write why it cannot wait for the score.', 'second.*' => 'Write the name of the second person who agrees.']);
        $desk->without($id = $this->id($request), $said['to'], $this->plain($said['taker']), $this->plain($said['why']), $this->plain($said['second']), $said['key'], $this->me($request));

        return $this->one($id, 'Go now', 'Your reason is written down. A doctor looks at it afterwards.');
    }

    public function seen(Request $request, SleepDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::GiveSleep);
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:300'], ...self::KEY], ['words.*' => 'Write what you think of it.']);
        $desk->seen($id = $this->id($request), $this->plain($said['words']), $said['key'], $this->me($request));

        return $this->one($id, 'Looked at', 'Your words stand beside the reason.');
    }

    public function sign(Request $request, SleepDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::GiveSleep);
        $said = $request->validate(['read' => ['accepted'], 'words' => ['nullable', 'string', 'max:1000'], ...self::KEY], ['read.*' => 'Read the whole record first, and tick it.']);
        $desk->sign($id = $this->id($request), trim((string) ($said['words'] ?? '')), $said['key'], $this->me($request));

        return $this->one($id, 'Signed', 'Nobody can change it now. Something can be added below.');
    }

    public function add(Request $request, SleepDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::GiveSleep);
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:1000'], ...self::KEY], ['words.*' => 'Write what has to be added.']);
        $desk->add($id = $this->id($request), trim($said['words']), $said['key'], $this->me($request));

        return $this->one($id, 'Added', 'With your name and the time.');
    }

    public function rules(Request $request, SleepPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/SleepRules', [...$this->frame($request), 'page' => $pages->rules($this->centre($request), $this->me($request))]);
    }

    public function saveRule(Request $request, SleepRuleDesk $desk, SleepRules $limits): RedirectResponse
    {
        $this->open($request, Ability::WriteTheatreForms);
        $n = fn (string $k): int => $limits->number($k);

        if ($request->input('kind') === 'look') {
            $said = $request->validate(['questions' => ['required', 'array', 'min:1', "max:{$n('questions')}"], 'questions.*.words' => ['required', 'string', 'min:3', 'max:200'], 'questions.*.look' => ['nullable', 'in:yes,no']], ['questions.*.words.*' => 'Write a question.', 'questions.required' => 'Write at least one question.']);
            $desk->save('look', ['questions' => array_map(fn (array $q, int $i): array => ['key' => 'q'.($i + 1), 'words' => $this->plain($q['words']), 'look' => in_array($q['look'] ?? null, ['yes', 'no'], true) ? $q['look'] : ''], array_values($said['questions']), range(0, count($said['questions']) - 1))], $this->me($request));
        } else {
            $points = ['integer', 'min:0', "max:{$n('mostPoints')}"];
            $said = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80'], 'source' => ['required', 'string', 'min:3', 'max:200'], 'parts' => ['required', 'array', 'min:1', "max:{$n('parts')}"], 'parts.*.words' => ['required', 'string', 'min:2', 'max:120'], 'parts.*.least' => ['nullable', ...$points], 'parts.*.options' => ['required', 'array', 'min:2', "max:{$n('options')}"], 'parts.*.options.*.words' => ['required', 'string', 'min:1', 'max:160'], 'parts.*.options.*.points' => ['required', ...$points], 'enough' => ['required', 'integer', 'min:1', 'max:2000'], 'times' => ['required', 'integer', 'min:1', "max:{$n('mostTimes')}"], 'again' => ['required', 'integer', 'min:1', "max:{$n('mostAgain')}"]],
                ['name.*' => 'Give the score a name.', 'source.*' => 'Write where it comes from, and that your hospital may use it.', 'parts.*.words.*' => 'Write what somebody looks at.', 'parts.*.least.*' => 'A whole number, or leave it empty.', 'parts.*.options.required' => 'Write at least two answers.', 'parts.*.options.min' => 'Write at least two answers.', 'parts.*.options.*.words.*' => 'Write the answer.', 'parts.*.options.*.points.*' => 'Write the points.', 'enough.*' => 'Write how many points are enough.', 'times.*' => "Choose 1 to {$n('mostTimes')}.", 'again.*' => "Write minutes, from 1 to {$n('mostAgain')}."]);
            $parts = array_values($said['parts']);
            $desk->save('wake', ['name' => $this->plain($said['name']), 'source' => $this->plain($said['source']), 'parts' => array_map(fn (array $p, int $i): array => ['key' => 'p'.($i + 1), 'words' => $this->plain($p['words']), 'least' => isset($p['least']) ? (int) $p['least'] : null, 'options' => array_values(array_map(fn (array $o): array => ['words' => $this->plain($o['words']), 'points' => (int) $o['points']], $p['options']))], $parts, array_keys($parts)), 'enough' => (int) $said['enough'], 'times' => (int) $said['times'], 'again' => (int) $said['again']], $this->me($request));
        }

        return to_route('centre.sleep.rules')->with('message', $this->done('Saved', 'It counts when another doctor has read and signed it.'));
    }

    public function signRule(Request $request, SleepRuleDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SignTheatreForms);
        $request->validate(['read' => ['accepted']], ['read.*' => 'Read every line first, and tick it.']);
        $desk->sign($this->named($request, 'sleeprule'), $this->me($request));

        return to_route('centre.sleep.rules')->with('message', $this->done('Signed', 'It counts from now on.'));
    }

    private function id(Request $request): string
    {
        return $this->named($request, 'theatrecase');
    }

    private function one(string $id, string $title, string $text): RedirectResponse
    {
        return to_route('centre.sleep.one', $id)->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $ability = Ability::SeeTheatre): void
    {
        $this->allow($request, $ability);
        abort_unless(app(SleepDesk::class)->on($this->centre($request)), 404);
    }
}
