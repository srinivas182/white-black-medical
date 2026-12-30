<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Theatre\TheatreRules;
use App\TheatreCount\CountDesk;
use App\TheatreCount\CountPages;
use App\TheatreCount\CountRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The count of an operation, and the samples that were taken out. */
final class TheatreCountController extends CentreController
{
    private const array KEY = ['key' => ['required', 'uuid']];

    private const array SECOND = ['second' => ['required', 'uuid']];

    private const array SECOND_WORDS = ['second.*' => 'Choose who does it aloud with you.'];

    public function show(Request $request, CountPages $pages): Response
    {
        $this->open($request, Ability::SeeTheatre);

        return Inertia::render('centre/TheatreCount', [...$this->frame($request), 'file' => $pages->case($this->named($request, 'theatrecase'), $this->centre($request), $this->me($request))]);
    }

    public function in(Request $request, CountDesk $desk, CountRules $rules): RedirectResponse
    {
        $this->open($request, Ability::CheckTheatre);
        $said = $request->validate([...self::KEY, ...self::SECOND, 'items' => ['required', 'array', 'max:60'], 'items.*.name' => ['required', 'string', 'min:2', 'max:80'], 'items.*.n' => ['required', 'integer', 'min:1', "max:{$rules->number('most')}"]], [...self::SECOND_WORDS, 'items.*.name.*' => 'Write what it is.', 'items.*.n.*' => "1 to {$rules->number('most')}.", 'items.*' => 'Write how many of at least one thing.']);
        $desk->in($id = $this->id($request), array_values(array_map(fn (array $i): array => ['name' => $this->plain($i['name']), 'n' => (int) $i['n']], $said['items'])), $said['second'], $said['key'], $this->me($request));

        return $this->one($id, 'Written down', 'They have to come out again.');
    }

    public function undo(Request $request, CountDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::CheckTheatre);
        $said = $request->validate([...self::KEY, 'line' => ['required', 'integer'], 'words' => ['required', 'string', 'min:3', 'max:200']], ['words.*' => 'Write why it was wrong.']);
        $desk->undo($id = $this->id($request), (int) $said['line'], $this->plain($said['words']), $said['key'], $this->me($request));

