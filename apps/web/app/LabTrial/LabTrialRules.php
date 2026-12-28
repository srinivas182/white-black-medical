<?php

declare(strict_types=1);

namespace App\LabTrial;

/** Days, columns and reasons, from packages/domain/lab-trial.json. No allowed difference stands there: the laboratory types it. */
final readonly class LabTrialRules
{
    public int $days;

    public int $mostBytes;

    public int $mostLines;

    public int $mostRows;

    /** @var array<string, array{title: string, names: list<string>}> */
    public array $columns;

    /** @var array<string, array{title: string, breaks: bool, for: list<string>}> */
    public array $reasons;

    public function __construct(string $file)
    {
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->days, $this->mostBytes, $this->mostLines, $this->mostRows, $this->columns, $this->reasons] = [$data['days'], $data['mostBytes'], $data['mostLines'], $data['mostRows'], $data['columns'], $data['reasons']];
    }

    /** Which reasons fit a row. "within" is here because a flag can differ although the numbers are close. */
    public function fits(string $reason, string $state): bool
    {
        return in_array(in_array($state, ['ours', 'theirs'], true) ? $state : 'differs', $this->reasons[$reason]['for'] ?? [], true);
    }
}
