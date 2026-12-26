<?php

declare(strict_types=1);

namespace App\Finance;

/** Words and limits of the money pages, from packages/domain/finance.json. */
final readonly class FinanceRules
{
    /** @var array<string, string> */
    public array $kinds;

    public int $mostRepeats;

    /** @var array<string, int> */
    public array $bank;

    /** @var array{shown: int, bankDays: int, fileDays: int, depositDays: int, refundDays: int, twiceDays: int, floatDays: int, exactDays: int} */
    public array $check;

    /** @var list<array{key: string, title: string, what: string}> */
    public array $checks;

    /** @var array<string, string> */
    public array $basis;

    public int $months;

    public function __construct(string $file)
    {
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->kinds = $data['costs']['kinds'];
        $this->mostRepeats = $data['costs']['mostRepeats'];
        $this->bank = $data['bank'];
        $this->check = $data['check']['limits'];
        $this->checks = $data['check']['parts'];
        $this->basis = $data['shares']['basis'];
        $this->months = $data['months'];
    }
}
