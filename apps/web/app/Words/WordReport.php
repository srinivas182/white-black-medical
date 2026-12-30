<?php

declare(strict_types=1);

namespace App\Words;

use App\Country\Country;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What HQ sees: which texts are missing, written or checked, place by place. */
final readonly class WordReport
{
    private const int MOST = 40;

    public function __construct(private WordRules $rules, private Languages $languages) {}

    /** @return array<string, mixed> */
    public function page(string $lang, string $place, string $state, string $find): array
    {
        isset($this->rules->languages()[$lang]) || abort(404);
        $rows = WordText::query()->where('lang', $lang)->get()->keyBy('word_id');
        $drafts = $this->rules->drafts($lang);
        /** @var array<string, array{key: string, title: string, core: bool, careful: bool, all: int, checked: int, draft: int}> $places */
        $places = array_map(fn (array $p): array => ['key' => $p['key'], 'title' => $p['title'], 'core' => $p['core'], 'careful' => $p['careful'], 'all' => 0, 'checked' => 0, 'draft' => 0], $this->rules->places());
        $lines = [];

        foreach ($this->rules->words() as $id => $word) {
            $row = $rows->get($id);
            $text = $row->text ?? $drafts[$word['en']] ?? '';
            $is = $text === '' ? 'missing' : ($row->state ?? 'draft');
            $here = $places[$word['place']];
            $places[$word['place']] = [...$here, 'all' => $here['all'] + 1, 'checked' => $here['checked'] + (int) ($is === 'checked'), 'draft' => $here['draft'] + (int) in_array($is, ['draft', 'half'], true)];

            if (($place === '' || $word['place'] === $place) && ($state === '' || $is === $state) && ($find === '' || mb_stripos($word['en'], $find) !== false || mb_stripos($text, $find) !== false)) {
                $lines[] = ['id' => $id, 'en' => $word['en'], 'place' => $this->rules->places()[$word['place']]['title'], 'careful' => $word['careful'] ?? false, 'state' => $is, 'text' => $text, 'by' => $row->by ?? '', 'second' => $row->second ?? '', 'at' => $row?->checked_at?->copy()->setTimezone(Country::zone())->format('Y-m-d'), 'version' => $row->version ?? 0, 'ours' => $row === null && $text !== ''];
            }
        }

        $sum = fn (string $what): int => (int) array_sum(array_column($places, $what));
        $core = array_filter($places, fn (array $p): bool => $p['core']);

        return [
            'lang' => $lang,
            'langs' => array_values(array_map(fn (array $l): array => ['key' => $l['key'], 'title' => $l['title']], $this->rules->languages())),
            'places' => array_values($places),
            'rows' => array_slice($lines, 0, self::MOST),
            'found' => count($lines),
            'numbers' => ['all' => $sum('all'), 'checked' => $sum('checked'), 'draft' => $sum('draft'), 'missing' => $sum('all') - $sum('checked') - $sum('draft'), 'core' => array_sum(array_column($core, 'all')) - array_sum(array_column($core, 'checked'))],
            'own' => $rows->isEmpty() && in_array($lang, array_column(AddedLanguages::all(), 'key'), true),
            'offered' => $this->languages->mayChoose($lang),
            'on' => $this->languages->isOn(),
            'test' => Languages::isTest(),
            'people' => $this->people($rows),
            'weeks' => $this->weeks($lang),
            'older' => $this->older($rows),
            'pick' => ['place' => $place, 'state' => $state, 'find' => $find],
        ];
    }

    /**
     * @param  Collection<string, WordText>  $rows
     * @return list<array{name: string, value: int}>
     */
    private function people(Collection $rows): array
    {
        $count = array_count_values($rows->flatMap(fn (WordText $r): array => array_values(array_filter([$r->by, $r->second])))->all());
        arsort($count);

        return array_map(fn (string $name, int $value): array => ['name' => $name, 'value' => $value], array_map(strval(...), array_slice(array_keys($count), 0, 6)), array_slice(array_values($count), 0, 6));
    }

    /** @return array{labels: list<string>, checked: list<int>, written: list<int>} */
    private function weeks(string $lang): array
    {
        $monday = now(Country::zone())->startOfWeek();
        $rows = DB::table('word_events')->where('lang', $lang)->where('created_at', '>=', $monday->copy()->subWeeks(7)->utc())
            ->selectRaw("to_char(date_trunc('week', created_at at time zone ?), 'YYYY-MM-DD') as week, count(*) filter (where what in ('checked', 'second')) as checked, count(*) filter (where what in ('written', 'import')) as written", [Country::zone()])
            ->groupBy('week')->get()->keyBy('week');
        $weeks = array_map(fn (int $w) => $monday->copy()->subWeeks(7 - $w), range(0, 7));
        $of = fn (string $what): array => array_map(fn ($w): int => (int) ($rows->get($w->format('Y-m-d'))->{$what} ?? 0), $weeks);

        return ['labels' => array_map(fn ($w): string => $w->format('j M'), $weeks), 'checked' => $of('checked'), 'written' => $of('written')];
    }

    /**
     * Texts whose English changed after they were written. They help the translator, and no patient sees them.
     *
     * @param  Collection<string, WordText>  $rows
     * @return list<array{en: string, text: string}>
     */
    private function older(Collection $rows): array
    {
        return array_values($rows->filter(fn (WordText $r): bool => ! isset($this->rules->words()[$r->word_id]))->sortByDesc('updated_at')->take(10)->map(fn (WordText $r): array => ['en' => $r->en, 'text' => $r->text])->all());
    }
}
