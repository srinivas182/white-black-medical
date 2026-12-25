<?php

declare(strict_types=1);

namespace App\Reports;

use App\Refusal;

/** One question that is allowed. Built only from safe blocks, never from free text. */
final readonly class Question
{
    /** @param  array<string, string>  $filters  Per split */
    private function __construct(public string $measure, public string $split, public string $period, public array $filters) {}

    public const array FILTERS = ['how', 'service', 'age', 'sex', 'payer'];

    /** @param  array<string, mixed>  $said */
    public static function from(array $said, ReportRules $rules): self
    {
        [$measure, $split, $period] = [self::word($said, 'measure'), self::word($said, 'split'), self::word($said, 'period')];
        $about = $rules->measures[$measure] ?? throw new Refusal('Choose what to count.');
        in_array($split, $about['splits'], true) || throw new Refusal("{$about['title']} cannot be split like this. Choose another one.");
        $days = $rules->periods()[$period] ?? throw new Refusal('Choose which days.');
        in_array($period, $rules->splits[$split]['periods'] ?? array_keys($rules->periods()), true) || throw new Refusal('These days and this split do not fit together. Choose other days.');
        $filters = array_filter(is_array($said['filters'] ?? null) ? $said['filters'] : [], fn (mixed $v): bool => is_string($v) && $v !== '');
        ksort($filters);

        foreach ($filters as $key => $value) {
            if (! in_array($key, self::FILTERS, true) || ! in_array($key, $about['splits'], true) || $key === $split || ($key === 'service' ? ! str($value)->isUuid() : ! isset($rules->words($key)[$value]))) {
                throw new Refusal('This filter does not fit here. Take it out.');
            }
        }

        count($filters) <= 2 || throw new Refusal('Two filters are the most. With more of them the groups get too small.');
        $me = new self($measure, $split, $period, $filters);
        // Every hour somebody more would come in, and two looks would show who.
        $me->isPersonal($rules) && ! $days['done'] && throw new Refusal('Questions about who the patients are count only whole weeks and months. Choose other days.');

        return $me;
    }

    /** @param  array<string, string>  $filters */
    public function with(array $filters): self
    {
        return new self($this->measure, $this->split, $this->period, $filters);
    }

    /** About who the patients are, or about a part of them. */
    public function isPersonal(ReportRules $rules): bool
    {
        return $rules->splits[$this->split]['personal'] || $this->filters !== [];
    }

    /** Things have no patient behind them: messages, machines. */
    public function isAboutPatients(ReportRules $rules): bool
    {
        return $rules->measures[$this->measure]['unit'] !== 'things';
    }

    /** @return array{measure: string, split: string, period: string, filters: array<string, string>} */
    public function facts(): array
    {
        return ['measure' => $this->measure, 'split' => $this->split, 'period' => $this->period, 'filters' => $this->filters];
    }

    /** @param  array<string, mixed>  $said */
    private static function word(array $said, string $key): string
    {
        return is_string($said[$key] ?? null) ? $said[$key] : '';
    }
}
