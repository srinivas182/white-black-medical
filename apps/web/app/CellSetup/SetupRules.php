<?php

declare(strict_types=1);

namespace App\CellSetup;

/**
 * The steps to a new cell, from packages/domain/cell-setup.json.
 *
 * @phpstan-type SetupStep array{key: string, who: 'person'|'program', title: string, todo: string}
 */
final readonly class SetupRules
{
    /** @var array<string, SetupStep> */
    public array $steps;

    /** @var list<string> Tables that may hold a row in a cell where nobody works yet */
    public array $fresh;

    /** From so many percent on a person has to say that a new centre still comes in */
    public int $nearly;

    public int $keepRuns;

    public function __construct(string $file)
    {
        /** @var array{steps: list<SetupStep>, fresh: list<string>, nearly: int, keepRuns: int} $data */
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->steps = array_column($data['steps'], null, 'key');
        [$this->fresh, $this->nearly, $this->keepRuns] = [$data['fresh'], $data['nearly'], $data['keepRuns']];
    }
}
