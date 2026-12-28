<?php

declare(strict_types=1);

namespace App\TestWords;

use App\Country\Country;
use App\ResultWatch\ResultWatchReport;
use App\Words\Languages;
use App\Words\WordRules;
use App\Words\WordText;
use Illuminate\Support\Carbon;

/** What HQ sees: how far the words about tests are, for doctors and in each language, and where patients got stuck. */
final readonly class TestWordReport
{
    private const int WEEKS = 8;

    public function __construct(private TestWordRules $rules, private TestWordDesk $desk, private WordRules $words, private ResultWatchReport $watch) {}

    /** @return array<string, mixed> */
    public function page(): array
    {
        $texts = $this->desk->all();
        $drafts = $this->rules->drafts();
        /** @var list<array{key: string, mark: string, why: string, n: int}> $stuck */
        $stuck = TestTextStuck::query()->toBase()->selectRaw('text_key as key, mark, why, count(*) as n')->groupBy('text_key', 'mark', 'why')->orderByDesc('n')->orderBy('why')->get()->map(fn (object $r): array => (array) $r)->all();
        $compare = $this->watch->compare(array_map(fn (array $t): string => $t['mark'], $texts));
        $rows = [];

        foreach ($texts as $key => $t) {
            // Only about the words that stand there now. Before that they were others.
            $here = array_filter($stuck, fn (array $r): bool => $r['key'] === $key && $r['mark'] === $t['mark']);
            $rows[] = [
                'key' => $key, 'title' => $t['title'], 'also' => $drafts[$key]['also'], 'group' => $drafts[$key]['group'], 'about' => $t['about'], 'why' => $t['why'], 'mark' => $t['mark'], 'state' => $t['state'], 'by' => $t['by'], 'number' => $t['number'], 'at' => $t['at'] === null ? null : Carbon::parse($t['at'])->setTimezone(Country::zone())->toDateString(), 'asked' => $t['asked'], 'next' => $t['next'],
                'source' => $drafts[$key]['source'], 'stuck' => array_sum(array_column($here, 'n')), 'compare' => $compare[$key] ?? null, 'stuckWhy' => (object) array_combine(array_map(fn (array $r): string => $this->rules->whys()[$r['why']] ?? $r['why'], $here), array_column($here, 'n')),
            ];
        }

        $rank = ['asked' => 0, 'wait' => 1, 'signed' => 2];
        usort($rows, fn (array $a, array $b): int => [$a['next'] === null ? $rank[$a['state']] : 0, -$a['stuck'], $a['title']] <=> [$b['next'] === null ? $rank[$b['state']] : 0, -$b['stuck'], $b['title']]);
        $count = fn (string $state): int => count(array_filter($texts, fn (array $t): bool => $t['state'] === $state));
        $signed = $count('signed');

        return [
            'rows' => $rows, 'groups' => $this->rules->groups(), 'sourceName' => $this->rules->sourceName(), 'readOn' => $this->rules->read(), 'missing' => $this->rules->missing(), 'test' => Languages::isTest(), 'most' => $this->rules->number('most'),
            'numbers' => ['all' => count($texts), 'signed' => $signed, 'wait' => $count('wait') + count(array_filter($texts, fn (array $t): bool => $t['next'] !== null && $t['next']['asked'] === '')), 'asked' => $count('asked') + count(array_filter($texts, fn (array $t): bool => ($t['next']['asked'] ?? '') !== '')), 'stuck' => array_sum(array_column($rows, 'stuck'))],
            'langs' => $this->langs(), 'weeks' => $this->weeks(), 'readers' => $this->readers(), 'enough' => $this->watch->enough(), 'choices' => array_values($this->words->languages()),
        ];
    }

    /** @return list<array{title: string, checked: int, all: int}> */
    private function langs(): array
    {
        $ids = array_column(array_filter($this->words->words(), fn (array $w): bool => $w['place'] === 'tests'), 'id');
        $done = WordText::query()->toBase()->where('state', 'checked')->whereIn('word_id', $ids)->selectRaw('lang, count(*) as n')->groupBy('lang')->pluck('n', 'lang');

        return array_values(array_map(fn (array $l): array => ['title' => $l['title'], 'checked' => (int) ($done[$l['key']] ?? 0), 'all' => count($ids)], $this->words->languages()));
    }

    /** @return array{labels: list<string>, signed: list<int>, stuck: list<int>} */
    private function weeks(): array
    {
        $from = Carbon::now(Country::zone())->startOfWeek()->subWeeks(self::WEEKS - 1);
        $per = fn ($query): array => $query->where('created_at', '>=', $from->copy()->utc())->selectRaw("to_char(date_trunc('week', created_at at time zone ?), 'YYYY-MM-DD') as week, count(*) as n", [Country::zone()])->groupByRaw('1')->pluck('n', 'week')->all();
        $signed = $per(TestTextRead::query()->toBase()->where('answer', 'yes'));
        $stuck = $per(TestTextStuck::query()->toBase());
        $weeks = array_map(fn (int $i): Carbon => $from->copy()->addWeeks($i), range(0, self::WEEKS - 1));

        return ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'signed' => array_map(fn (Carbon $w): int => (int) ($signed[$w->toDateString()] ?? 0), $weeks), 'stuck' => array_map(fn (Carbon $w): int => (int) ($stuck[$w->toDateString()] ?? 0), $weeks)];
    }

    /** @return list<array<string, mixed>> */
    private function readers(): array
    {
        $today = Country::here()->today()->toDateString();
        $said = TestTextRead::query()->toBase()->whereNotNull('reader_id')->selectRaw('reader_id, count(*) as n')->groupBy('reader_id')->pluck('n', 'reader_id');

        return array_values(WordReader::query()->orderByDesc('created_at')->orderByDesc('id')->limit(20)->get()->map(fn (WordReader $r): array => [
            'id' => $r->id, 'kind' => $r->kind, 'name' => $r->name, 'number' => (string) $r->number, 'lang' => $r->lang === null ? '' : ($this->words->languages()[$r->lang]['title'] ?? $r->lang), 'until' => $r->until, 'open' => $r->stopped_at === null && $r->until >= $today,
            'last' => $r->last_at?->copy()->setTimezone(Country::zone())->format('Y-m-d H:i'),
            'read' => $r->kind === 'doctor' ? (int) ($said[$r->id] ?? 0) : WordText::query()->where('lang', $r->lang)->where(fn ($q) => $q->where('by', $r->name)->orWhere('second', $r->name))->count(),
        ])->all());
    }
}
