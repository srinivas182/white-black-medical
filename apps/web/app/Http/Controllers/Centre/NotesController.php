<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Http\Requests\NoteRequest;
use App\Notes\NoteBook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Writes notes. The page with the story: SharedPassportController. */
final class NotesController extends CentreController
{
    use WritesNotes;

    /** Called while the person types, so nothing is lost. */
    public function draft(NoteRequest $request, string $patient, NoteBook $book): Response
    {
        $this->keepDraft($request, $patient, $book);

        return response()->noContent();
    }

    public function store(NoteRequest $request, string $patient, NoteBook $book): RedirectResponse
    {
        $this->signNote($request, $patient, $book);

        return to_route('story', $patient)->with('message', $this->done('Signed', 'With your name and the time. A signed note stays as it is.'));
    }

    public function correct(NoteRequest $request, string $patient, string $note, NoteBook $book): RedirectResponse
    {
        $this->correctNote($request, $patient, $note, $book);

        return to_route('story', $patient)->with('message', $this->done('Corrected and signed', 'The old version stays, with your reason.'));
    }

    public function open(Request $request, string $patient, string $note, NoteBook $book): RedirectResponse
    {
        return to_route('story', $patient)->with('message', $this->openNote($request, $patient, $note, $book) ? $this->done('The patient can read it', 'In the health passport, when your centre is connected there.') : $this->done('Closed for the patient', 'The part for the patient stays readable.'));
    }
}
