<?php

declare(strict_types=1);

namespace App\Connections;

/** What a service gives back. Each line has to say which sentences it comes from. */
final readonly class DraftedNote
{
    /**
     * @param  list<array{who: string, text: string}>  $said  Who: care, patient or other
     * @param  list<array{part: string, text: string, from: list<int>}>  $lines
     */
    public function __construct(public array $said, public array $lines) {}
}
