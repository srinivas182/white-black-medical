<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Centre\CentreController as InsideCentre;
use App\Http\Controllers\Centre\WritesNotes;
use App\Http\Requests\NoteRequest;
use App\Notes\NoteBook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Notes in the care app. The app loads the story again after each step. */
final class NotesController extends InsideCentre
{
    use WritesNotes;

    public function draft(NoteRequest $request, string $centre, string $patient, NoteBook $book): JsonResponse
    {
        $this->keepDraft($request, $patient, $book);

        return response()->json(['ok' => true]);
    }

    public function store(NoteRequest $request, string $centre, string $patient, NoteBook $book): JsonResponse
    {
        $this->signNote($request, $patient, $book);

        return response()->json(['ok' => true], 201);
    }

    public function correct(NoteRequest $request, string $centre, string $patient, string $note, NoteBook $book): JsonResponse
    {
        $this->correctNote($request, $patient, $note, $book);

        return response()->json(['ok' => true]);
    }

    public function open(Request $request, string $centre, string $patient, string $note, NoteBook $book): JsonResponse
    {
        return response()->json(['open' => $this->openNote($request, $patient, $note, $book)]);
    }
}
