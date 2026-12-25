<?php

declare(strict_types=1);

namespace App\Safety;

/** When a look at a file is unusual. Only questions: a nurse may have every reason to open the file of a colleague. */
final readonly class LookRules
{
    public function __construct(private SafetyRules $rules) {}

    /**
     * @param  array{name: string, phone: string}  $staff
     * @param  array{name: string, last: string, phone: ?string}  $patient
     * @param  list<array{name: string, phone: string}>  $others  The rest of the team
     * @param  bool  $hadReason  A visit or any work for this patient near that day
     * @return list<string>
     */
    public function reasons(array $staff, array $patient, array $others, bool $hadReason): array
    {
        $same = fn (array $who): bool => $this->plain($who['name']) === $this->plain($patient['name']) || ($patient['phone'] !== null && $who['phone'] === $patient['phone']);
        $why = [];

        if ($same($staff)) {
            $why[] = 'self';
        } elseif (array_filter($others, $same) !== []) {
            $why[] = 'colleague';
        } elseif ($this->last($staff['name']) === $this->plain($patient['last'])) {
            $why[] = 'family';
        }

        return $hadReason ? $why : [...$why, 'no_reason'];
    }

    /** @param  list<int>  $before  Files per working day before */
    public function many(int $files, array $before): bool
    {
        sort($before);
        $usual = $before === [] ? 0 : $before[intdiv(count($before), 2)];

        return $files >= max($this->rules->look('manyAtLeast'), $usual * $this->rules->look('manyTimes'));
    }

    private function last(string $name): string
    {
        $parts = explode(' ', $this->plain($name));

        return end($parts);
    }

    private function plain(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/^(dr|prof|sr|mr|mrs|ms|sister)\.?\s+/u', '', mb_strtolower(trim($name)))));
    }
}
