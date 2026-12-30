<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\BeforeOperation\BeforeDesk;
use App\BeforeOperation\BeforePages;
use App\BeforeOperation\BeforeRules;
use App\BeforeOperation\OperationSheet;
use App\BeforeOperation\SheetDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Before the operation, for the hospital. */
final class OperationsController extends CentreController
{
    public function index(Request $request, BeforePages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/Operations', [...$this->frame($request), 'board' => $pages->board($this->centre($request), $this->me($request))]);
    }

    public function show(Request $request, BeforePages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/OperationFile', [...$this->frame($request), 'file' => $pages->file($this->named($request, 'operation'), $this->centre($request), $this->me($request))]);
    }

    public function begin(Request $request, BeforeDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['plan' => ['required', 'uuid'], 'sheet' => ['required', 'uuid'], 'at' => ['nullable', 'date_format:Y-m-d H:i']], ['plan.*' => 'Choose who it is.', 'sheet.*' => 'Choose which operation.', 'at.*' => 'Choose a day and a time, or leave both empty.']);
        $o = $desk->begin($said['plan'], $said['sheet'], $said['at'] ?? null, $this->centre($request), $this->me($request));

        return $this->one($o->id, 'Added', 'The patient gets a message in the daytime. It does not say that it is an operation.');
    }

    public function time(Request $request, BeforeDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['at' => ['nullable', 'date_format:Y-m-d H:i']], ['at.*' => 'Choose a day and a time.']);
        $desk->time($id = $this->named($request, 'operation'), $said['at'] ?? null, $this->centre($request), $this->me($request));

        return $this->one($id, 'The time is changed', 'The patient gets a message in the daytime. Is it soon? Then call.');
    }

    public function off(Request $request, BeforeDesk $desk): RedirectResponse
    {
        $this->open($request);
        $desk->off($this->named($request, 'operation'), $this->me($request));

        return to_route('centre.operations')->with('message', $this->done('Taken off the list', 'The stay is still planned. Tell the patient.'));
    }

    /** For somebody without the app: what this person says by phone or at the desk. */
    public function answers(Request $request, BeforeDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['sheet' => ['required', 'uuid'], 'answers' => ['required', 'array', 'max:40'], 'answers.*' => ['nullable', 'string', 'max:400'], 'told' => ['required', 'string', 'min:2', 'max:100'], 'key' => ['required', 'uuid']], ['told.*' => 'Write who tells you this.', 'answers.*' => 'At most 400 letters.']);
        $desk->say($id = $this->named($request, 'operation'), $said['sheet'], 'answers', $said['answers'], $this->told($request, $said['told']), $said['key'], $this->me($request));

        return $this->one($id, 'Written down', 'With your name, and with who told you.');
    }

    private function told(Request $request, string $who): string
    {
        return "{$this->plain($who)}, written down by {$this->me($request)->name}";
    }

    public function times(Request $request, BeforeDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['sheet' => ['required', 'uuid'], 'at' => ['required', 'integer'], 'told' => ['required', 'string', 'min:2', 'max:100'], 'key' => ['required', 'uuid']], ['told.*' => 'Write to whom you said it.']);
        $desk->say($id = $this->named($request, 'operation'), $said['sheet'], 'times', ['at' => (int) $said['at']], $this->told($request, $said['told']), $said['key'], $this->me($request));

        return $this->one($id, 'Written down', 'This person knows until when to eat and drink.');
    }

    public function seen(Request $request, BeforeDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::AnswerBeforeOperation);
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:300'], 'key' => ['required', 'uuid']], ['words.*' => 'Write what you did, at least 3 letters.']);
        $desk->seen($id = $this->named($request, 'operation'), (int) $request->route('line'), $this->plain($said['words']), $said['key'], $this->me($request));

        return $this->one($id, 'Written down', 'With your name and the time.');
    }

    public function reply(Request $request, BeforeDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::AnswerBeforeOperation);
        $talked = $request->boolean('talked');
        $said = $request->validate(['talked' => ['boolean'], 'words' => [Rule::requiredIf(! $talked), 'nullable', 'string', 'max:600'], 'key' => ['required', 'uuid']], ['words.*' => 'Write a short answer, or say that you talked about it.']);
        $desk->reply($id = $this->named($request, 'operation'), (int) $request->route('line'), $talked ? null : $this->plain($said['words'] ?? ''), $said['key'], $this->me($request), $this->centre($request));

        return $this->one($id, $talked ? 'Written down' : 'Answered', $talked ? 'The patient sees that you talked about it.' : 'The patient can read it now.');
    }

    public function sheets(Request $request, BeforePages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/OperationSheets', [...$this->frame($request), 'page' => $pages->sheets($this->centre($request), $this->me($request))]);
    }

    public function save(Request $request, SheetDesk $desk, BeforeRules $rules): RedirectResponse
    {
        $this->open($request, Ability::WriteOperationSheets);
        $said = $request->validate(['replaces' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'min:3', 'max:120'], 'parts' => ['required', 'array'], 'parts.*' => ['nullable', 'string', 'max:4000'],
            'questions' => ['present', 'array', "max:{$rules->number('questions')}"], 'questions.*.words' => ['required', 'string', 'min:3', 'max:300'], 'questions.*.kind' => ['required', 'in:yesno,words'], 'questions.*.tell' => ['nullable', 'in:yes,no'],
            'stops' => ['present', 'array', "max:{$rules->number('stops')}"], 'stops.*.words' => ['required', 'string', 'min:2', 'max:120'], 'stops.*.hours' => ['required', 'numeric', 'min:0.25', "max:{$rules->number('mostHours')}"]],
            ['name.*' => 'Give it a name that a patient understands.', 'parts.*' => 'At most 4000 letters.', 'questions.*.words.*' => 'Write the question, 3 to 300 letters.', 'questions.*' => 'Too many questions, or one is not complete.', 'stops.*.words.*' => 'Write what has to end, for example food and milk.', 'stops.*.hours.*' => "Hours before the beginning, up to {$rules->number('mostHours')}, for example 6 or 1.5.", 'stops.*' => 'Too many lines, or one is not complete.']);
        $parts = $errors = [];

        foreach ($rules->parts as $key => $p) {
            $words = trim((string) ($said['parts'][$key] ?? ''));
            $words === '' && $p['must'] && $errors["parts.{$key}"] = 'Write this part. Patients have to read it.';
            $words === '' || $parts[] = ['key' => $key, 'title' => $p['title'], 'words' => $words];
        }

        $errors === [] || throw ValidationException::withMessages($errors);
        $questions = $stops = [];

        foreach (array_values($said['questions']) as $i => $q) {
            $questions[] = ['key' => (string) ($i + 1), 'words' => $this->plain((string) $q['words']), 'kind' => (string) $q['kind'], 'tell' => (string) ($q['tell'] ?? '')];
        }

        foreach (array_values($said['stops']) as $i => $s) {
            $stops[] = ['key' => (string) ($i + 1), 'words' => $this->plain((string) $s['words']), 'minutes' => (int) round(60 * (float) $s['hours'])];
        }

        $desk->save($said['replaces'] ?? null, $this->plain($said['name']), ['parts' => $parts, 'questions' => $questions, 'stops' => $stops], $this->me($request));

        return $this->kept('Saved for the signature', 'A doctor who did not write it has to read and sign it.');
    }

    public function sign(Request $request, SheetDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SignOperationSheets);
        $request->validate(['read' => ['accepted']], ['read.*' => 'Read every part, every question and every hour first, and tick it.']);
        $n = $desk->sign($this->named($request, 'operationsheet'), $this->me($request));

        return $this->kept('Signed', $n === 0 ? 'It can be used now.' : ($n === 1 ? 'One person who still comes is asked again.' : "{$n} people who still come are asked again."));
    }

    public function sheetOff(Request $request, SheetDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteOperationSheets);
        $desk->off($this->named($request, 'operationsheet'), $this->me($request));

        return $this->kept('Taken away', 'What was read and answered stays written down.');
    }

    public function translate(Request $request, SheetDesk $desk, BeforeRules $rules): RedirectResponse
    {
        $this->open($request, Ability::WriteOperationSheets);
        $sheet = OperationSheet::query()->whereNull('off_at')->findOrFail($this->named($request, 'operationsheet'));
        $said = $request->validate(['lang' => ['required', Rule::in(array_diff(array_keys($rules->languages), ['en']))], 'name' => ['required', 'string', 'max:160'], 'parts' => ['required', 'array'], 'questions' => ['present', 'array'], 'stops' => ['present', 'array'], 'parts.*.title' => ['nullable', 'string', 'max:160'], 'parts.*.words' => ['nullable', 'string', 'max:6000'], 'questions.*' => ['nullable', 'string', 'max:500'], 'stops.*' => ['nullable', 'string', 'max:200']], ['lang.*' => 'Choose a language.', 'name.*' => 'Write the name in this language.']);
        $body = ['name' => $this->plain($said['name']), 'parts' => [], 'questions' => [], 'stops' => []];
        $errors = [];
        // All or nothing. Half a text in the own language is worse than none.
        $take = function (string $path, mixed $words) use (&$errors): string {
            $words = trim(is_string($words) ? $words : '');
            $words === '' && $errors[$path] = 'This is still missing in this language.';

            return $words;
        };

        foreach ($sheet->body['parts'] as $p) {
            $body['parts'][$p['key']] = ['title' => $take("parts.{$p['key']}.title", $said['parts'][$p['key']]['title'] ?? null), 'words' => $take("parts.{$p['key']}.words", $said['parts'][$p['key']]['words'] ?? null)];
        }

        foreach (['questions', 'stops'] as $list) {
            foreach ($sheet->body[$list] as $q) {
                $body[$list][$q['key']] = $take("{$list}.{$q['key']}", $said[$list][$q['key']] ?? null);
            }
        }

        $errors === [] || throw ValidationException::withMessages($errors);
        $desk->translate($sheet->id, $said['lang'], $body, $this->me($request));

        return $this->kept('Saved', 'No patient sees it before somebody else who speaks it has compared both.');
    }

    public function check(Request $request, SheetDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::AnswerBeforeOperation);
        $request->validate(['speaks' => ['accepted'], 'read' => ['accepted']], ['speaks.*' => 'Only somebody who speaks this language well can check it.', 'read.*' => 'Compare every line first, and tick it.']);
        $desk->check($this->named($request, 'operationwords'), $this->me($request));

        return $this->kept('Checked', 'Patients can choose this language now.');
    }

    public function wordsOff(Request $request, SheetDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteOperationSheets);
        $desk->wordsOff($this->named($request, 'operationwords'), $this->me($request));

        return $this->kept('Taken away', 'Patients read the other languages.');
    }

    private function one(string $id, string $title, string $text): RedirectResponse
    {
        return to_route('centre.operations.one', $id)->with('message', $this->done($title, $text));
    }

    private function kept(string $title, string $text): RedirectResponse
    {
        return to_route('centre.operations.sheets')->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $ability = Ability::PrepareOperations): void
    {
        $this->allow($request, $ability);
        abort_unless(app(BeforeDesk::class)->on($this->centre($request)), 404);
    }
}
