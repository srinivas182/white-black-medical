<?php

declare(strict_types=1);

namespace App\HospitalReports;

/** From packages/domain/hospital-reports.json. No goal and no medical limit stands there. */
final readonly class HospitalLimits
{
    public int $older;

    public float $chance;

    public int $nightHours;

    public int $longestMinutes;

    public function __construct(string $file)
    {
        /** @var array{older: int, chance: float, nightHours: int, longestMinutes: int} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->older, $this->chance, $this->nightHours, $this->longestMinutes] = [$d['older'], (float) $d['chance'], $d['nightHours'], $d['longestMinutes']];
    }
}
