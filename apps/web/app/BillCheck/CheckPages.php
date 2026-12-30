<?php

declare(strict_types=1);

namespace App\BillCheck;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Specialists\SpecialistBook;
use App\StayFinal\FinalDesk;
use App\StayFinal\StayFinal;
use App\Wards\CaseDesk;
use App\Wards\PriceDesk;
use App\Wards\Stay;
use App\Wards\StayItem;
use App\Wards\StayList;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What the two systems say, over all bills and for one.
 *
 * @phpstan-import-type Row from Compare
 */
final readonly class CheckPages
{
    public function __construct(private CheckDesk $desk, private CheckRules $rules, private SpecialistBook $people, private AidTry $aids) {}

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $lists = new Lists;
        $stays = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where('state', 'gone')->where('way', '<>', 'mistake')->whereNotNull('in_at')->where('ended_at', '>', now()->subDays($this->rules->number('boardDays')))->orderByDesc('ended_at')->orderByDesc('id')->limit($this->rules->number('mostStays'))->get()->toBase();
        $all = StayFinal::query()->whereIn('stay_id', $stays->pluck('id'))->whereNull('off_at')->get()->toBase()->keyBy('stay_id');
        $sides = BillSide::query()->whereIn('stay_id', $stays->pluck('id'))->orderBy('created_at')->orderBy('id')->get()->toBase()->keyBy('stay_id');
        $reasons = BillSideReason::query()->whereIn('stay_id', $stays->pluck('id'))->orderBy('id')->get(['id', 'stay_id', 'print', 'reason'])->toBase()->groupBy('stay_id');
        $rows = $signs = [];

        foreach ($stays as $s) {
            $f = $all->get($s->id);

            // Billed in another way: there is nothing to compare.
            if ($f?->none_why !== null) {
                continue;
            }

            $f = $f?->bill_id !== null && ! FinalDesk::live($f) ? null : $f;
            $side = $sides->get($s->id);
            $said = ($reasons->get($s->id) ?? collect())->pluck('reason', 'print');
            $lines = $f === null || $side === null ? [] : Compare::of($f->lines, $side->lines);
            $open = array_filter($lines, fn (array $r): bool => $this->open($r, $said));
            $state = $f === null ? 'bill' : ($side === null ? 'todo' : ($open !== [] ? 'open' : (array_filter($lines, fn (array $r): bool => $r['state'] !== 'same') === [] ? 'same' : 'clear')));
            $rows[] = ['id' => $s->id, 'number' => $s->number, 'name' => $s->patient->name(), 'gone' => CaseDesk::day($s->ended_at ?? now(), $country), 'state' => $state, 'open' => count($open), 'ours' => $side === null ? null : $f?->total_cents, 'theirs' => $side?->total_cents, 'made' => $f?->bill_id !== null, 'old' => $f !== null && $this->old($f, $lists), 'at' => $side === null ? null : CaseDesk::day($side->created_at, $country)];

            $list = $f?->list_id;

            foreach ($list === null ? [] : $lines as $r) {
                $ours = $r['ours'];

                // The same other price for one piece, on many bills: then a price is wrong, and not a bill.
                if ($ours !== null && $r['item'] !== null && $r['each'] !== null && $r['each'] !== $ours['each'] && ($this->open($r, $said))) {
                    $key = "{$list}|{$r['item']}|{$ours['each']}|{$r['each']}";
                    $signs[$key] ??= ['list' => (string) $list, 'item' => $r['item'], 'name' => $r['name'], 'unit' => $r['unit'], 'ours' => $ours['each'], 'theirs' => $r['each'], 'bills' => 0, 'off' => 0];
                    $signs[$key]['bills']++;
                    $signs[$key]['off'] += ($r['each'] - $ours['each']) * $ours['count'];
                }
            }
        }

        $fixes = $this->fixes($lists, $country, $me);
        $asked = array_map(fn (array $f): string => "{$f['listId']}|{$f['itemId']}", array_filter($fixes, fn (array $f): bool => $f['state'] === 'asks'));
        $signs = array_values(array_filter(array_map(function (array $s) use ($lists): ?array {
            $new = $lists->newest($s['list']);

            // Repaired already: only the bills have to be written again.
            return $new === null || $lists->price($new->id, $s['item']) !== $s['ours'] ? null : [...$s, 'list' => $new->id, 'listName' => PriceDesk::name($new).", from {$new->starts_on}"];
        }, $signs), fn (?array $s): bool => $s !== null && ! in_array("{$s['list']}|{$s['item']}", $asked, true)));
        usort($signs, fn (array $a, array $b): int => [$b['bills'], abs($b['off'])] <=> [$a['bills'], abs($a['off'])]);
        $done = array_values(array_filter($rows, fn (array $r): bool => in_array($r['state'], ['same', 'clear', 'open'], true)));
        $same = array_find_key($done, fn (array $r): bool => $r['state'] !== 'same');

        return ['rows' => $rows, 'signs' => $signs, 'fixes' => array_map(fn (array $f): array => array_diff_key($f, ['listId' => 0, 'itemId' => 0]), $fixes), 'row' => $same ?? count($done), 'chart' => $this->weeks($done, $country), 'can' => $this->can($me)];
    }

    /** @return array<string, mixed> */
    public function file(string $id, bool $try, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $s = $this->desk->stay($id);
        $this->people->read('final', $s->patient, $me);
        $names = StaffMember::query()->pluck('name', 'id');
        [$f, $side, $lists] = [$this->desk->final($s->id), $this->desk->side($s->id), new Lists];
        $items = StayItem::query()->where(fn ($q) => $q->where('active', true)->orWhereIn('id', [...array_column($f->lines ?? [], 'item'), ...array_filter(array_column($side->lines ?? [], 'item'))]))->orderBy('name')->orderBy('id')->get();
        $said = BillSideReason::query()->where('stay_id', $s->id)->orderBy('id')->get()->toBase()->keyBy('print');
        $list = $f?->list_id === null ? null : StayList::query()->findOrFail($f->list_id);
        $rows = $f === null || $side === null ? [] : Compare::of($f->lines, $side->lines, $items->pluck('name', 'id')->all());

        return [
            'id' => $s->id, 'number' => $s->number, 'patient' => $s->patient->name(), 'from' => CaseDesk::day($s->in_at ?? $s->asked_at, $country), 'until' => CaseDesk::day($s->ended_at ?? now(), $country),
            'bill' => $f !== null, 'made' => $f?->bill_id !== null, 'old' => $f !== null && $this->old($f, $lists), 'list' => $list === null ? null : PriceDesk::name($list).", from {$list->starts_on}",
            // Ours is shown only after somebody has typed the other one, else everybody copies.
            'ours' => $side === null ? null : $f?->total_cents, 'theirs' => $side === null ? null : ['total' => $side->total_cents, 'by' => (string) $names->get($side->made_by), 'at' => $this->time($side->created_at, $country), 'lines' => $side->lines],
            'rows' => array_map(fn (array $r): array => [...$r, 'open' => $this->open($r, $said->map(fn (BillSideReason $x): string => $x->reason)), 'reason' => ($x = $said->get($r['print'])) === null || $r['state'] === 'same' ? null : ['key' => $x->reason, 'words' => $x->words, 'by' => (string) $names->get($x->made_by), 'at' => $this->time($x->created_at, $country)]], $rows),
            'items' => array_values($items->map(fn (StayItem $i): array => ['id' => $i->id, 'name' => $i->name])->all()), 'names' => (object) $this->desk->names(),
            'aids' => ['here' => $this->aids->here(), 'rows' => $try && $f !== null && $side !== null && $this->aids->here() ? $this->aids->of($f) : null], 'can' => $this->can($me),
        ];
    }

    /**
     * @param  Row  $row
     * @param  Collection<array-key, string>  $said  Reason by print
     */
    private function open(array $row, Collection $said): bool
    {
        return $row['state'] !== 'same' && ($this->rules->reasons[$said->get($row['print']) ?? 'open']['breaks'] ?? true);
    }

    /** A price on this bill has been repaired since. */
    private function old(StayFinal $f, Lists $lists): bool
    {
        $new = $f->list_id === null ? null : $lists->newest($f->list_id);

        return $new !== null && $new->id !== $f->list_id && array_any($f->lines, fn (array $l): bool => $l['count'] > 0 && $lists->price($new->id, $l['item']) !== $l['cents']);
    }

    /** @return list<array<string, mixed>> What waits, and what was answered in these days */
    private function fixes(Lists $lists, Country $country, StaffMember $me): array
    {
        $fixes = PriceFix::query()->where(fn ($q) => $q->where('state', 'asks')->orWhere('answered_at', '>', now()->subDays($this->rules->number('boardDays'))))->orderByRaw("state <> 'asks'")->orderByDesc('created_at')->orderByDesc('id')->limit(50)->get();
        $names = StaffMember::query()->pluck('name', 'id');
        $items = StayItem::query()->whereIn('id', $fixes->pluck('item_id'))->get()->keyBy('id');
        $of = StayList::query()->whereIn('id', $fixes->pluck('list_id'))->get()->keyBy('id');

        return array_values($fixes->map(function (PriceFix $f) use ($names, $items, $of, $lists, $country, $me): array {
            [$item, $list] = [$items->firstOrFail('id', $f->item_id), $of->firstOrFail('id', $f->list_id)];

            // Whoever says yes types the price from the paper, so the page tells it only to the others.
            return ['id' => $f->id, 'listId' => $f->list_id, 'itemId' => $f->item_id, 'name' => $item->name, 'unit' => $item->unit, 'list' => PriceDesk::name($list).", from {$list->starts_on}", 'before' => $f->from_cents, 'cents' => $f->state === 'asks' && $f->made_by !== $me->id ? null : $f->cents, 'words' => $f->words, 'by' => (string) $names->get($f->made_by), 'at' => $this->time($f->created_at, $country), 'mine' => $f->made_by === $me->id,
                'state' => $f->state, 'answer' => $f->answered_at === null ? null : ['by' => (string) $names->get((string) $f->answered_by), 'at' => $this->time($f->answered_at, $country), 'words' => $f->no_words], 'also' => $lists->also($lists->newest($f->list_id) ?? $list, $f->item_id, $f->from_cents, $country->today()->toDateString())];
        })->all());
    }

    /**
     * @param  list<array<string, mixed>>  $done
     * @return array{labels: list<string>, same: list<int>, clear: list<int>, open: list<int>}
     */
    private function weeks(array $done, Country $country): array
    {
        $first = $country->today()->startOfWeek()->subWeeks($this->rules->number('chartWeeks') - 1);
        $out = ['labels' => [], 'same' => [], 'clear' => [], 'open' => []];

        for ($i = 0; $i < $this->rules->number('chartWeeks'); $i++) {
            [$from, $until] = [$first->copy()->addWeeks($i), $first->copy()->addWeeks($i + 1)];
            $of = array_count_values(array_column(array_filter($done, fn (array $r): bool => $r['at'] >= $from->toDateString() && $r['at'] < $until->toDateString()), 'state'));
            $out['labels'][] = $from->format('j M');

            foreach (['same', 'clear', 'open'] as $k) {
                $out[$k][] = $of[$k] ?? 0;
            }
        }

        return $out;
    }

    /** @return array{yes: bool, write: bool} */
    private function can(StaffMember $me): array
    {
        return ['yes' => $me->may(Ability::AgreeStayPrices), 'write' => $me->may(Ability::WriteStayBills)];
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
