<?php

declare(strict_types=1);

namespace App\LocalMoney;

use App\Activity\ActivityLog;
use App\Country\Country;
use App\Country\CountryKit;
use App\Country\TaxRates;
use App\Identity\HqMember;
use App\Refusal;
use App\Shop\Vendor;
use Illuminate\Support\Facades\DB;

/** HQ: tax, ways to pay and the first vendor of a country. Nothing of this opens the country. */
final readonly class WayBook
{
    public function __construct(private CountryKit $kit, private TaxRates $tax, private FirstVendor $first, private ActivityLog $log) {}

    /** @return array<string, mixed> */
    public function page(string $code, HqMember $me): array
    {
        $title = $this->kit->names()[$code] ?? abort(404);
        $country = Country::all()[$code] ?? null;
        $today = ($country ?? Country::here())->today();
        $vendor = $this->first->of($code);

        return [
            'code' => $code, 'title' => $title, 'built' => $country !== null, 'test' => $country !== null && $country->test, 'today' => $today->toDateString(), 'tomorrow' => $today->copy()->addDay()->toDateString(),
            'rate' => $country?->vatRateOn($today->toDateString()), 'rates' => array_map(fn (array $r): array => ['from' => $r['from'], 'rate' => $r['basisPoints']], $country?->rates() ?? []), 'changes' => $country === null ? [] : $this->tax->list($code, $me),
            'ways' => array_values(CountryWay::query()->where('country', $code)->orderByRaw('off_at is not null')->orderByRaw('checked_at is not null')->orderBy('title')->orderBy('id')->limit(60)->get()->map(fn (CountryWay $w): array => [
                'id' => $w->id, 'title' => $w->title, 'numberName' => $w->number_name, 'numberHint' => $w->number_hint, 'codeName' => $w->code_name, 'source' => $w->source, 'by' => $w->by, 'mine' => $w->made_by === $me->id,
                'state' => $w->off_at !== null ? 'off' : ($w->checked_at === null ? 'waits' : 'used'), 'checked' => $w->checked_at === null ? null : ['by' => $w->checked_by, 'expert' => $w->expert, 'is' => $w->expert_is, 'on' => $w->read_on],
            ])->all()),
            'vendor' => $vendor,
            'vendors' => $vendor !== null ? [] : array_values(Vendor::query()->where('country', $code)->whereIn('stage', ['new', 'active'])->latest()->orderBy('id')->limit(200)->get()->sortBy('name')->map(fn (Vendor $v): array => ['id' => $v->id, 'name' => $v->name, 'stage' => $v->stage])->all()),
        ];
    }

    /** @param  array{title: string, number_name: string, number_hint: string, code_name: string, source: string}  $said */
    public function add(string $code, array $said, HqMember $me): void
    {
        isset($this->kit->names()[$code]) || abort(404);
        CountryWay::create([...$said, 'country' => $code, 'made_by' => $me->id, 'by' => $me->name]);
        $this->log->hq($me, 'country.way', ['country' => $code, 'title' => $said['title']]);
    }

    public function check(string $code, string $id, string $expert, string $is, string $on, HqMember $me): void
    {
        DB::transaction(function () use ($code, $id, $expert, $is, $on, $me): void {
            $w = $this->open($code, $id);
            $w->checked_at === null || throw new Refusal('This way is checked already.');
            $w->made_by !== $me->id || throw new Refusal('You have written it. Another person of HQ has to look at it.');
            $w->update(['checked_id' => $me->id, 'checked_by' => $me->name, 'expert' => $expert, 'expert_is' => $is, 'read_on' => $on, 'checked_at' => now()]);
            $this->log->hq($me, 'country.way-checked', ['country' => $code, 'title' => $w->title]);
        });
    }

    public function off(string $code, string $id, HqMember $me): void
    {
        DB::transaction(function () use ($code, $id, $me): void {
            $w = $this->open($code, $id);
            $w->update(['off_at' => now(), 'off_by' => $me->name]);
            $this->log->hq($me, 'country.way-off', ['country' => $code, 'title' => $w->title]);
        });
    }

    private function open(string $code, string $id): CountryWay
    {
        return CountryWay::query()->where('country', $code)->whereNull('off_at')->lockForUpdate()->findOrFail($id);
    }
}
