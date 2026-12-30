<?php

declare(strict_types=1);

namespace App\FirstHour;

/** Words and limits from packages/domain/first-hour.json. No minutes for care stand there. */
final readonly class HourRules
{
    /** @var array<string, int> */
    private array $numbers;

    /** @var array<string, string> */
    public array $ways;

    /** @var array<string, string> */
    public array $kinds;

    /** @var array<string, string> */
    public array $ends;

    /** @var list<string> Names of colours that a hospital can choose. Which one is more urgent, the hospital says */
    public array $colours;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, ways: array<string, string>, kinds: array<string, string>, ends: array<string, string>, colours: list<string>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->ways, $this->kinds, $this->ends, $this->colours] = [$d['rules'], $d['ways'], $d['kinds'], $d['ends'], $d['colours']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
