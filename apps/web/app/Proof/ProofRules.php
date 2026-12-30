<?php

declare(strict_types=1);

namespace App\Proof;

/** Numbers and words of packages/domain/proof.json. */
final readonly class ProofRules
{
    /** @var array<string, array{title: string, who: string, health: bool, stay?: bool}> */
    public array $papers;

    /** @var list<array{key: string, country: ?string, title: string, words: string, not: string}> */
    public array $letter;

    /** @var array<string, array{name: string, words: string}> By country: who looks when the medical aid says no again */
    public array $council;

    /** @var list<int> */
    public array $doorDays;

    /** @var list<string> */
    public array $noWhys;

    /** @var array<string, string> */
    public array $giveWays;

    /** @var array<string, int> */
    private array $numbers;

    public function __construct(string $file)
    {
        /** @var array{papers: array<string, array{title: string, who: string, health: bool, stay?: bool}>, letter: list<array{key: string, country: ?string, title: string, words: string, not: string}>, council: array<string, array{name: string, words: string}>, doorDays: list<int>, noWhys: array<string, string>, giveWays: array<string, string>, askDays: int, answerDays: int, firstDays: int, openMinutes: int, tries: int, questionsMost: int, mostDoors: int, weeks: int, days: int} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->papers, $this->letter, $this->council, $this->doorDays, $this->noWhys, $this->giveWays] = [$d['papers'], $d['letter'], $d['council'], $d['doorDays'], array_keys($d['noWhys']), $d['giveWays']];
        $this->numbers = array_filter($d, is_int(...));
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }

    /** Papers of a whole stay in hospital. An ordinary claim does not have them. */
    public function isOfStay(string $kind): bool
    {
        return $this->papers[$kind]['stay'] ?? false;
    }

    /** @return list<string> What can be chosen for one claim */
    public function kinds(bool $stay): array
    {
        return array_values(array_filter(array_keys($this->papers), fn (string $k): bool => $stay || ! $this->isOfStay($k)));
    }

    public function isHealth(string $kind): bool
    {
        return $this->papers[$kind]['health'];
    }
}
