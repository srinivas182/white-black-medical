<?php

declare(strict_types=1);

namespace App\Connections;

/** Turns speech or short words into a draft. It gets no name, no number and no birth date from us. */
interface NoteService
{
    /**
     * @param  array<string, string>  $keys
     * @param  ?string  $sound  As the browser recorded it
     * @param  ?string  $words  What was typed. One of the two is there
     * @param  array<string, list<string>>  $prompts  Words to think of, per part of the note
     *
     * @throws SendFailed
     */
    public function draft(array $keys, ?string $sound, ?string $words, array $prompts): DraftedNote;

    /**
     * @param  array<string, string>  $keys
     *
     * @throws SendFailed
     */
    public function test(array $keys): void;
}
