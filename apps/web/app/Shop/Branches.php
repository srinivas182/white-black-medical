<?php

declare(strict_types=1);

namespace App\Shop;

use App\Buying\BranchDesk;
use App\Buying\Order;
use App\Buying\OrderRules;
use App\Refusal;

/** Opens, changes and closes branches of a vendor. */
final readonly class Branches
{
    public function __construct(private VendorLog $log, private OrderRules $rules, private BranchDesk $desk, private StockBook $stock) {}

    /** @param  array{name: string, town: string, phone: string, places: list<string>}  $data */
    public function save(Vendor $vendor, ?Branch $branch, array $data, VendorMember $by): Branch
    {
        // Two people at the same moment: the second one waits.
        Vendor::query()->lockForUpdate()->findOrFail($vendor->id);

        if ($vendor->branches()->whereRaw('lower(name) = lower(?)', [$data['name']])->when($branch, fn ($q, Branch $b) => $q->whereKeyNot($b->id))->exists()) {
            throw new Refusal('You have a branch with this name already.');
        }

        if ($branch === null && $vendor->branches()->count() >= $this->rules->number('mostBranches')) {
            throw new Refusal('There is no room for more branches. Write to us.');
        }

        $new = $branch === null;
        $branch ??= new Branch(['vendor_id' => $vendor->id]);
        $branch->fill($data)->save();
        $this->log->add($vendor->id, $by, $new ? 'branch.added' : 'branch.changed', ['branch' => $branch->name]);

        return $branch;
    }

    /** Closed: gets no orders. What waits there goes on, what lies there stays in the book. */
    public function turn(Branch $branch, bool $open, VendorMember $by): void
    {
        $branch->update(['open' => $open]);
        $this->log->add($branch->vendor_id, $by, $open ? 'branch.opened' : 'branch.closed', ['branch' => $branch->name]);
        $open || Order::query()->where('branch_id', $branch->id)->whereIn('stage', ['sent', 'accepted'])->get()->each(fn (Order $o) => $this->desk->pass($o, 'The branch is closed', $by));
        $this->stock->tellAll($branch);
    }

    public function hours(Vendor $vendor, int $hours, VendorMember $by): void
    {
        $vendor->update(['branch_hours' => $hours]);
        $this->log->add($vendor->id, $by, 'branch.hours', ['hours' => (string) $hours]);
    }
}
