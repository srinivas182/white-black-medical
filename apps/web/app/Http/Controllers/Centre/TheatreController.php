<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\BeforeOperation\BeforeRules;
use App\Theatre\TheatreDesk;
use App\Theatre\TheatreFormDesk;
use App\Theatre\TheatrePages;
use App\Theatre\TheatreRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Around an operation: the yes, the mark, the three checks and the note. */
final class TheatreController extends CentreController
{
    private const array KEY = ['key' => ['required', 'uuid']];

    private const array VERSION = ['version' => ['required', 'integer']];

    public function index(Request $request, TheatrePages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/Theatre', [...$this->frame($request), 'board' => $pages->board($this->centre($request), $this->me($request))]);
    }

    public function show(Request $request, TheatrePages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/TheatreCase', [...$this->frame($request), 'file' => $pages->case($this->named($request, 'theatrecase'), $this->centre($request), $this->me($request))]);
    }

    public function begin(Request $request, TheatreDesk $desk, TheatreRules $rules): RedirectResponse
    {
        $this->open($request, Ability::KeepTheatre);
        $said = $request->validate(['from' => ['required', 'in:operation,stay,arrival'], 'who' => ['required', 'uuid'], 'waits' => ['required', 'boolean'], 'urgent' => [Rule::requiredIf(! $request->boolean('waits', true)), 'nullable', 'string', 'min:3', 'max:200'], ...$this->plan($rules), ...self::KEY], ['who.*' => 'Choose who it is.', 'waits.*' => 'Can it wait? Choose one.', 'urgent.*' => 'Write in a few words why it cannot wait.', ...$this->planWords()]);
        $case = $desk->begin($said['from'], $said['who'], ['what' => $this->plain($said['what']), 'side' => $said['side'], 'urgent' => $said['waits'] ? null : $this->plain($said['urgent']), 'at' => $said['at'] ?? null, 'surgeon' => $said['surgeon'], 'key' => $said['key']], $this->centre($request), $this->me($request));

        return $this->one($case->id, 'Added', 'Five steps: the yes, the mark, the checks, the note.');
    }

    public function change(Request $request, TheatreDesk $desk, TheatreRules $rules): RedirectResponse
    {
        $this->open($request, Ability::KeepTheatre);
        $said = $request->validate([...$this->plan($rules), ...self::KEY], $this->planWords());
        $other = $desk->change($id = $this->id($request), $this->plain($said['what']), $said['side'], $said['at'] ?? null, $said['surgeon'], $said['key'], $this->centre($request), $this->me($request));

        return $this->one($id, 'Changed', $other ? 'The yes and the mark do not count any more. Talk with the patient again.' : 'The yes still counts.');
    }

    public function off(Request $request, TheatreDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::KeepTheatre);
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:300']], ['words.*' => 'Write why it does not happen.']);
        $desk->off($this->id($request), $this->plain($said['words']), $this->me($request));

