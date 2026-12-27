<?php

declare(strict_types=1);

namespace App\Repeats;

/** Numbers and words of packages/domain/repeat.json. */
final readonly class RepeatRules
{
    /** @var array<string, string> */
    public array $answers;

    /** @var array<string, string> */
    public array $parcels;

    /** @var array<string, string> Why it could not be handed over */
    public array $misses;

    /** @var array<string, string> */
    public array $bringers;

    /** @var array<string, int> */
    private array $numbers;

    public function __construct(string $file)
    {
        /** @var array{answers: array<string, string>, parcels: array<string, string>, misses: array<string, string>, bringers: array<string, string>, answerDays: int} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->answers, $this->parcels, $this->misses, $this->bringers] = [$d['answers'], $d['parcels'], $d['misses'], $d['bringers']];
        $this->numbers = array_filter($d, is_int(...));
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
