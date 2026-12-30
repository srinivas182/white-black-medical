<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\HourChart\CloseRules;
use App\HourChart\HourPages;
use App\HourChart\SheetDesk;
use App\LastDays\StepDesk;
use App\LastDays\WordDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Wishes and decisions, and what is done when somebody has died. No flower anywhere on these pages. */
final class LastDaysController extends CentreController
{
    private const array KEY = ['key' => ['required', 'uuid']];

    public function words(Request $request, WordDesk $desk): Response
    {
        $this->open($request);

        return Inertia::render('centre/StayWords', [...$this->frame($request), 'page' => $desk->page($this->named($request, 'stay'), $this->centre($request), $this->me($request))]);
    }

    public function wish(Request $request, WordDesk $desk, CloseRules $rules): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['topic' => ['required', Rule::in(array_keys($rules->wishes))], 'words' => ['required', 'string', 'min:2', "max:{$rules->number('words')}"], 'by' => ['required', 'string', 'min:2', 'max:100'], ...self::KEY], ['topic.*' => 'Choose what it is about.', 'words.*' => 'Write it in the words of this person.', 'by.*' => 'Write who said it.']);
        $desk->wish($this->named($request, 'stay'), $said['topic'], trim($said['words']), $this->plain($said['by']), $said['key'], $this->me($request));

        return $this->back($request, 'words', 'Written down', 'Everybody who cares for this person can read it.');
    }

    public function decide(Request $request, WordDesk $desk, CloseRules $rules): RedirectResponse
    {
        $this->open($request, Ability::RoundWards);
        $today = Country::of($this->centre($request)->country)->today()->toDateString();
        $said = $request->validate(['words' => ['required', 'string', 'min:5', "max:{$rules->number('words')}"], 'talked' => ['required', 'string', 'min:3', 'max:500'], 'until' => ['required', 'date_format:Y-m-d', "after_or_equal:{$today}"], ...self::KEY], ['words.*' => 'Write exactly what was decided, and what goes on.', 'talked.*' => 'Write with whom you talked, and what this person said. Or why it was not possible.', 'until.*' => 'Choose the day on which somebody looks at it again.']);
        $desk->decide($this->named($request, 'stay'), trim($said['words']), trim($said['talked']), $said['until'], $said['key'], $this->me($request));

        return $this->back($request, 'words', 'Written down. It does not count yet', 'A second doctor has to read it and agree.');
    }

    public function answer(Request $request, WordDesk $desk): RedirectResponse
    {
        $off = $this->named($request, 'answer') === 'off';
        $this->open($request, $off ? Ability::NurseWards : Ability::RoundWards);
        $said = $request->validate([...($off ? ['words' => ['required', 'string', 'min:3', 'max:300']] : ['read' => ['accepted']]), ...self::KEY], ['words.*' => 'Write why it does not count any more.', 'read.*' => 'Read every word first, and tick it.']);
        [$stay, $line, $me] = [$this->named($request, 'stay'), (int) $request->route('line'), $this->me($request)];
        $off ? $desk->off($stay, $line, $this->plain($said['words']), $said['key'], $me) : $desk->agree($stay, $line, $said['key'], $me);

        return $off ? $this->back($request, 'words', 'It does not count any more', 'Tell everybody at the bed by voice, now.') : $this->back($request, 'words', 'It counts', 'Tell the nurse by voice too.');
    }

    public function index(Request $request, StepDesk $desk): Response
    {
        $this->open($request);

        return Inertia::render('centre/LastBoard', [...$this->frame($request), 'board' => $desk->board($this->centre($request), $this->me($request))]);
    }

    public function last(Request $request, StepDesk $desk): Response
    {
        $this->open($request);

        return Inertia::render('centre/StayLast', [...$this->frame($request), 'page' => $desk->page($this->named($request, 'stay'), $this->centre($request), $this->me($request))]);
    }

    public function time(Request $request, StepDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['at' => ['required', 'date_format:Y-m-d H:i'], 'doctor' => ['required', 'string', 'min:2', 'max:100'], 'words' => ['nullable', 'string', 'max:300'], ...self::KEY], ['at.*' => 'Write the day and the time.', 'doctor.*' => 'Write which doctor said it.', 'words.*' => 'Use at most 300 letters.']);
        $said['at'] <= now()->setTimezone(Country::of($this->centre($request)->country)->timezone)->format('Y-m-d H:i') || throw ValidationException::withMessages(['at' => 'This time has not come yet.']);
        $desk->time($this->named($request, 'stay'), $said['at'], $this->plain($said['doctor']), $this->plain($said['words'] ?? ''), $said['key'], $this->me($request));

        return $this->back($request, 'last', 'Written down', 'With your name.');
    }

    public function step(Request $request, StepDesk $desk): RedirectResponse
    {
        $this->open($request);
        $state = $this->named($request, 'state');
        abort_unless(in_array($state, ['done', 'skip', 'undo'], true), 404);
        $said = $request->validate(['words' => [Rule::requiredIf($state !== 'done'), 'nullable', 'string', 'max:300'], ...self::KEY], ['words.*' => $state === 'skip' ? 'Write why it is not needed here.' : 'Write what was wrong.']);
        $desk->step($this->named($request, 'stay'), 's'.$this->named($request, 'step'), $state, $this->plain($said['words'] ?? ''), $said['key'], $this->me($request));

        return $this->back($request, 'last', 'Written down', 'With your name and the time.');
    }

    public function note(Request $request, StepDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['words' => ['required', 'string', 'min:2', 'max:500'], ...self::KEY], ['words.*' => 'Write what the next one has to know.']);
        $desk->note($this->named($request, 'stay'), $this->plain($said['words']), $said['key'], $this->me($request));

        return $this->back($request, 'last', 'Written down', 'With your name and the time.');
    }

    public function hand(Request $request, StepDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['to' => ['required', 'string', 'min:2', 'max:100'], 'company' => ['required', 'string', 'min:2', 'max:120'], 'second' => ['required', 'uuid'], 'checked' => ['accepted'], 'words' => ['nullable', 'string', 'max:300'], ...self::KEY], ['to.*' => 'Write the name of the person who takes over.', 'company.*' => 'Write where this person comes from.', 'second.*' => 'Choose the second person who looked.', 'checked.*' => 'Both of you read the name and the band first. Then tick it.', 'words.*' => 'Use at most 300 letters.']);
        $desk->hand($this->named($request, 'stay'), $this->plain($said['to']), $this->plain($said['company']), $said['second'], $this->plain($said['words'] ?? ''), $said['key'], $this->me($request));

        return $this->back($request, 'last', 'Written down', 'With both names and the time.');
    }

    public function sheets(Request $request, HourPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/LastSheets', [...$this->frame($request), 'page' => $pages->sheets($this->centre($request), $this->me($request), 'last')]);
    }

    public function saveSheet(Request $request, SheetDesk $desk, CloseRules $rules): RedirectResponse
    {
        $this->open($request, Ability::WriteScores);
        $most = $rules->number('steps');
        $said = $request->validate(['steps' => ['required', 'array', 'min:1', "max:{$most}"], 'steps.*.words' => ['required', 'string', 'min:3', 'max:200'], 'steps.*.who' => ['nullable', 'string', 'max:80'], 'steps.*.paper' => ['required', 'boolean']], ['steps.*.words.*' => 'Write what has to be done.', 'steps.*.who.*' => 'Use at most 80 letters.', 'steps.*' => "Write 1 to {$most} steps."]);
        $steps = array_values($said['steps']);
        $desk->save('last', null, 'When somebody has died', ['steps' => array_map(fn (array $s, int $i): array => ['key' => 's'.($i + 1), 'words' => $this->plain($s['words']), 'who' => $this->plain($s['who'] ?? ''), 'paper' => (bool) $s['paper']], $steps, array_keys($steps))], $this->me($request));

        return to_route('centre.last_sheets')->with('message', $this->calmly('Saved for the signature', 'A doctor who did not write it has to read and sign it.'));
    }

    /** @param  'words'|'last'  $page */
    private function back(Request $request, string $page, string $title, string $text): RedirectResponse
    {
        return to_route("centre.stay{$page}", $this->named($request, 'stay'))->with('message', $this->calmly($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $ability = Ability::NurseWards): void
    {
        $this->allow($request, $ability);
        abort_unless(app(WordDesk::class)->on($this->centre($request)), 404);
    }
}
