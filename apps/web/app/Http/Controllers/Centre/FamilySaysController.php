<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\FamilySays\SayDesk;
use App\FamilySays\SayPages;
use App\FamilySays\SayRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** What families say, and what becomes of it. */
final class FamilySaysController extends CentreController
{
    public function index(Request $request, SayPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/FamilySays', [...$this->frame($request), 'board' => $pages->board($this->centre($request))]);
    }

    public function store(Request $request, SayDesk $desk, SayRules $rules): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['about' => ['required', Rule::in(array_keys($rules->subjects))], 'hard' => ['required', 'integer', 'between:1,3'], 'words' => ['required', 'string', 'min:3', 'max:'.$rules->number('letters')], 'name' => ['nullable', 'string', 'max:100'], 'key' => ['required', 'uuid']],
            ['about.*' => 'Choose what it was about.', 'hard.*' => 'Choose how it was.', 'words.*' => 'Write what this person said, in their words.', 'name.*' => 'At most 100 letters.']);
        $desk->wrote($said['about'], (int) $said['hard'], trim($said['words']), str($said['name'] ?? '')->squish()->toString() ?: null, $said['key'], $this->me($request));

        return to_route('centre.says')->with('message', $this->done('Written down', 'In the words of this person, with your name as the writer.'));
    }

    public function step(Request $request, string $familysay, string $step, SayDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['key' => ['required', 'uuid'], 'words' => [Rule::requiredIf($step !== 'look'), 'nullable', 'string', 'min:5', 'max:1000']], ['words.*' => $step === 'hq' ? 'Write what does not work, in your own words and without a name.' : 'Write a short answer in simple words.']);
        $words = trim($said['words'] ?? '');
        $sent = $step === 'answer' && $desk->answer($familysay, $words, $said['key'], $this->me($request), $this->centre($request));
        $step === 'look' && $desk->look($familysay, $said['key'], $this->me($request));
        $step === 'hq' && $desk->toHq($familysay, $words, $said['key'], $this->centre($request), $this->account($request), $this->me($request));
        [$title, $text] = match ($step) {
            'look' => ['You look at it', 'The person sees that somebody has read it.'], 'answer' => ['Answered', $sent ? 'This person gets a message, and reads it in the app.' : 'Who wrote it in the app can read it now. No message goes out without a name. To anybody else, say it.'], default => ['HQ has it', 'You find the answer under Help. Then tell this person.'],
        };

        return back()->with('message', $this->done($title, $text));
    }

    private function open(Request $request): void
    {
        abort_unless(app(SayDesk::class)->on($this->centre($request)), 404);
        $this->allow($request, Ability::HearFamilies);
    }
}
