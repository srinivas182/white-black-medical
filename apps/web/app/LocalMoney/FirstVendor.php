<?php

declare(strict_types=1);

namespace App\LocalMoney;

use App\Activity\ActivityLog;
use App\Country\Country;
use App\Identity\HqMember;
use App\Packages\VendorPlan;
use App\Refusal;
use App\Shop\Catalogue;
use App\Shop\Vendor;
use App\Shop\VendorMoney;
use App\Shop\Vendors;
use Illuminate\Support\Facades\DB;
use stdClass;

/** The vendor with whom the store begins in a country. The program sees seven things by itself, and people ask for four more. */
final readonly class FirstVendor
{
    public function __construct(private LocalMoney $rules, private Catalogue $catalogue, private VendorMoney $money, private VendorPlan $plan, private Vendors $vendors, private ActivityLog $log) {}

    /** @return ?array<string, mixed> */
    public function of(string $country): ?array
    {
        $row = $this->row($country);

        return $row === null ? null : $this->shown($row, Vendor::query()->whereKey($row->vendor_id)->firstOrFail());
    }

    /** @return ?array<string, mixed> For the vendor itself. Null: another one is the first, or nobody */
    public function own(Vendor $vendor): ?array
    {
        $row = DB::table('country_vendors')->where(['country' => $vendor->country, 'vendor_id' => $vendor->id])->whereNull('off_at')->first();

        return $row === null ? null : $this->shown($row, $vendor);
    }

    public function choose(string $country, ?string $id, HqMember $me): void
    {
        DB::transaction(function () use ($country, $id, $me): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["country-vendor-{$country}"]);

            if ($id === null) {
                DB::table('country_vendors')->where('country', $country)->whereNull('off_at')->update(['off_at' => now()]);
                $this->log->hq($me, 'country.vendor', ['country' => $country]);

                return;
            }

            $vendor = Vendor::query()->where('country', $country)->whereIn('stage', ['new', 'active'])->findOrFail($id);
            $this->vendors->notOwn($vendor, $me);
            $this->row($country) === null || throw new Refusal('This country has a first vendor already.');
            DB::table('country_vendors')->insert(['country' => $country, 'vendor_id' => $vendor->id, 'by' => $me->name, 'created_at' => now()]);
            $this->log->hq($me, 'country.vendor', ['country' => $country, 'vendor' => $vendor->name]);
        });
    }

    public function say(string $country, string $item, string $words, string $person, string $on, HqMember $me): void
    {
        in_array($item, array_column($this->rules->asks, 'key'), true) || abort(404);
        $row = $this->row($country) ?? throw new Refusal('Choose the first vendor before.');
        $this->vendors->notOwn(Vendor::query()->whereKey($row->vendor_id)->firstOrFail(), $me);
        DB::table('country_vendor_answers')->insert(['country_vendor_id' => $row->id, 'item' => $item, 'words' => $words, 'person' => $person, 'said_on' => $on, 'by' => $me->name, 'created_at' => now()]);
        $this->log->hq($me, 'country.vendor-said', ['country' => $country, 'item' => $item]);
    }

    private function row(string $country): ?stdClass
    {
        return DB::table('country_vendors')->where('country', $country)->whereNull('off_at')->first();
    }

    /** @return array<string, mixed> */
    private function shown(stdClass $row, Vendor $v): array
    {
        $said = DB::table('country_vendor_answers')->where('country_vendor_id', $row->id)->orderBy('id')->get()->keyBy('item');
        $facts = $this->facts($v);

        return [
            'id' => $v->id, 'name' => $v->name, 'town' => $v->town, 'by' => $row->by,
            'facts' => array_map(fn (string $key, bool $ok): array => ['key' => $key, 'ok' => $ok], array_keys($facts), $facts),
            'asks' => array_map(fn (array $a): array => [...$a, 'last' => ($s = $said->get($a['key'])) === null ? null : ['words' => $s->words, 'person' => $s->person, 'on' => $s->said_on, 'by' => $s->by]], $this->rules->asks),
        ];
    }

    /** @return array<string, bool> */
    private function facts(Vendor $v): array
    {
        $country = Country::all()[$v->country] ?? null;
        $rules = $country !== null && $country->hasRulesFor('store');
        $good = DB::table('vendor_trials')->where('vendor_id', $v->id)->orderBy('created_at')->orderBy('id')->get(['step', 'ok'])->keyBy('step')->filter(fn (stdClass $t): bool => (bool) $t->ok)->keys()->all();

        return [
            'rules' => $rules, 'open' => $v->stage === 'active',
            // The newest of each kind counts.
            'licence' => $v->licences()->where('stage', 'approved')->orderBy('ends_on')->get()->keyBy('kind')->every(fn ($l): bool => $l->ends_on >= Country::here()->today()->toDateString()),
            'place' => $v->branches()->where('open', true)->exists(),
            'product' => $rules && $this->catalogue->open()->where('vendor_id', $v->id)->exists(),
            'pay' => $this->money->ways($v) !== [],
            'trial' => array_diff(array_column($this->plan->trial, 'key'), $good) === [],
        ];
    }
}
