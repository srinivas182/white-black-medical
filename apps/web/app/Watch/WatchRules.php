<?php

declare(strict_types=1);

namespace App\Watch;

/**
 * What is looked at each minute, and who is called when, from packages/domain/watch.json.
 *
 * @phpstan-type Kind array{key: string, title: string, level: string, looks: string, todo: list<string>}
 * @phpstan-type Limit array{minutes: int, least: int, share: int}
 */
final readonly class WatchRules
{
    /** @var array<string, Kind> */
    public array $kinds;

    /** @var array{now: list<int>, day: list<int>} Minutes after the beginning */
    public array $calls;

    /** @var array{errors: Limit, slow: Limit, messages: Limit} */
    public array $limits;

    /** @var array{minutes: int, least: int, ms: int} Two bad emergency pages are enough, day and night */
    public array $board;

    public int $reachDays;

    public int $queue;

    public int $lines;

    public int $disk;

    public int $slowMs;

    public int $againMinutes;

    public int $badTimes;

    public int $goodTimes;

    public int $keepDays;

    public int $silentMinutes;

    public int $nearlyFull;

    public string $dayFrom;

    public string $dayUntil;

    public function __construct(string $file)
    {
        /** @var array{calls: array{now: list<int>, day: list<int>}, againMinutes: int, dayFrom: string, dayUntil: string, badTimes: int, goodTimes: int, keepDays: int, silentMinutes: int, nearlyFull: int, limits: array{errors: Limit, slow: array{minutes: int, least: int, share: int, ms: int}, messages: Limit, board: array{minutes: int, least: int, ms: int}, reachDays: int, queue: int, lines: int, disk: int}, kinds: list<Kind>} $book */
        $book = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $limits = $book['limits'];
        $this->kinds = array_column($book['kinds'], null, 'key');
        $this->limits = ['errors' => $limits['errors'], 'slow' => $limits['slow'], 'messages' => $limits['messages']];
        [$this->board, $this->reachDays] = [$limits['board'], $limits['reachDays']];
        [$this->queue, $this->lines, $this->disk, $this->slowMs] = [$limits['queue'], $limits['lines'], $limits['disk'], $limits['slow']['ms']];
        [$this->calls, $this->againMinutes, $this->dayFrom, $this->dayUntil] = [$book['calls'], $book['againMinutes'], $book['dayFrom'], $book['dayUntil']];
        [$this->badTimes, $this->goodTimes, $this->keepDays, $this->silentMinutes, $this->nearlyFull] = [$book['badTimes'], $book['goodTimes'], $book['keepDays'], $book['silentMinutes'], $book['nearlyFull']];
    }
}
