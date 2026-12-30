<?php

declare(strict_types=1);

namespace App\CountryCell;

use App\Activity\ActivityLog;
use App\Country\Country;
use App\Country\CountryKit;
use App\Country\CountryLine;
use App\Country\TaxRates;
use App\Identity\HqMember;
use App\LocalLab\CountryTest;
use App\LocalLab\TestNames;
use App\LocalMoney\CountryWay;
use App\LocalRules\CountryForm;
use App\Refusal;
use App\Watch\Cell;
use App\Watch\CellTalk;
use App\Watch\Eyes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use stdClass;

/**
 * Each cell has its own database, so what two people wrote about a country in one cell is missing in the next one.
 * Here a cell asks another one for it. Only checked things travel, without a name of a person. In the new cell two people look again:
 * one brings it, another one compares and says yes. What is there already is never changed.
 *
 * @phpstan-type Item array<string, mixed>
 * @phpstan-type Body array{lines: list<Item>, days: list<Item>, taxes: list<Item>, papers: list<Item>, ways: list<Item>, tests: list<Item>, rule: list<Item>}
 */
final readonly class CountryPack
{
    /** What makes two things the same thing. */
    private const array KEYS = ['lines' => 'item', 'days' => 'day', 'taxes' => 'from', 'papers' => 'title', 'ways' => 'title', 'tests' => 'title', 'rule' => 'flow'];

    public function __construct(private CountryKit $kit, private CellRules $rules, private CellTalk $talk, private TaxRates $tax, private ActivityLog $log) {}

    /** @return Body Everything of a country that counts here */
    public function collect(string $code): array
    {
        $two = fn (string $table): Collection => DB::table($table)->where('country', $code)->whereNotNull('checked_at')->whereNull('off_at')->get();
        $points = isset($this->kit->names()[$code]) ? $this->kit->page($code)['points'] : [];

        return [
            'lines' => array_values(array_map(fn (array $p): array => ['item' => $p['key'], 'words' => $p['words'], 'built' => $p['built'], 'source' => $p['last']['source'], 'on' => $p['last']['on']], array_filter($points, fn (array $p): bool => $p['state'] === 'checked'))),
            'days' => array_values($two('extra_free_days')->where('day', '>=', now()->toDateString())->sortBy('day')->map(fn (stdClass $d): array => ['day' => $d->day, 'title' => $d->title, 'source' => $d->source])->all()),
            'taxes' => array_values($two('tax_changes')->sortBy('from_day')->map(fn (stdClass $t): array => ['from' => $t->from_day, 'rate' => (int) $t->basis_points, 'source' => $t->source])->all()),
            'papers' => array_values(CountryForm::inUse($code)->get()->map(fn (CountryForm $f): array => ['title' => $f->title, 'who' => $f->who, 'source' => $f->source, 'fields' => $f->fields, 'is' => (string) $f->expert_is, 'on' => (string) $f->read_on])->all()),
            'ways' => array_values(CountryWay::inUse($code)->get()->map(fn (CountryWay $w): array => ['title' => $w->title, 'number_name' => $w->number_name, 'number_hint' => $w->number_hint, 'code_name' => $w->code_name, 'source' => $w->source, 'is' => (string) $w->expert_is, 'on' => (string) $w->read_on])->all()),
            'tests' => array_values(CountryTest::inUse($code)->get()->map(fn (CountryTest $t): array => ['title' => $t->title, 'names' => $t->names, 'source' => $t->source, 'is' => (string) $t->expert_is, 'on' => (string) $t->read_on])->all()),
            'rule' => array_values($two('data_places')->where('flow', 'rule')->map(fn (stdClass $r): array => ['flow' => 'rule', 'answer' => $r->answer, 'words' => $r->words, 'source' => $r->source])->all()),
        ];
    }

    /** Two cells with the same mark know the same about their country. */
    public function mark(string $code): string
    {
        return substr(hash('sha256', json_encode(array_map(fn (string $kind, array $rows): array => array_map(fn (array $r): array => $this->plain($kind, $r), $rows), array_keys($all = $this->collect($code)), $all), JSON_THROW_ON_ERROR)), 0, 12);
    }

    /** @return ?array<string, mixed> What waits here for a second person */
    public function waits(string $code, HqMember $me): ?array
    {
        $p = DB::table('country_packs')->where('country', $code)->whereNull('checked_at')->whereNull('off_at')->first();

        return $p === null ? null : ['id' => $p->id, 'cell' => $p->cell, 'by' => $p->by, 'mine' => $p->made_by === $me->id, 'kinds' => $this->compare($code, $this->body($p))];
    }

    /** @return ?array{cell: string, by: string, checked: string, on: string, taken: int} */
    public function last(string $code): ?array
    {
        $p = DB::table('country_packs')->where('country', $code)->whereNotNull('checked_at')->orderByDesc('checked_at')->first();

        return $p === null ? null : ['cell' => $p->cell, 'by' => $p->by, 'checked' => $p->checked_by, 'on' => substr((string) $p->checked_at, 0, 10), 'taken' => (int) $p->taken];
    }

    /** One person brings it. Nothing of it counts yet. */
    public function fetch(string $code, string $cell, HqMember $me): void
    {
        $code === Country::here()->code || throw new Refusal('This cell only takes over what belongs to its own country.');
        $from = Cell::query()->findOrFail($cell);
        $said = $this->talk->country($from, $code) ?? throw new Refusal("{$from->title} does not answer, or runs an older program. Try it in a few minutes.");
        $body = $this->clean($said);
        array_filter($body) === [] && throw new Refusal("{$from->title} has nothing that two people have checked.");
        $this->isNew($code, $body) === 0 && throw new Refusal('There is nothing new. This cell knows all of it, or has its own version.');
        DB::transaction(function () use ($code, $cell, $body, $me): void {
            $this->oneAtATime($code);
            DB::table('country_packs')->where('country', $code)->whereNull('checked_at')->whereNull('off_at')->exists() && throw new Refusal('Something waits here already. Finish that first.');
            DB::table('country_packs')->insert(['id' => (string) str()->uuid(), 'country' => $code, 'cell' => $cell, 'body' => json_encode($body, JSON_THROW_ON_ERROR), 'made_by' => $me->id, 'by' => $me->name, 'created_at' => now()]);
            $this->log->hq($me, 'country.pack', ['country' => $code, 'cell' => $cell]);
        });
    }

    /** Another person has compared. Only what is missing here comes in. */
    public function take(string $code, string $id, HqMember $me): int
    {
        return DB::transaction(function () use ($code, $id, $me): int {
            $this->oneAtATime($code);
            $p = $this->open($code, $id);
            $p->made_by !== $me->id || throw new Refusal('You have brought it. Another person has to compare it.');
            $body = $this->body($p);
            $by = HqMember::query()->whereKey($p->made_by)->first();
            $two = ['made_by' => $p->made_by, 'by' => $p->by, 'created_at' => now(), 'checked_id' => $me->id, 'checked_by' => $me->name, 'checked_at' => now()];
            $n = 0;

            foreach ($this->compare($code, $body) as $kind) {
                foreach ($kind['rows'] as $i => $row) {
                    if ($row['state'] === 'new') {
                        $this->put($code, $kind['key'], $body[$kind['key']][$i], $two, "Cell {$p->cell}", $by);
                        $n++;
                    }
                }
            }

            DB::table('country_packs')->where('id', $id)->update(['checked_id' => $me->id, 'checked_by' => $me->name, 'checked_at' => now(), 'taken' => $n]);
            $this->tax->forget();
            Cache::forget('cell:slow');
            $this->log->hq($me, 'country.pack-taken', ['country' => $code, 'cell' => $p->cell]);

            return $n;
        });
    }

    public function off(string $code, string $id, HqMember $me): void
    {
        DB::transaction(function () use ($code, $id, $me): void {
            $this->oneAtATime($code);
            DB::table('country_packs')->where('id', $this->open($code, $id)->id)->update(['off_at' => now(), 'off_by' => $me->name]);
            $this->log->hq($me, 'country.pack-off', ['country' => $code]);
        });
    }

    /**
     * new: missing here, and comes in. same: here already. other: here with other words, stays as it is. late: cannot begin any more. update: the program here says something else.
     *
     * @param  Body  $body
     * @return list<array{key: string, title: string, rows: list<array{title: string, more: string, state: string}>}>
     */
    private function compare(string $code, array $body): array
    {
        $here = $this->collect($code);
        $points = array_column($this->kit->page($code)['points'], null, 'key');
        $busy = Eyes::used() > 0;
        $today = Country::here()->today()->toDateString();
        // Also names that still wait here: one name may mean only one test.
        $names = TestNames::used($code);
        $out = [];

        foreach ($this->rules->kinds as $kind => $title) {
            $known = array_column($here[$kind], null, self::KEYS[$kind]);
            $rows = array_map(function (array $r) use ($kind, $known, $points, $busy, $today, &$names): array {
                $key = (string) $r[self::KEYS[$kind]];
                $own = $known[$key] ?? null;
                $state = match (true) {
                    $own !== null => $this->plain($kind, $own) === $this->plain($kind, $r) ? 'same' : 'other',
                    // What the program says itself can only be checked when it says the same.
                    $kind === 'tests' && array_intersect($names, array_map(TestNames::plain(...), [$r['title'], ...$r['names']])) !== [] => 'other',
                    $kind === 'lines' && ($points[$key]['built'] ?? false) => $points[$key]['words'] === $r['words'] ? 'new' : 'update',
                    $kind === 'lines' && ! isset($points[$key]) => 'update',
                    $kind === 'lines' && $points[$key]['words'] !== '' && $points[$key]['words'] !== $r['words'] => 'other',
                    // In an empty cell no bill was written with the old tax.
                    $kind === 'taxes' && $busy && $r['from'] <= $today => 'late',
                    default => 'new',
                };

                $kind === 'tests' && $state === 'new' && array_push($names, ...array_map(TestNames::plain(...), [$r['title'], ...$r['names']]));

                return ['title' => match ($kind) {
                    'lines' => $points[$key]['title'] ?? $key, 'taxes' => ($r['rate'] / 100).'% from '.$key, 'days' => "{$key}: {$r['title']}", 'rule' => $this->rules->rules[$r['answer']], default => $key
                }, 'more' => mb_substr(match ($kind) {
                    'lines', 'rule' => "{$r['words']}. {$r['source']}", 'tests' => implode(', ', $r['names']).". {$r['source']}", default => (string) $r['source']
                }, 0, 400), 'state' => $state];
            }, $body[$kind]);
            $out[] = ['key' => $kind, 'title' => $title, 'rows' => $rows];
        }

        return $out;
    }

    /** @param  Body  $body */
    private function isNew(string $code, array $body): int
    {
        return array_sum(array_map(fn (array $k): int => count(array_filter($k['rows'], fn (array $r): bool => $r['state'] === 'new')), $this->compare($code, $body)));
    }

    /**
     * Only what somebody reads. Who has read it in the other cell, and when, does not make it another thing.
     *
     * @param  Item  $r
     * @return Item
     */
    private function plain(string $kind, array $r): array
    {
        $r = array_diff_key($r, array_flip(['on', 'is', 'source', 'built']));
        // The database gives the parts of a question back in its own order.
        $kind === 'papers' && $r['fields'] = array_map(function (array $f): array {
            ksort($f);

            return $f;
        }, $r['fields']);
        ksort($r);

        return $r;
    }

    /**
     * @param  Item  $r
     * @param  array<string, mixed>  $two
     */
    private function put(string $code, string $kind, array $r, array $two, string $from, ?HqMember $by): void
    {
        $new = ['id' => (string) str()->uuid(), 'country' => $code, ...$two];
        $read = ['expert' => $from, 'expert_is' => $r['is'] ?? '', 'read_on' => $r['on'] ?? null];

        if ($kind === 'lines') {
            $line = ['country' => $code, 'item' => $r['item'], 'mark' => CountryKit::mark((string) $r['words']), 'source' => $r['source']];
            $r['built'] || CountryLine::create([...$line, 'kind' => 'said', 'words' => $r['words'], 'person' => '', 'by' => $two['by'], 'hq_member_id' => $by?->id]);
            CountryLine::create([...$line, 'kind' => 'checked', 'words' => '', 'person' => $from, 'on_day' => $r['on'], 'by' => $two['checked_by'], 'hq_member_id' => $two['checked_id']]);
        } elseif ($kind === 'days') {
            // Somebody may have typed the same day here, and it waits. This one is checked.
            DB::table('extra_free_days')->where(['country' => $code, 'day' => $r['day']])->whereNull('off_at')->update(['off_at' => now(), 'off_by' => $two['checked_by']]);
            DB::table('extra_free_days')->insert([...$new, 'day' => $r['day'], 'title' => $r['title'], 'source' => $r['source']]);
        } elseif ($kind === 'taxes') {
            DB::table('tax_changes')->where(['country' => $code, 'from_day' => $r['from']])->whereNull('off_at')->update(['off_at' => now(), 'off_by' => $two['checked_by']]);
            DB::table('tax_changes')->insert([...$new, 'from_day' => $r['from'], 'basis_points' => $r['rate'], 'source' => $r['source']]);
        } elseif ($kind === 'papers') {
            CountryForm::create([...array_diff_key($new, ['id' => 1, 'created_at' => 1]), ...$read, 'title' => $r['title'], 'who' => $r['who'], 'source' => $r['source'], 'fields' => $r['fields']]);
        } elseif ($kind === 'tests') {
            CountryTest::create([...array_diff_key($new, ['id' => 1, 'created_at' => 1]), ...$read, 'title' => $r['title'], 'names' => $r['names'], 'source' => $r['source']]);
        } elseif ($kind === 'ways') {
            CountryWay::create([...array_diff_key($new, ['id' => 1, 'created_at' => 1]), ...$read, ...array_intersect_key($r, array_flip(['title', 'number_name', 'number_hint', 'code_name', 'source']))]);
        } else {
            DB::table('data_places')->where(['country' => $code, 'flow' => 'rule'])->whereNull('off_at')->update(['off_at' => now(), 'off_by' => $two['checked_by']]);
            DB::table('data_places')->insert([...$new, 'flow' => 'rule', 'answer' => $r['answer'], 'words' => $r['words'], 'source' => $r['source']]);
        }
    }

    /**
     * The other cell is ours, and still nothing of it is believed: each part has to look as it should.
     *
     * @param  array<array-key, mixed>  $said
     * @return Body
     */
    private function clean(array $said): array
    {
        $words = fn (int $max): array => ['required', 'string', 'max:'.$max];
        $day = ['required', 'date_format:Y-m-d'];
        $check = Validator::make($said, [
            'lines' => ['present', 'array', 'max:60'], 'lines.*.item' => ['required', 'string', 'regex:/^[a-z]{2,20}$/', 'distinct'], 'lines.*.words' => $words(4000), 'lines.*.built' => ['required', 'boolean'], 'lines.*.source' => $words(300), 'lines.*.on' => $day,
            'days' => ['present', 'array', 'max:200'], 'days.*.day' => [...$day, 'distinct'], 'days.*.title' => $words(80), 'days.*.source' => $words(300),
            'taxes' => ['present', 'array', 'max:60'], 'taxes.*.from' => [...$day, 'distinct'], 'taxes.*.rate' => ['required', 'integer', 'min:0', 'max:5000'], 'taxes.*.source' => $words(300),
            'papers' => ['present', 'array', 'max:100'], 'papers.*.title' => [...$words(100), 'distinct'], 'papers.*.who' => ['required', 'in:doctor,care'], 'papers.*.source' => $words(300), 'papers.*.is' => $words(120), 'papers.*.on' => $day, 'papers.*.fields' => ['required', 'array', 'min:1', 'max:40'],
            'papers.*.fields.*.key' => ['required', 'regex:/^f\d{1,2}$/'], 'papers.*.fields.*.label' => $words(200), 'papers.*.fields.*.kind' => ['required', 'in:text,long,number,date,choice,tick'], 'papers.*.fields.*.must' => ['required', 'boolean'], 'papers.*.fields.*.options' => ['present', 'array', 'max:60'], 'papers.*.fields.*.options.*' => ['string', 'max:200'],
            'ways' => ['present', 'array', 'max:60'], 'ways.*.title' => [...$words(60), 'distinct'], 'ways.*.number_name' => $words(60), 'ways.*.number_hint' => $words(60), 'ways.*.code_name' => $words(60), 'ways.*.source' => $words(300), 'ways.*.is' => $words(120), 'ways.*.on' => $day,
            // A cell with the program before this one does not know them.
            'tests' => ['sometimes', 'array', 'max:500'], 'tests.*.title' => [...$words(80), 'distinct'], 'tests.*.names' => ['present', 'array', 'max:12'], 'tests.*.names.*' => ['string', 'max:60'], 'tests.*.source' => $words(300), 'tests.*.is' => $words(120), 'tests.*.on' => $day,
            'rule' => ['present', 'array', 'max:1'], 'rule.*.flow' => ['required', 'in:rule'], 'rule.*.answer' => ['required', 'in:'.implode(',', array_keys($this->rules->rules))], 'rule.*.words' => $words(300), 'rule.*.source' => $words(300),
        ]);
        $check->fails() && throw new Refusal('The other cell has sent something that we do not understand. Nothing was taken over.');
        /** @var Body $good */
        $good = ['tests' => [], ...$check->validated()];

        return array_map(array_values(...), $good);
    }

    /** @return Body */
    private function body(stdClass $p): array
    {
        /** @var Body */
        return ['tests' => [], ...json_decode((string) $p->body, true, flags: JSON_THROW_ON_ERROR)];
    }

    private function open(string $code, string $id): stdClass
    {
        return DB::table('country_packs')->where(['country' => $code, 'id' => $id])->whereNull('checked_at')->whereNull('off_at')->first() ?? abort(404);
    }

    private function oneAtATime(string $code): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ["country-pack-{$code}"]);
    }
}
