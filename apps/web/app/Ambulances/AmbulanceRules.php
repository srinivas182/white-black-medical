<?php

declare(strict_types=1);

namespace App\Ambulances;

/** Words and limits from packages/domain/ambulances.json. The website reads the same file. */
final readonly class AmbulanceRules
{
    /** @var array<string, int> */
    private array $numbers;

    /** @var list<string> From the least to the most */
    public array $levels;

    /** @var array<string, string> */
    public array $can;

    /** @var array<string, string> */
    public array $no;

    /** @var array<string, string> */
    public array $back;

    /** @var array<string, string> */
    public array $off;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, levels: list<array{key: string}>, can: array<string, string>, no: array<string, string>, back: array<string, string>, off: array<string, string>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->levels, $this->can, $this->no, $this->back, $this->off] = [$d['rules'], array_column($d['levels'], 'key'), $d['can'], $d['no'], $d['back'], $d['off']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }

    /**
     * Can this team do it, by what the service itself has ticked? A higher level can do what a lower one does.
     *
     * @param  list<string>  $need
     * @param  list<string>  $has
     */
    public function able(string $level, array $need, string $of, array $has): bool
    {
        return array_search($of, $this->levels, true) >= array_search($level, $this->levels, true) && array_diff($need, $has) === [];
    }

    /** Kilometres in a straight line. No road and no traffic is in it. */
    public static function far(?float $lat, ?float $long, ?float $toLat, ?float $toLong): ?float
    {
        if ($lat === null || $long === null || $toLat === null || $toLong === null) {
            return null;
        }

        [$a, $b] = [deg2rad($lat), deg2rad($toLat)];
        $h = sin(($b - $a) / 2) ** 2 + cos($a) * cos($b) * sin(deg2rad($toLong - $long) / 2) ** 2;

        return round(2 * 6371 * asin(min(1, sqrt($h))), 1);
    }
}
