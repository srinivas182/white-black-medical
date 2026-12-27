<?php

declare(strict_types=1);

namespace App\Collecting;

/** Numbers and words of packages/domain/collect.json. */
final readonly class CollectRules
{
    /** @var array<string, string> */
    public array $states;

    /** @var array<string, string> Why nobody measured */
    public array $noTemp;

    /** @var array<string, string> */
    public array $warmth;

    /** @var array<string, int> */
    private array $numbers;

    public function __construct(string $file)
    {
        /** @var array{states: array<string, string>, noTemp: array<string, string>, warmth: array<string, string>, aheadDays: int, mostHours: int, carryDays: int, carryMinutes: int, leastDegrees: int, mostDegrees: int, months: int} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->states, $this->noTemp, $this->warmth] = [$d['states'], $d['noTemp'], $d['warmth']];
        $this->numbers = array_filter($d, is_int(...));
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }

    /** Only the numbers of the centre count. Without them nobody can say too warm. */
    public static function judge(?float $degrees, ?float $low, ?float $high): string
    {
        return match (true) {
            $degrees === null => 'blind',
            $low === null || $high === null => 'free',
            $degrees > $high => 'warm',
            $degrees < $low => 'cold',
            default => 'ok',
        };
    }
}
