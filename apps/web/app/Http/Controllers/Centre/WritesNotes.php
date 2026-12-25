<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\Http\Requests\NoteRequest;
use App\NoteHelp\NoteHelper;
use App\NoteHelp\SecondSignature;
use App\Notes\NoteBook;
use App\Patients\Patient;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The same steps for website and app. */
trait WritesNotes
{
    protected function keepDraft(NoteRequest $request, string $patient, NoteBook $book): void
    {
        $this->allow($request, Ability::WriteNotes);
        $book->keep(Patient::query()->findOrFail($patient), $request->body(), $this->me($request));
    }

    protected function signNote(NoteRequest $request, string $patient, NoteBook $book): void
    {
        $this->allow($request, Ability::WriteNotes);
        $country = Country::of($this->centre($request)->country);
        $found = Patient::query()->findOrFail($patient);
        $today = $country->today()->toDateString();
        $day = $request->string('day')->toString() ?: $today;
        $late = $request->string('late')->squish()->toString();
        $this->must('body', $request->body() !== [], 'Write at least one part.');
        $this->must('day', $day <= $today && $day >= $found->birth_date, 'The day of care cannot be in the future.');
        $this->must('late', $day === $today || $late !== '', 'Say why you write it later. It stands next to the note.');
        [$me, $second, $helper] = [$this->me($request), app(SecondSignature::class), app(NoteHelper::class)];
        $needs = $second->needs($me, $this->centre($request));
        $this->must('doctor', ! $needs || $request->filled('doctor'), 'Choose the doctor who signs it too. No such question here? Then sign on the website.');
        $this->must('closed', ! $needs || ! $request->boolean('closed'), 'A doctor has to read this note, so it cannot be private.');
        $help = $request->string('help')->toString() ?: null;
        $note = $book->sign($found, $request->body(), $request->boolean('closed'), $request->boolean('open'), $day, $late, $this->keyOf($request), $country, $me, $helper->wasTaken($help, $found, $me));

        if ($note === null) {
            return;
        }

        $help === null || $helper->signed($help, $note, $found, $me);
        $needs && $second->ask($note, $request->string('doctor')->toString(), $request->string('question')->squish()->toString(), $request->boolean('urgent'), $found, $this->centre($request), $me);
    }

    protected function correctNote(NoteRequest $request, string $patient, string $note, NoteBook $book): void
    {
        $this->allow($request, Ability::WriteNotes);
        $why = $request->string('why')->squish()->toString();
        $this->must('body', $request->body() !== [], 'Write at least one part. A signed note cannot be emptied.');
        $this->must('why', $why !== '', 'Say what was wrong. It stands next to the old version.');
        $found = Patient::query()->findOrFail($patient);
        $new = $book->correct($note, $found, $request->body(), $why, $this->keyOf($request), $this->me($request));
        $new === null || app(SecondSignature::class)->again($note, $new, $found, $this->centre($request), $this->me($request));
    }

    protected function openNote(Request $request, string $patient, string $note, NoteBook $book): bool
    {
        $this->allow($request, Ability::WriteNotes);
        $open = (bool) $request->validate(['open' => ['required', 'boolean']])['open'];
        $book->open($note, Patient::query()->findOrFail($patient), $open, $this->me($request));

        return $open;
    }

    private function keyOf(Request $request): string
    {
        return $request->string('key')->toString() ?: (string) str()->uuid();
    }

    private function must(string $field, bool $fine, string $words): void
    {
        $fine || throw ValidationException::withMessages([$field => $words]);
    }
}
