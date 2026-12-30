<?php

declare(strict_types=1);

namespace App\Words;

use App\Country\Country;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Do people understand our texts? A native speaker says if a text is right. Only somebody who reads it for the first time shows if it is clear.
 * No name, no account and no answer about health stands here.
 *
 * @phpstan-import-type Word from WordRules
 */
final readonly class WordTrials
{
    public const string UPDATE = 'word-trials';

    public const array WHYS = ['word', 'long', 'wrong'];

    public const array RESULTS = ['yes', 'partly', 'no'];

    private const int ROUND = 8;

    /** One word on a button is understood by looking at the page. */
    private const int SHORT = 25;

    public function __construct(private WordRules $rules, private Languages $languages, private Updates $updates) {}

    /** It belongs to a person and not to a centre. */
    public function on(): bool
    {
        return $this->updates->out()->has(self::UPDATE) || $this->updates->rows()->get(self::UPDATE)?->state === 'done';
    }

    /** From a patient. Kept without the person, and only with the day. */
    public function doubt(string $lang, string $en, string $why): void
    {
        $id = array_find_key($this->rules->words(), fn (array $w): bool => $w['en'] === $en) ?? throw new Refusal('This text is not ours. Tell the place that wrote it.');
        DB::table('word_doubts')->insert(['lang' => $lang, 'word_id' => $id, 'mark' => self::mark($this->shown($lang, $en) ?? $en), 'why' => $why, 'day' => Country::here()->today()->toDateString()]);
    }

    /** @param  'yes'|'partly'|'no'  $result */
    public function try(string $lang, string $id, string $mark, string $person, string $result, ?string $said, string $me): void
    {
        $this->known($lang);
        $word = $this->rules->words()[$id] ?? abort(404);
        $text = $this->shown($lang, $word['en']) ?? throw new Refusal('This text is not ready to be shown to anybody.');
        hash_equals(self::mark($text), $mark) || throw new Refusal('This text has changed a moment ago. Read the new one.');
        DB::table('word_tries')->insertOrIgnore(['id' => (string) str()->uuid(), 'lang' => $lang, 'word_id' => $id, 'mark' => $mark, 'person' => $person, 'result' => $result, 'said' => $said, 'by' => $me, 'created_at' => now()]);
    }

    /** @return array<string, mixed> */
    public function page(string $lang, string $place): array
    {
        $this->known($lang);
        [$tries, $doubts] = [$this->tries($lang), $this->doubts($lang)];
        $rows = [];

        foreach ($this->rules->words() as $id => $word) {
            $text = $this->shown($lang, $word['en']);

            // A message or a text with many blanks is read with its blanks. What is not checked is shown to nobody.
            if ($text === null || ($place !== '' && $word['place'] !== $place)) {
                continue;
            }

            $t = $tries[$id][self::mark($text)] ?? ['yes' => 0, 'partly' => 0, 'no' => 0, 'said' => []];
            $d = $doubts[$id][self::mark($text)] ?? [];
            $rows[] = ['id' => $id, 'en' => $word['en'], 'text' => $text, 'mark' => self::mark($text), 'place' => $this->rules->places()[$word['place']]['title'], 'careful' => $word['careful'] ?? false, 'yes' => $t['yes'], 'partly' => $t['partly'], 'no' => $t['no'], 'said' => $t['said'], 'doubts' => $d];
        }

        $bad = array_filter($rows, fn (array $r): bool => $r['partly'] + $r['no'] > 0 || $r['doubts'] !== []);
        usort($bad, fn (array $a, array $b): int => [$b['no'] + $b['partly'] + array_sum($b['doubts']), $a['id']] <=> [$a['no'] + $a['partly'] + array_sum($a['doubts']), $b['id']]);
        $tried = fn (array $r): int => $r['yes'] + $r['partly'] + $r['no'];
        // Next to try: what somebody did not understand, then health and consent, then what was read least.
        $next = array_values(array_filter($rows, fn (array $r): bool => mb_strlen($r['text']) >= self::SHORT || $r['doubts'] !== []));
        usort($next, fn (array $a, array $b): int => [$tried($a), $b['doubts'] !== [], $b['careful'], $a['id']] <=> [$tried($b), $a['doubts'] !== [], $a['careful'], $b['id']]);
        $all = array_map($tried, $rows);

        return [
            'lang' => $lang, 'langs' => [['key' => 'en', 'title' => 'English'], ...array_values($this->rules->languages())], 'place' => $place, 'places' => array_values(array_map(fn (array $p): array => ['key' => $p['key'], 'title' => $p['title']], $this->rules->places())),
            'bad' => array_slice($bad, 0, 30), 'next' => array_slice($next, 0, self::ROUND), 'test' => Languages::isTest(), 'on' => $this->on(),
            'numbers' => ['texts' => count($rows), 'tried' => count(array_filter($all)), 'people' => DB::table('word_tries')->where('lang', $lang)->distinct()->count('person'), 'doubts' => array_sum(array_map(fn (array $r): int => array_sum($r['doubts']), $rows)), 'yes' => array_sum(array_column($rows, 'yes')), 'answers' => array_sum($all)],
        ];
    }

    /** What a person would read. Null: nothing that may be shown. */
    private function shown(string $lang, string $en): ?string
    {
        return $lang === 'en' ? $en : ($this->languages->texts($lang)[$en] ?? null);
    }

    private function known(string $lang): void
    {
        $lang === 'en' || isset($this->rules->languages()[$lang]) || abort(404);
    }

    /** @return array<string, array<array-key, array{yes: int, partly: int, no: int, said: list<string>}>> */
    private function tries(string $lang): array
    {
        $rows = DB::table('word_tries')->where('lang', $lang)->orderByDesc('created_at')->limit(20000)->get(['word_id', 'mark', 'result', 'said'])->groupBy(['word_id', 'mark']);
        $out = [];

        foreach ($rows as $id => $marks) {
            foreach ($marks as $mark => $t) {
                $n = fn (string $r): int => $t->where('result', $r)->count();
                $out[(string) $id][(string) $mark] = ['yes' => $n('yes'), 'partly' => $n('partly'), 'no' => $n('no'), 'said' => array_values($t->pluck('said')->filter()->take(5)->map(strval(...))->all())];
            }
        }

        return $out;
    }

    /** @return array<string, array<string, array<string, int>>> */
    private function doubts(string $lang): array
    {
        $out = [];
        DB::table('word_doubts')->where('lang', $lang)->groupBy('word_id', 'mark', 'why')->selectRaw('word_id, mark, why, count(*)::int as n')->get()->each(function (stdClass $d) use (&$out): void {
            $out[$d->word_id][$d->mark][$d->why] = $d->n;
        });

        return $out;
    }

    /** Another text is another thing: old answers do not count for it. */
    public static function mark(string $text): string
    {
        return substr(hash('sha256', $text), 0, 16);
    }
}
