<?php

declare(strict_types=1);

namespace App\Staff;

/** Words and limits for people at work and for calls, from packages/domain/people-work.json. */
final readonly class PeopleWorkRules
{
    /** @var array<string, mixed> */
    public array $leave;

    /** @var list<array{key: string, title: string, months: ?int}> */
    public array $trainings;

    public int $remindDays;

    /** @var array<string, mixed> */
    public array $calls;

    public function __construct(string $file)
    {
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->leave = $data['leave'];
        $this->trainings = $data['trainings'];
        $this->remindDays = $data['remindDays'];
        $this->calls = $data['calls'];
    }
}
