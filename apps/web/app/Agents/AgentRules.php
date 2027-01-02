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

    public function __construct()
    {
        /** @var array{levelsOpen: int, levelsMost: int, bankWaitDays: int, rememberDays: int, ways: list<string>} $book */
        $book = json_decode((string) file_get_contents(base_path('../../packages/domain/agents.json')), true, flags: JSON_THROW_ON_ERROR);
        [$this->open, $this->most, $this->bankDays, $this->rememberDays, $this->ways] = [$book['levelsOpen'], $book['levelsMost'], $book['bankWaitDays'], $book['rememberDays'], $book['ways']];
    }
}