        return to_route('centre.theatre')->with('message', $this->done('Taken off the list', 'Tell the patient, and that eating is allowed again if your team agrees.'));
    }

    public function yes(Request $request, TheatreDesk $desk, BeforeRules $languages): RedirectResponse
    {
        $this->open($request, Ability::TakeConsent);
        $patient = $request->input('who') === 'patient';
        $paper = $request->input('way') === 'paper';
        $said = $request->validate([...self::VERSION, ...self::KEY, 'talked' => ['accepted'], 'who' => ['required', 'in:patient,parent,other'], 'name' => [Rule::requiredIf(! $patient), 'nullable', 'string', 'max:120'], 'relation' => [Rule::requiredIf($request->input('who') === 'other'), 'nullable', 'string', 'max:120'], 'why' => [Rule::requiredIf($request->input('who') === 'other'), 'nullable', 'string', 'max:200'], 'beside' => ['nullable', 'string', 'max:120'],
            'lang' => ['required', Rule::in(array_keys($languages->languages))], 'helper' => ['nullable', 'string', 'max:120'], 'way' => ['required', 'in:screen,paper'], 'form' => ['nullable', 'uuid'], 'where' => [Rule::requiredIf($paper), 'nullable', 'string', 'max:200'],
            'lines' => ['present', 'array', 'max:60'], 'lines.*' => ['array', 'max:600'], 'lines.*.*' => ['array', 'size:2'], 'lines.*.*.*' => ['integer', 'between:0,600']],
            ['talked.*' => 'Talk with this person first, and tick it.', 'who.*' => 'Choose who says yes.', 'name.*' => 'Write the name of who says yes.', 'relation.*' => 'Write why this person may decide.', 'why.*' => 'Write why the patient cannot say it.', 'lang.*' => 'Choose the language in which you talked.', 'way.*' => 'Choose how it was signed.', 'where.*' => 'Write where the signed paper lies.', 'lines*' => 'This signature did not arrive. Please sign again.']);
        $words = fn (string $k): string => $this->plain((string) ($said[$k] ?? ''));
        $desk->yes($id = $this->id($request), ['version' => (int) $said['version'], 'who' => $said['who'], 'name' => $words('name'), 'relation' => $words('relation'), 'why' => $words('why'), 'beside' => $words('beside'), 'lang' => $said['lang'], 'helper' => $words('helper'), 'way' => $said['way'], 'form' => $said['form'] ?? null, 'lines' => array_values($said['lines']), 'where' => $words('where')], $said['key'], $this->me($request));

        return $this->one($id, 'The yes is written down', 'It counts for this operation and this side. It can be taken back at any time.');
    }

    public function back(Request $request, TheatreDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['by' => ['required', 'string', 'min:2', 'max:120'], 'words' => ['nullable', 'string', 'max:300'], ...self::KEY], ['by.*' => 'Write who says it.']);
        $desk->back($id = $this->id($request), $this->plain($said['by']), $this->plain($said['words'] ?? ''), $said['key'], $this->me($request));

        return $this->one($id, 'The yes does not count any more', 'Tell the surgeon now, by voice.');
    }

    public function without(Request $request, TheatreDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::TakeConsent);
        $said = $request->validate([...self::VERSION, ...self::KEY, 'why' => ['required', 'string', 'min:10', 'max:400'], 'second' => ['required', 'string', 'min:3', 'max:120']], ['why.*' => 'Write why nobody can be asked, and why it cannot wait.', 'second.*' => 'Write the name of the second person who agrees.']);
        $desk->without($id = $this->id($request), (int) $said['version'], $this->plain($said['why']), $this->plain($said['second']), $said['key'], $this->me($request));

        return $this->one($id, 'Written down', 'With both names. Ask as soon as somebody can answer.');
    }

    public function mark(Request $request, TheatreDesk $desk, TheatreRules $rules): RedirectResponse
    {
        $this->open($request, Ability::Operate);
        $marks = $request->boolean('marks');
        $said = $request->validate([...self::VERSION, ...self::KEY, 'marks' => ['required', 'boolean'], 'side' => [Rule::requiredIf($marks), 'nullable', Rule::in(array_keys($rules->sides))], 'words' => ['required', 'string', 'min:2', 'max:200'], 'awake' => [Rule::requiredIf($marks), 'nullable', 'boolean']], ['marks.*' => 'Is it marked? Choose one.', 'side.*' => 'Choose the side that you have marked.', 'words.*' => $marks ? 'Write where the mark is.' : 'Write why it is not marked.', 'awake.*' => 'Did the patient help? Choose one.']);
        $desk->mark($id = $this->id($request), (int) $said['version'], $marks ? $said['side'] : null, $this->plain($said['words']), $marks && $said['awake'], $said['key'], $this->me($request));

        return $this->one($id, 'Written down', $marks ? 'The mark fits what is planned.' : 'With your name and the reason.');
    }

    public function check(Request $request, TheatreDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::CheckTheatre);
        $said = $request->validate([...self::VERSION, ...self::KEY, 'form' => ['required', 'uuid'], 'answers' => ['present', 'array', 'max:60'], 'words' => ['present', 'array', 'max:60'], 'people' => ['required', 'string', 'min:3', 'max:300'], 'at' => ['nullable', 'date_format:Y-m-d H:i']], ['people.*' => 'Write who took part.', 'at.*' => 'Choose the day and the time.']);
        $people = array_values(array_filter(array_map($this->plain(...), explode(',', $said['people'])), fn (string $n): bool => $n !== ''));
        count($people) >= 2 || throw ValidationException::withMessages(['people' => 'A check needs at least two people. Write their names with a comma between them.']);
        $good = $desk->check($id = $this->id($request), $this->moment($request), (int) $said['version'], $said['form'], $said['answers'], $said['words'], $people, $said['at'] ?? null, $said['key'], $this->centre($request), $this->me($request));

        return $good ? $this->one($id, 'The check is done', 'You can go on.')
            // Never in green: what was written down says that something is wrong.
            : to_route('centre.theatre.one', $id)->with('message', ['kind' => 'stopped', 'title' => 'Written down, and something is wrong', 'text' => 'Put it right and read the check again. Or write why it goes on.']);
    }

    public function goOn(Request $request, TheatreDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::CheckTheatre);
        $said = $request->validate(['why' => ['required', 'string', 'min:3', 'max:300'], ...self::KEY], ['why.*' => 'Write why it goes on.']);
        $desk->goOn($id = $this->id($request), $this->moment($request), $this->plain($said['why']), $said['key'], $this->me($request));

        return $this->one($id, 'Written down', 'With your name. It stays readable.');
    }

    public function note(Request $request, TheatreDesk $desk, TheatreRules $rules): RedirectResponse
    {
        $sign = $request->boolean('sign');
        $this->open($request, $sign ? Ability::Operate : Ability::WriteOperationNote);
        $said = $request->validate(['sign' => ['required', 'boolean'], 'side' => [Rule::requiredIf($sign), 'nullable', Rule::in(array_keys($rules->sides))], 'differs' => ['nullable', 'string', 'max:300'], 'fields' => ['required', 'array'], 'fields.*' => ['nullable', 'string', 'max:4000'], ...self::KEY], ['side.*' => 'Choose the side that was operated.', 'fields.*' => 'At most 4000 letters.']);
        $fields = $errors = [];

        foreach ($rules->note as $k => $f) {
            $fields[$k] = trim((string) ($said['fields'][$k] ?? ''));
            $sign && $f['must'] && $fields[$k] === '' && $errors["fields.{$k}"] = $f['help'] === '' ? 'Write this before you sign.' : ucfirst("{$f['help']}.");
        }

        $errors === [] || throw ValidationException::withMessages($errors);
        $desk->note($id = $this->id($request), (string) ($said['side'] ?? ''), $this->plain($said['differs'] ?? ''), $fields, $sign, $said['key'], $this->me($request));

        return $this->one($id, $sign ? 'Signed' : 'Saved, not signed', $sign ? 'Nobody can change it now. The ward can read it.' : 'The surgeon reads and signs it.');
    }

    public function add(Request $request, TheatreDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteOperationNote);
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:2000'], ...self::KEY], ['words.*' => 'Write what has to be added.']);
        $desk->add($id = $this->id($request), $this->plain($said['words']), $said['key'], $this->me($request));

        return $this->one($id, 'Added', 'With your name and the time. The signed words stay as they are.');
    }

    public function forms(Request $request, TheatrePages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/TheatreForms', [...$this->frame($request), 'page' => $pages->forms($this->centre($request), $this->me($request))]);
    }

    public function saveForm(Request $request, TheatreFormDesk $desk, TheatreRules $rules, BeforeRules $languages): RedirectResponse
    {
        $this->open($request, Ability::WriteTheatreForms);
        $consent = $request->input('kind') === 'consent';
        $said = $request->validate(['kind' => ['required', 'in:consent,check'], 'lang' => [Rule::requiredIf($consent), 'nullable', Rule::in(array_keys($languages->languages))], 'words' => [Rule::requiredIf($consent), 'nullable', 'string', 'min:20', 'max:6000'],
            'moments' => [Rule::requiredIf(! $consent), 'nullable', 'array'], 'moments.*' => ['array', "max:{$rules->number('items')}"], 'moments.*.*.words' => ['required', 'string', 'min:3', 'max:200'], 'moments.*.*.want' => ['required', 'boolean'], 'moments.*.*.na' => ['required', 'boolean']],
            ['lang.*' => 'Choose a language.', 'words.*' => 'Write what somebody signs, at least a sentence.', 'moments.*.*.words.*' => 'Write this line, 3 to 200 letters.', 'moments.*' => 'Too many lines, or one is not complete.']);
        $body = ['words' => trim($said['words'] ?? '')];

        if (! $consent) {
            $body = ['moments' => []];

            foreach (array_keys($rules->moments) as $m) {
                $lines = array_values($said['moments'][$m] ?? []);
                $lines === [] && throw ValidationException::withMessages(["moments.{$m}" => 'Write at least one line for this moment.']);
                $body['moments'][$m] = array_map(fn (array $l, int $i): array => ['key' => (string) ($i + 1), 'words' => $this->plain($l['words']), 'want' => (bool) $l['want'], 'na' => (bool) $l['na']], $lines, array_keys($lines));
            }
        }

        $desk->save($consent ? 'consent' : 'check', $consent ? $said['lang'] : 'en', $body, $this->me($request));

        return $this->kept('Saved for the signature', 'A doctor who did not write it has to read and sign it.');
    }

    public function signForm(Request $request, TheatreFormDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SignTheatreForms);
        $request->validate(['read' => ['accepted']], ['read.*' => 'Read every line first, and tick it.']);
        $desk->sign($this->named($request, 'theatreform'), $this->me($request));

        return $this->kept('Signed', 'It counts from now on.');
    }

    public function formOff(Request $request, TheatreFormDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteTheatreForms);
        $desk->off($this->named($request, 'theatreform'), $this->me($request));

        return $this->kept('Taken away', 'What was signed with it stays readable.');
    }

    /** @return array<string, list<mixed>> */
    private function plan(TheatreRules $rules): array
    {
        return ['what' => ['required', 'string', 'min:3', 'max:200'], 'side' => ['required', Rule::in(array_keys($rules->sides))], 'surgeon' => ['required', 'uuid'], 'at' => ['nullable', 'date_format:Y-m-d H:i']];
    }

    /** @return array<string, string> */
    private function planWords(): array
    {
        return ['what.*' => 'Write which operation.', 'side.*' => 'Choose the side.', 'surgeon.*' => 'Choose who operates.', 'at.*' => 'Choose a day and a time, or leave both empty.'];
    }

    private function moment(Request $request): string
    {
        $m = (string) $request->route('moment');
        abort_unless(isset(app(TheatreRules::class)->moments[$m]), 404);

        return $m;
    }

    private function id(Request $request): string
    {
        return $this->named($request, 'theatrecase');
    }

    private function one(string $id, string $title, string $text): RedirectResponse
    {
        return to_route('centre.theatre.one', $id)->with('message', $this->done($title, $text));
    }

    private function kept(string $title, string $text): RedirectResponse
    {
        return to_route('centre.theatre.forms')->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $ability = Ability::SeeTheatre): void
    {
        $this->allow($request, $ability);
        abort_unless(app(TheatreDesk::class)->on($this->centre($request)), 404);
    }
}
