<?php

declare(strict_types=1);

namespace App\Agents;

/** From packages/domain/agents.json, the same for the pages and the program. */
final readonly class AgentRules
{
    public int $open;

    public int $most;

    public int $bankDays;

    public int $rememberDays;

    /** @var list<string> */
    public array $ways;

    /** @var array{percents: list<float|int>, months: int, words: string} */
    private array $start;

    public function __construct()
    {
        /** @var array{levelsOpen: int, levelsMost: int, bankWaitDays: int, rememberDays: int, ways: list<string>, start: array{percents: list<float|int>, months: int, words: string}} $book */
        $book = json_decode((string) file_get_contents(base_path('../../packages/domain/agents.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->start = $book['start'];
        [$this->open, $this->most, $this->bankDays, $this->rememberDays, $this->ways] = [$book['levelsOpen'], $book['levelsMost'], $book['bankWaitDays'], $book['rememberDays'], $book['ways']];
    }

    /** Counts as long as HQ has not agreed on a plan of its own. */
    public function first(): AgentPlan
    {
        return new AgentPlan([...$this->start, 'from_month' => '2027-01-01', 'made_by' => 'Start']);
    }
}
