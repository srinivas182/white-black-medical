<?php

declare(strict_types=1);

namespace App\ClaimTrial;

/**
 * Cases, made-up medical aids and reasons, from packages/domain/claim-trial.json.
 *
 * @phpstan-type OneCase array{key: string, group: string, title: string, wants: string}
 */
final readonly class TrialRules
{
    /** So many claims in a row without a difference, for each medical aid */
    public int $aim;

    public int $sideDays;

    public int $sideMost;

    /** @var list<array{scheme: string, does: string}> */
    public array $aids;

    /** @var list<OneCase> */
    public array $cases;

    /** @var array<string, string> */
    public array $groups;

    /** @var array<string, string> */
    public array $kinds;

    /** @var array<string, array{title: string, breaks: bool}> */
    public array $reasons;

    public function __construct(string $file)
    {
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->aim, $this->sideDays, $this->sideMost, $this->aids, $this->cases, $this->groups, $this->kinds, $this->reasons] = [$data['aim'], $data['sideDays'], $data['sideMost'], $data['aids'], $data['cases'], $data['groups'], $data['kinds'], $data['reasons']];
    }
}
