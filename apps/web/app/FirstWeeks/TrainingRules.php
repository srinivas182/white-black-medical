<?php

declare(strict_types=1);

namespace App\FirstWeeks;

/**
 * Topics, answers and times from packages/domain/training.json.
 *
 * @phpstan-type Topic array{key: string, title: string, who: string, minutes: int}
 */
final readonly class TrainingRules
{
    /** @var list<Topic> */
    public array $topics;

    /** @var array<string, string> */
    public array $kinds;

    /** @var array<string, string> */
    public array $answers;

    /** @var array<string, string> */
    public array $moods;

    /** @var array<string, string> */
    public array $results;

    /** @var array<string, string> */
    public array $fixKinds;

    /** @var array<string, array{title: string, hours: ?int}> */
    public array $harms;

    /** So many days a new centre is asked how the day went. */
    public int $askDays;

    public string $askFrom;

    public int $newDays;

    public int $longest;

    public int $shownDays;

    public function __construct(string $file)
    {
        /** @var array{topics: list<Topic>, kinds: array<string, string>, answers: array<string, string>, moods: array<string, string>, results: array<string, string>, askDays: int, askFrom: string, newDays: int, longest: int, fixes: array{kinds: array<string, string>, harms: array<string, array{title: string, hours: ?int}>, shownDays: int}} $book */
        $book = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->topics, $this->kinds, $this->answers, $this->moods, $this->results] = [$book['topics'], $book['kinds'], $book['answers'], $book['moods'], $book['results']];
        [$this->askDays, $this->askFrom, $this->newDays, $this->longest] = [$book['askDays'], $book['askFrom'], $book['newDays'], $book['longest']];
        [$this->fixKinds, $this->harms, $this->shownDays] = [$book['fixes']['kinds'], $book['fixes']['harms'], $book['fixes']['shownDays']];
    }

    /** @return array<string, string> */
    public function titles(): array
    {
        return array_column($this->topics, 'title', 'key');
    }
}
