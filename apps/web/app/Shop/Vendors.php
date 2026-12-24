<?php

declare(strict_types=1);

namespace App\Shop;

use App\Identity\Account;
use App\Identity\HqMember;
use App\Messages\Messenger;
use App\Refusal;
use Illuminate\Support\Facades\DB;

/** From "we want to sell" to an open shop. */
final readonly class Vendors
{
    /** Who a company is, was checked by HQ. A change would make another company of it. */
    private const array CHECKED = ['name', 'company', 'company_number', 'vat_number'];

    public function __construct(private VendorLog $log, private Messenger $messenger) {}

    /** @param  array{name: string, company: string, company_number: string, vat_number: ?string, town: string, phone: string}  $data */
    public function register(Account $account, string $person, string $country, array $data): Vendor
    {
        return DB::transaction(function () use ($account, $person, $country, $data): Vendor {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['vendor:'.$data['company_number']]);

            if (Vendor::query()->where(['country' => $country, 'company_number' => $data['company_number']])->exists()) {
                throw new Refusal('This company is with us already. Ask your colleague to invite you, or call us.');
            }

            if (VendorMember::query()->where('account_id', $account->id)->whereHas('vendor', fn ($q) => $q->where('stage', 'new'))->count() >= 2) {
                throw new Refusal('Two of your companies wait for our answer. Please wait for that first.');
            }

            $vendor = Vendor::create([...$data, 'country' => $country]);
            $member = VendorMember::create(['vendor_id' => $vendor->id, 'account_id' => $account->id, 'name' => $person, 'phone' => $account->phone, 'role' => VendorMember::ADMIN, 'status' => 'active', 'invited_at' => now()]);
            $this->log->add($vendor->id, $member, 'vendor.asked');

            return $vendor;
        });
    }

    /** @param  array{name: string, company: string, company_number: string, vat_number: ?string, town: string, phone: string, about: string, return_days: int}  $data */
    public function update(Vendor $vendor, array $data, VendorMember $by): void
    {
        $vendor = $this->fresh($vendor);
        $vendor->fill($data);

        if ($vendor->stage !== 'new' && $vendor->stage !== 'refused' && $vendor->isDirty(self::CHECKED)) {
            throw new Refusal('We checked the name and the numbers of your company. Call us to change them.');
        }

        if (Vendor::query()->where(['country' => $vendor->country, 'company_number' => $vendor->company_number])->whereKeyNot($vendor->id)->exists()) {
            throw new Refusal('Another vendor has this company number.');
        }

        // Somebody who corrected what was wrong asks again by saving.
        if ($vendor->stage === 'refused') {
            $vendor->fill(['stage' => 'new', 'checks' => [], 'reason' => null, 'decided_at' => null]);
            $this->log->add($vendor->id, $by, 'vendor.asked');
        } elseif ($vendor->stage === 'new' && $vendor->isDirty(self::CHECKED)) {
            // What was ticked was about the old words.
            $vendor->checks = [];
        }

        $changed = array_keys($vendor->getDirty());
        $vendor->save();
        array_diff($changed, ['stage', 'checks', 'reason', 'decided_at']) === [] || $this->log->add($vendor->id, $by, 'vendor.changed');
    }

    /** @param  list<string>  $checks */
    public function check(Vendor $vendor, array $checks, HqMember $by): void
    {
        $this->notOwn($vendor, $by);
        $vendor = $this->fresh($vendor);

        if ($vendor->stage !== 'new') {
            throw new Refusal('Somebody has answered this vendor already.');
        }

        foreach ([['vendor.checked', array_diff($checks, $vendor->checks)], ['vendor.unchecked', array_diff($vendor->checks, $checks)]] as [$action, $keys]) {
            foreach ($keys as $key) {
                $this->log->add($vendor->id, $by, $action, ['check' => $key]);
            }
        }

        $vendor->update(['checks' => array_values(array_intersect(Vendor::CHECKS, $checks))]);
    }

    /** Yes, no, a pause, or open again after a pause. */
    public function decide(Vendor $vendor, string $answer, ?string $reason, HqMember $by): void
    {
        $this->notOwn($vendor, $by);
        $vendor = $this->fresh($vendor);
        [$from, $to] = match ($answer) {
            'approve' => ['new', 'active'], 'refuse' => ['new', 'refused'], 'pause' => ['active', 'paused'], default => ['paused', 'active'],
        };

        if ($vendor->stage !== $from) {
            throw new Refusal('Somebody has answered this vendor already.');
        }

        if ($answer === 'approve' && array_diff(Vendor::CHECKS, $vendor->checks) !== []) {
            throw new Refusal('Finish all checks first. Then you can say yes.');
        }

        $vendor->update(['stage' => $to, 'reason' => $to === 'active' ? null : $reason, 'decided_at' => now()]);
        $this->log->add($vendor->id, $by, "vendor.{$answer}");
        $this->tell($vendor);
    }

    public function tell(Vendor $vendor): void
    {
        foreach ($vendor->members()->where(['status' => 'active', 'role' => VendorMember::ADMIN])->get() as $member) {
            $this->messenger->fromHq('vendor_answer', ['name' => $member->name, 'centre' => $vendor->name, 'link' => route('sign-in')], $member->phone, "vendor:{$vendor->id}");
        }
    }

    /** Nobody at HQ decides about a company they work for. */
    public function notOwn(Vendor $vendor, HqMember $by): void
    {
        if (VendorMember::query()->where(['vendor_id' => $vendor->id, 'account_id' => $by->account_id])->exists()) {
            throw new Refusal('You work for this vendor. Somebody else at HQ has to answer.');
        }
    }

    private function fresh(Vendor $vendor): Vendor
    {
        return Vendor::query()->lockForUpdate()->findOrFail($vendor->id);
    }
}
