<?php

declare(strict_types=1);

namespace App\Shop;

use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\Messenger;
use App\Refusal;

/** Who works for a vendor. */
final readonly class VendorTeam
{
    public const int MOST = 30;

    public function __construct(private VendorLog $log, private Messenger $messenger) {}

    /** Also for somebody who came too late, or who was stopped and comes back. */
    public function invite(Vendor $vendor, Phone $phone, string $name, string $role, VendorMember $by, ?Branch $branch = null): void
    {
        $account = Account::forPhone($phone);
        $known = $vendor->members()->where('account_id', $account->id)->first();

        if ($known?->status === 'active') {
            throw new Refusal('This phone number is already in your team.');
        }

        if ($known === null && $vendor->members()->count() >= self::MOST) {
            throw new Refusal('A team has room for '.self::MOST.' people.');
        }

        VendorMember::query()->updateOrCreate(['vendor_id' => $vendor->id, 'account_id' => $account->id], ['name' => $name, 'phone' => (string) $phone, 'role' => $role, 'branch_id' => $branch?->id, 'status' => 'invited', 'invited_at' => now()]);
        $this->log->add($vendor->id, $by, 'team.invited', ['person' => $name, ...($branch === null ? [] : ['branch' => $branch->name])]);
        $this->messenger->fromHq('staff_invited', ['name' => $name, 'centre' => $vendor->name, 'link' => route('sign-in')], (string) $phone, "vendor:{$vendor->id}");
    }

    public function stop(Vendor $vendor, string $memberId, VendorMember $by): void
    {
        // Two admins who stop each other at the same moment wait for one another.
        Vendor::query()->lockForUpdate()->findOrFail($vendor->id);
        $member = $vendor->members()->findOrFail($memberId);

        if ($member->is($by)) {
            throw new Refusal('You cannot stop your own access. Ask another admin.');
        }

        $member->update(['status' => 'stopped']);
        $this->log->add($vendor->id, $by, 'team.stopped', ['person' => $member->name]);
    }
}
