<?php

declare(strict_types=1);

namespace App\Delivery;

use App\Buying\OrderReturn;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\Messenger;
use App\Refusal;
use App\Service\Loan;
use App\Service\ServiceJob;
use App\Shop\Branch;
use App\Shop\Vendor;
use App\Shop\VendorLog;
use App\Shop\VendorMember;
use Illuminate\Support\Facades\DB;

/** Who packs, drives and sets up for a branch. */
final readonly class CrewTeam
{
    public function __construct(private DeliveryRules $rules, private VendorLog $log, private Messenger $messenger) {}

    /**
     * Also for somebody who came too late, was stopped, or gets other work.
     *
     * @param  list<string>  $duties
     */
    public function invite(Branch $branch, Phone $phone, string $name, array $duties, VendorMember $by): void
    {
        Vendor::query()->lockForUpdate()->findOrFail($branch->vendor_id);
        $account = Account::forPhone($phone);
        $known = CrewMember::query()->where(['vendor_id' => $branch->vendor_id, 'account_id' => $account->id])->first();

        if ($known?->status === 'active') {
            throw new Refusal('This phone number is in your crew already. Stop the access first if the work changes.');
        }

        if ($known === null && CrewMember::query()->where('branch_id', $branch->id)->count() >= $this->rules->number('mostCrew')) {
            throw new Refusal("A branch has room for {$this->rules->number('mostCrew')} people.");
        }

        CrewMember::query()->updateOrCreate(['vendor_id' => $branch->vendor_id, 'account_id' => $account->id], ['branch_id' => $branch->id, 'name' => $name, 'phone' => (string) $phone, 'duties' => $duties, 'status' => 'invited', 'invited_at' => now()]);
        $this->log->add($branch->vendor_id, $by, 'crew.invited', ['person' => $name, 'branch' => $branch->name, 'work' => implode(', ', array_map(fn (string $d): string => mb_strtolower($this->rules->title('duties', $d)), $duties))]);
        $this->messenger->fromHq('crew_invited', ['name' => $name, 'centre' => $branch->vendor->name], (string) $phone, "vendor:{$branch->vendor_id}");
    }

    /** What the person has not begun goes back to the office. What is on the road stays, somebody has to call. */
    public function stop(CrewMember $crew, VendorMember $by): void
    {
        $crew->update(['status' => 'stopped']);
        Delivery::query()->where('driver_id', $crew->id)->whereIn('stage', ['pick', 'packed', 'loaded', 'back'])->update(['driver_id' => null, 'stage' => DB::raw("case stage when 'loaded' then 'packed' else stage end")]);
        Delivery::query()->where(['driver_id' => $crew->id, 'stage' => 'on_way'])->update(['problem' => 'The access of the driver was stopped on the way']);
        SetupJob::query()->where('technician_id', $crew->id)->whereIn('stage', ['planned', 'unsafe'])->update(['technician_id' => null]);
        ServiceJob::query()->where(['technician_id' => $crew->id, 'stage' => 'planned'])->update(['technician_id' => null, 'day' => null, 'code' => null]);
        Loan::query()->where('crew_id', $crew->id)->update(['crew_id' => null, 'day' => null, 'code' => null]);
        OrderReturn::query()->where('collector_id', $crew->id)->whereNull('taken_at')->update(['collector_id' => null, 'day' => null, 'code' => null]);
        $this->log->add($crew->vendor_id, $by, 'team.stopped', ['person' => $crew->name]);
    }
}
