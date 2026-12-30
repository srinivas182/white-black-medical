<?php

declare(strict_types=1);

namespace App\Hosting;

/**
 * Which numbers HQ types, and what makes a cell full. From packages/domain/hosting.json.
 *
 * @phpstan-type OneNumber array{key: string, group: 'fixed'|'use'|'room', kind: 'money'|'number', title: string, hint: string}
 */
final readonly class HostingRules
{
    /** @var array<string, OneNumber> */
    public array $numbers;

    /** @var array<string, string> */
    public array $groups;

    /** @var array<string, array{title: string, todo: string}> */
    public array $limits;

    /** Percent of a limit from which on it is nearly reached */
    public int $full;

    public int $keepDays;

    public int $busyDays;

    public int $monthDays;

    /** A work that comes again may take this many percent of the time until it starts again */
    public int $jobShare;

    /** Work that comes again within this many minutes */
    public int $often;

    /** So many weeks before it is full the next cell has to be begun */
    public int $splitWeeks;

    /** More centres are never planned for one cell, however big its machines are */
    public int $cellMost;

    /** From so many percent of what a month may cost somebody gets a message */
    public int $costWarn;

    public int $costMonths;

    public function __construct(string $file)
    {
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->numbers = array_column($data['numbers'], null, 'key');
        [$this->groups, $this->limits, $this->full, $this->keepDays, $this->busyDays, $this->monthDays, $this->jobShare, $this->often, $this->splitWeeks, $this->costWarn, $this->costMonths, $this->cellMost] = [$data['groups'], $data['limits'], $data['full'], $data['keepDays'], $data['busyDays'], $data['monthDays'], $data['jobShare'], $data['often'], $data['splitWeeks'], $data['costWarn'], $data['costMonths'], $data['cellMost']];
    }
}
