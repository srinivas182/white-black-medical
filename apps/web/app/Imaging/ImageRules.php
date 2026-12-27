<?php

declare(strict_types=1);

namespace App\Imaging;

/**
 * Kinds of machines, questions and numbers from packages/domain/imaging.json.
 *
 * @phpstan-type Kind array{title: string, radiation: bool, magnet: bool, dose: list<string>, main: ?string}
 * @phpstan-type Question array{key: string, when: string, ask: string, stops: bool, todo: string}
 */
final readonly class ImageRules
{
    /** @var array<string, Kind> */
    public array $kinds;

    /** @var array<string, int> To mGy·cm² */
    public array $units;

    /** @var list<Question> */
    public array $questions;

    /** @var array<string, string> */
    public array $repeats;

    /** @var array<string, string> */
    public array $ways;

    /** @var array{heldMinutes: int, lateHours: int, lateUrgentHours: int, weeks: int, bringDays: int, mostCompared: int, readOn: array<string, array{title: string, words: string}>} */
    public array $report;

    public string $version;

    public int $pregnantFrom;

    public int $pregnantTo;

    public int $checkMinutes;

    public int $lateMinutes;

    public int $repeatDays;

    public int $oddTimes;

    public int $middleOf;

    public int $mostFiles;

    public function __construct(string $file)
    {
        /** @var array{report: array{heldMinutes: int, lateHours: int, lateUrgentHours: int, weeks: int, bringDays: int, mostCompared: int, readOn: array<string, array{title: string, words: string}>}, kinds: array<string, Kind>, units: array<string, int>, questions: list<Question>, repeats: array<string, string>, ways: array<string, string>, version: string, pregnantFrom: int, pregnantTo: int, checkMinutes: int, lateMinutes: int, repeatDays: int, oddTimes: int, middleOf: int, mostFiles: int} $book */
        $book = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->report = $book['report'];
        [$this->kinds, $this->units, $this->questions, $this->repeats, $this->ways, $this->version] = [$book['kinds'], $book['units'], $book['questions'], $book['repeats'], $book['ways'], $book['version']];
        [$this->pregnantFrom, $this->pregnantTo, $this->checkMinutes, $this->lateMinutes, $this->repeatDays, $this->oddTimes, $this->middleOf, $this->mostFiles] = [$book['pregnantFrom'], $book['pregnantTo'], $book['checkMinutes'], $book['lateMinutes'], $book['repeatDays'], $book['oddTimes'], $book['middleOf'], $book['mostFiles']];
    }

    /**
     * What has to be asked before this picture.
     *
     * @param  int  $age  Full years
     * @param  list<string>  $more  Questions of the centre
     * @return list<Question>
     */
    public function asks(string $kind, bool $womb, string $sex, int $age, array $more): array
    {
        $k = $this->kinds[$kind];
        // Unborn children: a beam near the womb, or a magnet. "Other" is asked too, only a file that says male is not.
        $child = $sex !== 'male' && $age >= $this->pregnantFrom && $age <= $this->pregnantTo && (($k['radiation'] && $womb) || $k['magnet']);
        $own = array_filter($this->questions, fn (array $q): bool => match ($q['when']) {
            'womb' => $child, 'radiation' => $k['radiation'], 'magnet' => $k['magnet'], default => true
        });

        return [...array_values($own), ...array_map(fn (string $ask, int $i): array => ['key' => "own{$i}", 'when' => 'own', 'ask' => $ask, 'stops' => true, 'todo' => 'This centre wants a doctor to decide.'], $more, array_keys($more))];
    }

    /**
     * The value in the middle: half are smaller.
     *
     * @param  list<float>  $values
     */
    public static function middle(array $values): ?float
    {
        sort($values);
        $n = count($values);

        return $n === 0 ? null : ($n % 2 === 1 ? $values[intdiv($n, 2)] : ($values[$n / 2 - 1] + $values[$n / 2]) / 2);
    }
}
