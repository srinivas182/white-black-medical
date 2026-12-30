<?php

declare(strict_types=1);

namespace App\Country;

use App\Activity\ActivityLog;
use App\Identity\HqMember;
use App\Refusal;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * A tax that changes. One person types it with its source, another one looks at the source, and only then it counts from its day on.
 * It can be taken out until the day before: a state can change its mind. What has begun stays, because bills stand on it.
 */
final class TaxRates
{
    /** @var array<string, list<array{from: string, basisPoints: int}>> */
    private array $known = [];

    public function __construct(private readonly ActivityLog $log) {}

    /** @return list<array{from: string, basisPoints: int}> */
    public function of(string $country): array
    {
        return $this->known[$country] ??= array_values(DB::table('tax_changes')->where('country', $country)->whereNotNull('checked_at')->whereNull('off_at')->orderBy('from_day')->get(['from_day', 'basis_points'])->map(fn (stdClass $r): array => ['from' => (string) $r->from_day, 'basisPoints' => (int) $r->basis_points])->all());
    }

    /** @return list<array{id: string, from: string, rate: int, source: string, by: string, checked: ?string, mine: bool, state: string}> */
    public function list(string $country, HqMember $me): array
    {
        $today = Country::of($country)->today()->toDateString();

        return array_values(DB::table('tax_changes')->where('country', $country)->whereNull('off_at')->orderByRaw('from_day <= ?', [$today])->orderBy('from_day')->limit(40)->get()->map(fn (stdClass $r): array => [
            'id' => $r->id, 'from' => $r->from_day, 'rate' => (int) $r->basis_points, 'source' => $r->source, 'by' => $r->by, 'checked' => $r->checked_by, 'mine' => $r->made_by === $me->id,
            'state' => match (true) {
                $r->checked_at === null => $r->from_day > $today ? 'waits' : 'late', $r->from_day > $today => 'coming', default => 'counts',
            },
        ])->all());
    }

    public function add(string $code, string $from, int $rate, string $source, HqMember $me): void
    {
        $country = Country::all()[$code] ?? abort(404);
        DB::transaction(function () use ($country, $code, $from, $rate, $source, $me): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["tax-{$code}"]);
            $from > $country->today()->toDateString() || throw new Refusal('A tax can only change from tomorrow on. Bills of today are written already.');
            in_array($from, array_column($country->rates(), 'from'), true) || DB::table('tax_changes')->where(['country' => $code, 'from_day' => $from])->whereNull('off_at')->exists() ? throw new Refusal('A change stands on this day already. Take that one out first.') : null;
            $country->vatRateOn($from) !== $rate || throw new Refusal('This is the tax on that day already.');
            DB::table('tax_changes')->insert(['id' => (string) str()->uuid(), 'country' => $code, 'from_day' => $from, 'basis_points' => $rate, 'source' => $source, 'made_by' => $me->id, 'by' => $me->name, 'created_at' => now()]);
            $this->log->hq($me, 'country.tax', ['country' => $code, 'day' => $from]);
        });
    }

    public function check(string $code, string $id, HqMember $me): void
    {
        DB::transaction(function () use ($code, $id, $me): void {
            $r = $this->open($code, $id);
            $r->checked_at === null || throw new Refusal('It is checked already.');
            $r->made_by !== $me->id || throw new Refusal('You have typed it. Another person has to look at the source.');
            $r->from_day > Country::of($code)->today()->toDateString() || throw new Refusal('Its day has come, and bills are written with the old tax. Take it out, and choose a later day with an accountant.');
            DB::table('tax_changes')->where('id', $id)->update(['checked_id' => $me->id, 'checked_by' => $me->name, 'checked_at' => now()]);
            $this->known = [];
            $this->log->hq($me, 'country.tax-checked', ['country' => $code, 'day' => $r->from_day]);
        });
    }

    public function off(string $code, string $id, HqMember $me): void
    {
        DB::transaction(function () use ($code, $id, $me): void {
            $r = $this->open($code, $id);
            $r->checked_at === null || $r->from_day > Country::of($code)->today()->toDateString() || throw new Refusal('It counts already, and bills stand on it. Write a new change from a later day.');
            DB::table('tax_changes')->where('id', $id)->update(['off_at' => now(), 'off_by' => $me->name]);
            $this->known = [];
            $this->log->hq($me, 'country.tax-off', ['country' => $code, 'day' => $r->from_day]);
        });
    }

    /** Something was written past this service. */
    public function forget(): void
    {
        $this->known = [];
    }

    private function open(string $code, string $id): stdClass
    {
        isset(Country::all()[$code]) || abort(404);

        return DB::table('tax_changes')->where(['country' => $code, 'id' => $id])->whereNull('off_at')->lockForUpdate()->first() ?? abort(404);
    }
}
