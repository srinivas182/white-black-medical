<?php

declare(strict_types=1);

namespace App\LabQuality;

/** Numbers of packages/domain/lab-quality.json. None of them is a limit for a laboratory. */
final readonly class LabQualityRules
{
    /** @var list<string> */
    public array $kinds;

    /** @var array<string, int> */
    private array $numbers;

    public function __construct(string $file)
    {
        /** @var array{kinds: list<string>, days: int, weeks: int, soonDays: int, didDays: int, methodMonths: int, mostPdfMb: int, slowFrom: int} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->kinds = $d['kinds'];
        $this->numbers = array_filter($d, is_int(...));
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
