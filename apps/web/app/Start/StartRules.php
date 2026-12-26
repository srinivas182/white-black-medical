<?php

declare(strict_types=1);

namespace App\Start;

/** Steps, exercises and columns of an old list, from packages/domain/start.json. */
final readonly class StartRules
{
    /** @var list<array{key: string, title: string, why: string, button: string, path: string, area: string, skip: bool}> */
    public array $steps;

    public int $stuckDays;

    public int $watchDays;

    /** @var list<array{key: string, title: string, who: string, path: string, actions: list<string>}> */
    public array $tasks;

    public int $freshPerDay;

    /** @var array{mostRows: int, mostBytes: int, hoursKept: int, undoDays: int, fields: array<string, array{title: string, names: list<string>}>} */
    public array $import;

    public function __construct(string $file)
    {
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->steps = $data['steps'];
        $this->stuckDays = $data['stuckDays'];
        $this->watchDays = $data['watchDays'];
        $this->tasks = $data['practice']['tasks'];
        $this->freshPerDay = $data['practice']['freshPerDay'];
        $this->import = $data['import'];
    }
}
