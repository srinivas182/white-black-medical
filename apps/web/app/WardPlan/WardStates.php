<?php

declare(strict_types=1);

namespace App\WardPlan;

use App\Centres\StaffMember;
use App\WardPilot\WardPilot;
use App\Wards\Ward;
use App\Wards\WardShift;
use Illuminate\Support\Collection;

/**
 * How far each ward is. It counts what people wrote, and decides nothing.
 *
 * @phpstan-type Row array{id: string, name: string, state: 'live'|'pilot'|'date'|'none', back: bool, goes: ?string, late: bool, moved: int, done: int, of: int, champions: int, asked: int, gaps: list<string>, signs: int, open: int}
 */
final readonly class WardStates
{
    /** @return list<array{key: string, words: string}> */
    public static function list(): array
    {
        return ReadyList::query()->orderByDesc('id')->first()->lines ?? [];
    }

    /** @return list<Row> In the order of their days, then by name */
    public function all(string $today): array
    {
        $wards = Ward::query()->where('active', true)->orderBy('name')->get()->toBase();
        $ids = array_values($wards->map(fn (Ward $w): string => $w->id)->all());
        $list = array_column(self::list(), 'key');
        $lives = WardLife::query()->orderBy('id')->get()->toBase()->keyBy('ward_id');
        $dates = WardDate::query()->orderBy('id')->get()->toBase()->groupBy('ward_id');
        $ticks = ReadyTick::query()->orderBy('id')->get()->toBase()->groupBy('ward_id');
        $pilots = WardPilot::query()->whereNotNull('begun_at')->whereNull('stopped_at')->pluck('ward_id')->flip();
        $champions = $this->champions($ids)->groupBy('ward_id');
        $signs = PlanSign::query()->orderBy('id')->get()->toBase()->groupBy('ward_id');
        $open = WardQuestion::query()->whereNull('answered_at')->pluck('ward_id')->countBy();
        $shifts = WardShift::query()->where('active', true)->orderBy('starts')->get()->toBase();
        /** @var array<int, Row> $rows */
        $rows = $wards->map(function (Ward $w) use ($today, $list, $lives, $dates, $ticks, $pilots, $champions, $signs, $open, $shifts): array {
            $life = $lives->get($w->id);
            $mine = $dates->get($w->id) ?? new Collection;
            $date = $mine->last();
            $tick = ($ticks->get($w->id) ?? new Collection)->keyBy('ready');
            $here = $champions->get($w->id) ?? new Collection;
            $yes = $here->whereNotNull('agreed_at');
            $live = $life !== null && $life->live;
            $print = $this->print($w->id);
            $state = match (true) {
                $live => 'live', $pilots->has($w->id) => 'pilot', $date?->goes_on !== null => 'date', default => 'none'
            };

            return [
                'id' => $w->id, 'name' => $w->name, 'state' => $state,
                'back' => $life !== null && ! $life->live, 'goes' => $live ? null : $date?->goes_on, 'late' => ! $live && $date?->goes_on !== null && $date->goes_on < $today,
                // The first day is no move, and neither is a new day after none.
                'moved' => max(0, $mine->values()->filter(fn (WardDate $d, int $i): bool => $i > 0 && $d->goes_on !== null && $mine->values()[$i - 1]->goes_on !== null)->count()),
                'done' => count(array_filter($list, fn (string $k): bool => $tick->get($k)->done ?? false)), 'of' => count($list),
                'champions' => $yes->unique('staff_member_id')->count(), 'asked' => $here->whereNull('agreed_at')->count(),
                'gaps' => array_values($shifts->reject(fn (WardShift $s): bool => $yes->contains('shift_id', $s->id))->map(fn (WardShift $s): string => $s->name)->all()),
                'signs' => ($signs->get($w->id) ?? new Collection)->where('print', $print)->unique('kind')->count(), 'open' => $open->get($w->id, 0),
            ];
        })->all();
        usort($rows, fn (array $a, array $b): int => [$a['state'] === 'live' ? 0 : 1, $a['goes'] ?? '9999', $a['name']] <=> [$b['state'] === 'live' ? 0 : 1, $b['goes'] ?? '9999', $b['name']]);

        return $rows;
    }

    /**
     * Who was named and still works here.
     *
     * @param  list<string>  $wards
     * @return Collection<int, Champion>
     */
    public function champions(array $wards): Collection
    {
        return Champion::query()->whereIn('ward_id', $wards)->whereNull('off_at')->whereIn('staff_member_id', StaffMember::query()->where('status', 'active')->select('id'))->orderBy('created_at')->orderBy('id')->get()->toBase();
    }

    /** Of all that a lead looks at: the day, the list, and each tick. When one changes, an old signature says so. */
    public function print(string $ward): string
    {
        return hash('sha256', json_encode([$ward, WardDate::query()->where('ward_id', $ward)->max('id'), ReadyList::query()->max('id'), ReadyTick::query()->where('ward_id', $ward)->max('id')], JSON_THROW_ON_ERROR));
    }

    /**
     * What stands between a ward and its first day. The hospital wrote the list, and the names.
     *
     * @param  Row  $row
     * @return list<'date'|'early'|'list'|'ready'|'signs'>
     */
    public static function missing(array $row, string $today): array
    {
        return array_keys(array_filter(['date' => $row['goes'] === null, 'early' => $row['goes'] !== null && $row['goes'] > $today, 'list' => $row['of'] === 0, 'ready' => $row['done'] < $row['of'], 'signs' => $row['signs'] < 2]));
    }
}
