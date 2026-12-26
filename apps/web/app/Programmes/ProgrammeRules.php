<?php

declare(strict_types=1);

namespace App\Programmes;

use Illuminate\Support\Carbon;

/**
 * The programmes, from packages/domain/programmes.json. Every day and limit in it comes from a public paper that is named there.
 *
 * @phpstan-type Age array{int, string}
 * @phpstan-type Step array{key: string, title: string, mine: string, at: Age, early: int, late: int, doses?: list<string>}
 * @phpstan-type Task array{key: string, title: string, mine: string, months: list<int>, first: int}
 * @phpstan-type Kind array{key: string, title: string, area: string, mine: string, base: string, remind: bool, app: bool, about: string, sources: list<array{title: string, url: string}>, steps?: list<Step>, tasks?: list<Task>}
 * @phpstan-type Dose array{title: string, from?: Age, until?: Age, after?: string, gap?: int, alone?: bool}
 */
final readonly class ProgrammeRules
{
    /** @var array<string, mixed> */
    private array $data;

    /** @var array<string, Kind> */
    public array $kinds;

    /** @var array<string, Dose> */
    public array $doses;

    public function __construct(string $file)
    {
        $this->data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->kinds = array_column($this->data['kinds'], null, 'key');
        $this->doses = $this->data['doses'];
    }

    public function number(string $key): int
    {
        return (int) $this->data[$key];
    }

    public function version(): string
    {
        return (string) $this->data['version'];
    }

    /** @return ?array{by: string, on: string} Who read it and said yes. Null: a draft, never for real patients */
    public function approved(): ?array
    {
        return $this->data['approved'];
    }

    /** @return array{early: int, late: int} */
    public function regular(): array
    {
        return $this->data['regular'];
    }

    /** @return array<string, string> */
    public function whys(): array
    {
        return $this->data['why'];
    }

    /** @return list<string> Reasons after which the vaccine is still needed */
    public function comesBack(): array
    {
        return $this->data['comesBack'];
    }

    /** @return array<string, string> */
    public function calls(): array
    {
        return $this->data['calls'];
    }

    /** @return array<string, array{title: string, for: list<string>, quiet?: bool}> The reasons that fit this programme */
    public function stops(string $kind): array
    {
        return array_filter($this->data['stop'], fn (array $s): bool => $s['for'] === [] || in_array($kind, $s['for'], true));
    }

    /** @return array{title: string, mine: string, doses?: list<string>, ...} */
    public function step(string $kind, string $name): array
    {
        $about = $this->kinds[$kind];

        // A step that a later version took out keeps its line.
        return array_find([...($about['steps'] ?? []), ...($about['tasks'] ?? [])], fn (array $s): bool => $s['key'] === $name) ?? ['title' => 'An older step', 'mine' => 'A visit'];
    }

    /** @param  Age  $age */
    public static function day(string $base, array $age): string
    {
        $day = Carbon::parse($base);

        // A child of 31 August is six months old on 28 February, not on 3 March.
        return ($age[1] === 'months' ? $day->addMonthsNoOverflow($age[0]) : $day->addDays($age[0] * ($age[1] === 'weeks' ? 7 : 1)))->toDateString();
    }

    /**
     * What the schedule says about one vaccine on one day. Empty: it fits.
     *
     * @param  array<string, string>  $given  Day of each dose that this child has had
     * @return array{stop: ?string, ask: ?string} Stop: never. Ask: only with a reason of the nurse
     */
    public function fits(string $dose, string $birth, string $on, array $given): array
    {
        $d = $this->doses[$dose];
        $day = fn (string $iso): string => Carbon::parse($iso)->format('j F Y');

        if (isset($d['until']) && $on >= $until = self::day($birth, $d['until'])) {
            return ['stop' => "{$d['title']} is not given any more after ".$day($until).'. The child is too old for it.', 'ask' => null];
        }

        $alone = self::day($birth, $this->data['aloneUntil']);

        if ($on < $alone) {
            foreach ($given as $other => $when) {
                if ($when === $on && $other !== $dose && (($d['alone'] ?? false) || ($this->doses[$other]['alone'] ?? false))) {
                    return ['stop' => 'Measles and rubella goes alone until the child is 9 months old. Give it now, and the others a month later.', 'ask' => null];
                }
            }
        }

        $first = isset($d['from']) ? self::day($birth, $d['from']) : $birth;

        if (isset($d['after'], $d['gap'], $given[$d['after']])) {
            $first = max($first, self::day($given[$d['after']], [$d['gap'], 'days']));
        }

        return ['stop' => null, 'ask' => $on < $first ? "{$d['title']} is too early. The first day is ".$day($first).'.' : null];
    }
}
