<?php

declare(strict_types=1);

namespace App\StartDays;

use App\Centres\Centre;
use App\Country\Country;
use App\FirstHour\ArrivalBook;
use App\Tenancy\CentreContext;
use App\Theatre\TheatreDesk;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * How far theatre and emergency are. It counts what people wrote, and decides nothing.
 *
 * @phpstan-type Department 'theatre'|'emergency'
 * @phpstan-type Row array{key: Department, state: 'none'|'date'|'live'|'over'|'back', goes: ?string, late: bool, since: ?string, done: int, of: int, signs: int, open: int, serious: int, talked: ?string}
 */
final readonly class StartStates
{
    public const array DEPARTMENTS = ['theatre', 'emergency'];

    public function __construct(private TheatreDesk $theatre, private ArrivalBook $arrivals, private Updates $updates, private CentreContext $context) {}

    /** @return list<Department> Theatre first: there most work is planned, so a day can be made easier */
    public function here(Centre $centre): array
    {
        return array_values(array_filter(self::DEPARTMENTS, fn (string $d): bool => $d === 'theatre' ? $this->theatre->on($centre) : $this->arrivals->on($centre)));
    }

    /**
     * @param  Department  $d
     * @return Row
     */
    public function row(string $d, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $life = StartLife::query()->where('department', $d)->orderByDesc('id')->first();
        $began = StartLife::query()->where(['department' => $d, 'state' => 'live'])->orderByDesc('id')->first();
        $date = $this->date($d);
        $lives = $life !== null && $life->state !== 'back';
        $list = $this->list($d);
        $ready = $this->ready($d);
        $points = StartPoint::query()->where('department', $d)->whereNull('done_at')->get(['id', 'serious']);
        $talk = StartTalk::query()->where('department', $d)->max('day');

        return [
            'key' => $d, 'state' => $lives ? $life->state : ($date?->goes_on !== null ? 'date' : ($life !== null ? 'back' : 'none')),
            'goes' => $lives ? null : $date?->goes_on, 'late' => ! $lives && $date?->goes_on !== null && $date->goes_on < $country->today()->toDateString(),
            'since' => $lives ? $began?->created_at->copy()->setTimezone($country->timezone)->toDateString() : null,
            'done' => count(array_filter($list, fn (array $l): bool => isset($ready[$l['key']]))), 'of' => count($list),
            'signs' => StartSign::query()->where(['department' => $d, 'print' => $this->print($d)])->distinct()->count('kind'),
            'open' => $points->count(), 'serious' => $points->where('serious', true)->count(), 'talked' => is_string($talk) ? $talk : null,
        ];
    }

    /** @return list<array{key: string, words: string}> */
    public function list(string $d): array
    {
        return StartList::query()->where('department', $d)->orderByDesc('id')->first()->lines ?? [];
    }

    /** @return array<string, StartTick> Only what is ready now */
    public function ready(string $d): array
    {
        return StartTick::query()->where('department', $d)->orderBy('id')->get()->toBase()->keyBy('ready')->filter(fn (StartTick $t): bool => $t->done)->all();
    }

    public function date(string $d): ?StartDate
    {
        return StartDate::query()->where('department', $d)->orderByDesc('id')->first();
    }

    /** Of all that a lead looks at. When one thing changes, an old signature says so. */
    public function print(string $d): string
    {
        return hash('sha256', json_encode([$d, StartDate::query()->where('department', $d)->max('id'), StartList::query()->where('department', $d)->max('id'), StartTick::query()->where('department', $d)->max('id')], JSON_THROW_ON_ERROR));
    }

    /**
     * @param  Row  $r
     * @return list<'date'|'early'|'list'|'ready'|'signs'>
     */
    public static function missing(array $r, string $today): array
    {
        return array_keys(array_filter(['date' => $r['goes'] === null, 'early' => $r['goes'] !== null && $r['goes'] > $today, 'list' => $r['of'] === 0, 'ready' => $r['done'] < $r['of'], 'signs' => $r['signs'] < 2]));
    }

    /** For HQ, inside a centre, after each change. No person, no words. */
    public function keep(Centre $centre): void
    {
        $here = $this->here($centre);
        DB::table('start_sums')->where('for_centre_id', $centre->id)->whereNotIn('department', $here)->delete();

        foreach ($here as $d) {
            $r = $this->row($d, $centre);
            DB::table('start_sums')->upsert([['for_centre_id' => $centre->id, 'department' => $d, 'state' => $r['state'], 'goes_on' => $r['goes'], 'open' => $r['open'], 'serious' => $r['serious'], 'counted_at' => now()]], ['for_centre_id', 'department']);
        }
    }

    public function run(): void
    {
        $seen = [];

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->whereNull('practice_of')->lazyById(200) as $centre) {
            if (! $this->updates->has(StartDaysRules::UPDATE, $centre)) {
                continue;
            }

            try {
                $this->context->run($centre->id, fn () => $this->keep($centre));
            } catch (Throwable $e) {
                // One hospital with a problem must not stop the others.
                report($e);
            }

            $seen[$centre->id] = true;
        }

        DB::table('start_sums')->distinct()->pluck('for_centre_id')->reject(fn (mixed $id): bool => isset($seen[$id]))->chunk(500)->each(fn ($ids) => DB::table('start_sums')->whereIn('for_centre_id', $ids->all())->delete());
    }
}
