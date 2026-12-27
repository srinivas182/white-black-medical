<?php

declare(strict_types=1);

namespace App\Claims;

use Illuminate\Support\Carbon;

/** Numbers and words of claims, from packages/domain/claims.json. No codes stand in it. */
final readonly class ClaimRules
{
    public int $lateMonths;

    /** Within so many days it is shown as soon too late */
    public int $soonDays;

    /** To repair what the medical aid has sent back */
    public int $fixDays;

    /** An answer of the medical aid counts for a visit within so many days after it */
    public int $checkDays;

    /** Visits of the next days whose medical aid nobody has asked */
    public int $aheadDays;

    public int $mostCodes;

    public int $weeks;

    public int $listMostRows;

    public int $listMostBytes;

    public string $codeForm;

    /** @var list<int> Minutes until the next try, one for each try */
    public array $linkMinutes;

    /** @var array{slowMs: int, days: int, log: int} */
    public array $link;

    /** @var array{waitDays: int, warnDays: list<int>, lookMinutes: int, mostSend: int, reasonDays: int, kinds: array<string, array{title: string, todo: string}>, last: array<string, array{title: string, todo: string}>} */
    public array $answers;

    /** @var array<string, array{stop: bool, who: string, title: string, todo: string}> */
    public array $problems;

    /** @var array<string, mixed> */
    private array $data;

    public function __construct(string $file)
    {
        $d = $this->data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->lateMonths, $this->soonDays, $this->fixDays, $this->checkDays, $this->aheadDays, $this->mostCodes] = [$d['lateMonths'], $d['soonDays'], $d['fixDays'], $d['checkDays'], $d['aheadDays'], $d['mostCodes']];
        $this->answers = $d['answers'];
        [$this->linkMinutes, $this->link] = [$d['link']['minutes'], $d['link']];
        [$this->weeks, $this->listMostRows, $this->listMostBytes, $this->codeForm, $this->problems] = [$d['weeks'], $d['listMostRows'], $d['listMostBytes'], "/{$d['codeForm']}/", $d['problems']];
    }

    /** @return array<string, string> checkWays, active, left, agreeWays, giveWays or closeReasons */
    public function words(string $of): array
    {
        return $this->data[$of];
    }

    /** @return array<string, list<string>> Names that a column can have */
    public function columns(): array
    {
        return $this->data['columns'];
    }

    /** The first letter says that it is an injury, or how it happened. More we do not know about a code. */
    public function is(string $kind, string $code): bool
    {
        return in_array($code[0] ?? '', $this->data[$kind], true);
    }

    /** The careful reading: the same day of the month, four months later. */
    public function until(string $day): string
    {
        return Carbon::parse($day)->addMonthsNoOverflow($this->lateMonths)->toDateString();
    }
}
