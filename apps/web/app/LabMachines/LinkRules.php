<?php

declare(strict_types=1);

namespace App\LabMachines;

/** Words and limits for machines that send by themselves, from packages/domain/lab-machines.json. No code of a real machine stands there. */
final readonly class LinkRules
{
    /** @var array<string, string> */
    public array $ways;

    /** @var list<string> */
    public array $samplePlaces;

    /** @var array<string, string> */
    public array $columns;

    /** @var array<string, array{words: string, next: string, hard: bool}> */
    public array $reasons;

    /** @var array<string, string> */
    public array $troubles;

    public int $beatMinutes;

    public int $silentMinutes;

    public int $mostBytes;

    public int $numbersDays;

    public function __construct(string $file)
    {
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->ways = $data['ways'];
        $this->samplePlaces = $data['samplePlaces'];
        $this->columns = $data['columns'];
        $this->reasons = $data['reasons'];
        $this->troubles = $data['troubles'];
        $this->beatMinutes = $data['beatMinutes'];
        $this->silentMinutes = $data['silentMinutes'];
        $this->mostBytes = $data['mostBytes'];
        $this->numbersDays = $data['numbersDays'];
    }

    /** @param  list<string>  $reasons */
    public function isHard(array $reasons): bool
    {
        return array_filter($reasons, fn (string $r): bool => $this->reasons[$r]['hard']) !== [];
    }
}
