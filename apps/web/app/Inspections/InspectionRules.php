<?php

declare(strict_types=1);

namespace App\Inspections;

use App\Country\Country;
use Illuminate\Support\Carbon;

/** Numbers and words of packages/domain/inspect.json. */
final readonly class InspectionRules
{
    /** @var array<string, array<string, array{title: string, law: string, answerDays: ?int, shows: list<string>}>> */
    private array $offices;

    /** @var array<string, array{title: string, about: string}> */
    public array $subjects;

    /** @var array<string, string> */
    public array $parts;

    /** @var array<string, array{title: string, days: int}> */
    public array $weights;

    /** @var array<string, int> */
    private array $numbers;

    public function __construct(string $file)
    {
        /** @var array{offices: array<string, array<string, array{title: string, law: string, answerDays: ?int, shows: list<string>}>>, subjects: array<string, array{title: string, about: string}>, parts: array<string, string>, weights: array<string, array{title: string, days: int}>, openMinutes: int, tries: int, mostDays: int, periodMonths: int, periodMost: int, asksMost: int, filesMost: int, rowsMost: int, days: int, months: int} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->offices, $this->subjects, $this->parts, $this->weights] = [$d['offices'], $d['subjects'], $d['parts'], $d['weights']];
        $this->numbers = array_filter($d, is_int(...));
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }

    /** @return array<string, array{title: string, law: string, answerDays: ?int, shows: list<string>}> */
    public function offices(string $country): array
    {
        return $this->offices[$country] ?? [];
    }

    /** The last day for a written answer, in working days of the country. Null: we know no such day. */
    public function answerUntil(string $office, ?string $reportOn, string $country): ?string
    {
        $days = $this->offices($country)[$office]['answerDays'] ?? null;

        return $days === null || $reportOn === null ? null : Country::of($country)->addWorkdays(Carbon::parse($reportOn), $days)->toDateString();
    }
}
