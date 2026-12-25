<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Identity\QuietSession;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Session\Store;
use Symfony\Component\HttpFoundation\Response as Answer;

/** Small things that every page with a call needs. */
trait PassesNotes
{
    /** @return array{?array<string, mixed>, int} A note for the other browser, and the last number that this one has read */
    private function note(Request $request): array
    {
        $data = $request->validate(['note' => ['nullable', 'array:kind,text,from,pair'], 'note.kind' => ['string', 'max:20'], 'note.text' => ['nullable', 'string', 'max:60000'], 'note.from' => ['string', 'max:40'], 'note.pair' => ['string', 'max:10'], 'after' => ['required', 'integer', 'min:-1']]);

        return [$data['note'] ?? null, (int) $data['after']];
    }

    /** A page that asks by itself does not count as somebody who works. */
    private function quietly(Request $request): void
    {
        if ($request->hasSession() && ($session = $request->session()) instanceof Store) {
            QuietSession::start($session);
        }
    }

    private function photo(Request $request, string $jpg): Answer
    {
        return $request->is('api/*')
            ? response()->json(['picture' => 'data:image/jpeg;base64,'.base64_encode($jpg)])->header('Cache-Control', 'no-store, private')
            : new Response($jpg, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'no-store, private', 'Content-Disposition' => 'inline; filename="photo.jpg"']);
    }
}