        return $this->one($id, 'Taken back', 'The line stays readable. Count again.');
    }

    public function count(Request $request, CountDesk $desk, CountRules $rules): RedirectResponse
    {
        $this->open($request, Ability::CheckTheatre);
        $said = $request->validate([...self::KEY, ...self::SECOND, 'time' => ['required', 'string', 'max:120'], 'found' => ['required', 'array', 'max:120'], 'found.*.name' => ['required', 'string', 'max:80'], 'found.*.n' => ['required', 'integer', 'min:0', "max:{$rules->number('most')}"]], [...self::SECOND_WORDS, 'time.*' => 'Choose which count this is.', 'found*' => 'Type how many you have counted, for each line. Type 0 if there is none.']);
        $fits = $desk->count($id = $this->id($request), $said['time'], array_map(intval(...), array_column($said['found'], 'n', 'name')), $said['second'], $said['key'], $this->me($request));

        return $fits ? $this->one($id, 'The count is right', 'Look into the wound all the same. No count proves that nothing was left behind.')
            : to_route('centre.theatre.count', $id)->with('message', ['kind' => 'stopped', 'title' => 'Stop. The count is wrong', 'text' => 'Say it aloud to the surgeon now. Below stands what is missing.']);
    }

    public function settle(Request $request, CountDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::CheckTheatre);
        $said = $request->validate([...self::KEY, 'picture' => ['required', 'boolean'], 'words' => ['required', 'string', 'min:10', 'max:400'], 'doctor' => ['required', 'uuid']], ['picture.*' => 'Was a picture made? Choose one.', 'words.*' => 'Write what was done, and what came out of it.', 'doctor.*' => 'Choose the doctor who decided it.']);
        $desk->settle($id = $this->id($request), (bool) $said['picture'], $this->plain($said['words']), $said['doctor'], $said['key'], $this->me($request));

        return $this->one($id, 'Written down', 'The count stays wrong in the record, with what was done.');
    }

    public function without(Request $request, CountDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::CheckTheatre);
        $said = $request->validate([...self::KEY, 'why' => ['required', 'string', 'min:5', 'max:300']], ['why.*' => 'Write why nobody could count.']);
        $desk->without($id = $this->id($request), $this->plain($said['why']), $said['key'], $this->me($request));

        return $this->one($id, 'Written down', 'With your name. It stays readable.');
    }

    public function team(Request $request, CountDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::CheckTheatre);
        $said = $request->validate([...self::KEY, 'goes' => ['required', 'string', 'min:2', 'max:120'], 'comes' => ['required', 'string', 'min:2', 'max:120']], ['goes.*' => 'Write who goes.', 'comes.*' => 'Write who takes over.']);
        $desk->team($id = $this->id($request), $this->plain($said['goes']), $this->plain($said['comes']), $said['key'], $this->me($request));

        return $this->one($id, 'Written down', 'Count together before the first one goes, if your hospital says so.');
    }

    /* ---------- Samples ---------- */

    public function sample(Request $request, CountDesk $desk, TheatreRules $rules): RedirectResponse
    {
        $this->open($request, Ability::CheckTheatre);
        $said = $request->validate([...self::KEY, ...self::SECOND, 'what' => ['required', 'string', 'min:3', 'max:160'], 'side' => ['required', Rule::in(array_keys($rules->sides))], 'keep' => ['nullable', 'string', 'max:80'], 'over' => ['nullable', 'string', 'max:200']], [...self::SECOND_WORDS, 'what.*' => 'Write what it is, and from where in the body.', 'side.*' => 'Choose the side.', 'keep.*' => 'At most 80 letters.', 'over.*' => 'At most 200 letters.']);
        $desk->sample($id = $this->id($request), ['what' => $this->plain($said['what']), 'side' => $said['side'], 'keep' => $this->plain((string) ($said['keep'] ?? '')), 'over' => $this->plain((string) ($said['over'] ?? ''))], $said['second'], $said['key'], $this->me($request));

        return $this->one($id, 'The sample is on the list', 'Print the label now, before the next one is taken out.');
    }

    public function noSample(Request $request, CountDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::CheckTheatre);
        $said = $request->validate(self::KEY);
        $desk->noSample($id = $this->id($request), $said['key'], $this->me($request));

        return $this->one($id, 'Written down', 'Nothing was taken out for a laboratory.');
    }

    public function gone(Request $request, CountDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::CheckTheatre);
        $said = $request->validate(['who' => ['required', 'string', 'min:2', 'max:120'], 'to' => ['required', 'string', 'min:2', 'max:160']], ['who.*' => 'Write who takes it away.', 'to.*' => 'Write where it goes.']);
        $desk->gone($this->named($request, 'theatresample'), $this->plain($said['who']), $this->plain($said['to']), $this->me($request));

        return $this->before($request, 'It is on the way', 'It stays on the list until the laboratory has it.');
    }

    public function arrived(Request $request, CountDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::CheckTheatre);
        $said = $request->validate(['number' => ['nullable', 'string', 'max:60']], ['number.*' => 'At most 60 letters.']);
        $desk->arrived($this->named($request, 'theatresample'), $this->plain((string) ($said['number'] ?? '')), $this->me($request));

        return $this->before($request, 'The laboratory has it', 'It is off the list.');
    }

    public function sampleOff(Request $request, CountDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::CheckTheatre);
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:200']], ['words.*' => 'Write why it was wrong.']);
        $desk->sampleOff($this->named($request, 'theatresample'), $this->plain($said['words']), $this->me($request));

        return $this->before($request, 'Taken back', 'The line stays readable. Destroy the label.');
    }

    public function samples(Request $request, CountPages $pages): Response
    {
        $this->open($request, Ability::SeeTheatre);

        return Inertia::render('centre/TheatreSamples', [...$this->frame($request), 'page' => $pages->waiting($this->centre($request), $this->me($request))]);
    }

    public function label(Request $request, CountPages $pages): Response
    {
        $this->open($request, Ability::CheckTheatre);

        return Inertia::render('centre/SampleLabel', ['sample' => $pages->label($this->named($request, 'theatresample'), $this->centre($request))]);
    }

    /* ---------- What the hospital counts ---------- */

    public function list(Request $request, CountPages $pages): Response
    {
        $this->open($request, Ability::SeeTheatre);

        return Inertia::render('centre/CountList', [...$this->frame($request), 'page' => $pages->list($this->centre($request), $this->me($request))]);
    }

    public function saveList(Request $request, CountDesk $desk, CountRules $rules): RedirectResponse
    {
        $this->open($request, Ability::WriteTheatreForms);
        $said = $request->validate(['items' => ['required', 'array', "max:{$rules->number('items')}"], 'items.*' => ['required', 'string', 'min:2', 'max:80'], 'times' => ['required', 'array', "max:{$rules->number('times')}"], 'times.*.words' => ['required', 'string', 'min:3', 'max:120', 'distinct'], 'times.*.last' => ['required', 'boolean']], ['items.*' => 'Write what is counted, or take the line away.', 'times.*.words.distinct' => 'This stands there twice.', 'times.*' => 'Write when it is counted, or take the line away.']);
        $desk->save(array_values(array_map(fn (string $w): string => $this->plain($w), $said['items'])), array_values(array_map(fn (array $t): array => ['words' => $this->plain($t['words']), 'last' => (bool) $t['last']], $said['times'])), $this->me($request));

        return to_route('centre.theatre.counts')->with('message', $this->done('Saved', 'It counts when somebody else has signed it.'));
    }

    public function signList(Request $request, CountDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SignCounts);
        $request->validate(['read' => ['accepted']], ['read.*' => 'Read every line first, and tick it.']);
        $desk->sign($this->named($request, 'countlist'), $this->me($request));

        return to_route('centre.theatre.counts')->with('message', $this->done('Signed', 'It counts from now on. Without a last count no note is signed.'));
    }

    private function id(Request $request): string
    {
        return $this->named($request, 'theatrecase');
    }

    private function one(string $id, string $title, string $text): RedirectResponse
    {
        return to_route('centre.theatre.count', $id)->with('message', $this->done($title, $text));
    }

    private function before(Request $request, string $title, string $text): RedirectResponse
    {
        return back(fallback: route('centre.theatre.samples'))->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $ability): void
    {
        $this->allow($request, $ability);
        abort_unless(app(CountDesk::class)->on($this->centre($request)), 404);
    }
}
