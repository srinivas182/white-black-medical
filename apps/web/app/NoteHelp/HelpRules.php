<?php

declare(strict_types=1);

namespace App\NoteHelp;

/** Numbers and words of the help with notes, and the templates. Website and apps read the same files. */
final readonly class HelpRules
{
    /** @var array{version: int, mostMinutes: int, mostLetters: int, keepHours: int, lightPercent: int, goalOfTen: int, ways: array<string, array{title: string, note: string}>, flags: array<string, string>, left: array<string, string>} */
    public array $rules;

    /** @var array<string, array{title: string, for: list<string>, prompts: array<string, list<string>>}> */
    public array $templates;

    public function __construct(string $folder)
    {
        /** @var array{version: int, mostMinutes: int, mostLetters: int, keepHours: int, lightPercent: int, goalOfTen: int, ways: array<string, array{title: string, note: string}>, flags: array<string, string>, left: array<string, string>} $rules */
        $rules = json_decode((string) file_get_contents("{$folder}/ai-note.json"), true, flags: JSON_THROW_ON_ERROR);
        /** @var array<string, array{title: string, for: list<string>, prompts: array<string, list<string>>}> $templates */
        $templates = json_decode((string) file_get_contents("{$folder}/note-templates.json"), true, flags: JSON_THROW_ON_ERROR);
        [$this->rules, $this->templates] = [$rules, $templates];
    }
}
