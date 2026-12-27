<?php

declare(strict_types=1);

namespace App\Exchange;

use Illuminate\Support\Carbon;

/** What another system may read, and what stays here. From packages/domain/exchange.json. */
final readonly class ExchangeRules
{
    /** Which form of the standard belongs to which kind. */
    public const array TYPES = ['Patient' => [], 'Observation' => ['measured', 'results'], 'AllergyIntolerance' => ['allergies'], 'Condition' => ['conditions'], 'MedicationRequest' => ['medicines'], 'DiagnosticReport' => ['results']];

    /** @var array<string, array{own: bool}> own: needs a tick of its own, because it tells more */
    public array $kinds;

    /** @var array<string, int> */
    private array $numbers;

    /** @var array{words: list<string>, starts: list<string>} */
    private array $held;

    public function __construct(string $file)
    {
        /** @var array{kinds: array<string, array{own: bool}>, held: array{words: list<string>, starts: list<string>}, tokenMinutes: int, page: int, mostRecords: int, mostMonths: int, slowMs: int, soonDays: int, days: int, youngFrom: int, adultFrom: int} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->kinds, $this->held] = [$d['kinds'], $d['held']];
        $this->numbers = array_filter($d, is_int(...));
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }

    /**
     * Words about HIV, the mind, abuse, birth and addiction. Such a line stays here, and nobody outside hears that something stayed.
     * A list of words can miss something: that is why medicines and illnesses also need a yes of their own.
     */
    public function staysHere(string $words): bool
    {
        $found = preg_split('/[^\p{L}\p{N}-]+/u', mb_strtolower($words), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($found as $word) {
            foreach ([$word, ...explode('-', $word)] as $part) {
                if (in_array($part, $this->held['words'], true) || array_filter($this->held['starts'], fn (string $s): bool => str_starts_with($part, $s)) !== []) {
                    return true;
                }
            }
        }

        return false;
    }

    /** From 12 to 17 nobody outside reads anything: a parent cannot say yes for them, and who can is a question for a lawyer. */
    public function tooYoung(string $birthDate): bool
    {
        $age = Carbon::parse($birthDate)->age;

        return $age >= $this->number('youngFrom') && $age < $this->number('adultFrom');
    }
}
