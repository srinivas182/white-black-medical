<?php

declare(strict_types=1);

namespace App\Notes;

/** The parts of a note, in order. Website and apps read the same file. */
final readonly class NoteRules
{
    /** The one part that is written for the patient. */
    public const string ADVICE = 'advice';

    public int $longest;

    /** @var array<string, string> */
    public array $titles;

    public function __construct(string $file)
    {
        /** @var array{longest: int, sections: array<string, array{title: string, hint: string}>} $rules */
        $rules = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->longest = $rules['longest'];
        $this->titles = array_map(fn (array $s): string => $s['title'], $rules['sections']);
    }

    /**
     * @param  array<string, string>  $body
     * @return list<array{key: string, title: string, text: string}>
     */
    public function parts(array $body): array
    {
        $parts = [];

        foreach ($this->titles as $key => $title) {
            ($body[$key] ?? '') === '' ?: $parts[] = ['key' => $key, 'title' => $title, 'text' => $body[$key]];
        }

        return $parts;
    }
}
