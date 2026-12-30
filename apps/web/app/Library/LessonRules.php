<?php

declare(strict_types=1);

namespace App\Library;

/** Words of packages/domain/lessons.json. */
final readonly class LessonRules
{
    /** @var array<string, array{title: string, care: bool}> */
    public array $topics;

    /** @var array<string, string> */
    public array $known;

    /** @var list<int> */
    public array $weeks;

    /** @var array<string, array{title: string, unit: string, first: ?int, path: string}> What we count in centres. Never something about care */
    public array $choices;

    public function __construct(string $file)
    {
        $all = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->topics = $all['topics'];
        $this->known = $all['known'];
        $this->weeks = $all['weeks'];
        $this->choices = $all['choices'];
    }
}
