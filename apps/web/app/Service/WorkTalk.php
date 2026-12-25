<?php

declare(strict_types=1);

namespace App\Service;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Delivery\CrewMember;
use App\Messages\Messenger;
use App\Shop\Vendor;
use App\Shop\VendorLog;
use App\Shop\VendorMember;
use App\Tenancy\CentreContext;

/** Tells both sides about work, loans and quotes, and writes it into the own log of each. The vendor never reads who asked. */
final readonly class WorkTalk
{
    public function __construct(private ActivityLog $log, private VendorLog $vendorLog, private Messenger $messenger, private CentreContext $context) {}

    /** @param  array<string, string>  $details */
    public function step(string $centreId, string $centreName, Vendor $vendor, StaffMember|VendorMember|CrewMember|null $by, string $action, array $details): void
    {
        $ofVendor = $by instanceof VendorMember || $by instanceof CrewMember;
        $this->context->run($centreId, fn () => $by instanceof StaffMember ? $this->log->centre($by, $action, [...$details, 'vendor' => $vendor->name]) : $this->log->centre(null, $action, [...$details, 'vendor' => $vendor->name], $vendor->name));
        $this->vendorLog->add($vendor->id, $ofVendor ? $by : null, $action, [...$details, 'centre' => $centreName], $by instanceof StaffMember ? $centreName : null);
    }

    /** @param  list<?string>  $people  Staff who have to do with it */
    public function toCentre(string $centreId, string $centreName, array $people, WorkNews $news, int $number, string $link): void
    {
        $this->context->run($centreId, function () use ($centreName, $people, $news, $number, $link): void {
            foreach (StaffMember::query()->where('status', 'active')->whereKey(array_values(array_unique(array_filter($people))))->get() as $person) {
                $this->messenger->toStaff('work_news', ['centre' => $centreName, 'number' => (string) $number, 'news' => $news->value, 'link' => $link], $person->phone);
            }
        });
    }

    /**
     * Only whose work it is. With a branch: its people, and head office when it has none.
     *
     * @param  list<string>  $roles
     */
    public function toVendor(Vendor $vendor, array $roles, WorkNews $news, int $number, ?string $branch = null, ?string $only = null): void
    {
        $all = $vendor->members()->where('status', 'active')->get();
        $people = $only === null ? collect() : $all->where('id', $only);
        $people->isEmpty() && $branch !== null && $people = $all->where('branch_id', $branch);
        $people->isEmpty() && $people = $all->whereNull('branch_id')->whereIn('role', $roles);

        foreach ($people as $member) {
            $this->messenger->fromHq('work_news', ['centre' => $vendor->name, 'number' => (string) $number, 'news' => $news->value, 'link' => route('sign-in')], $member->phone, "vendor:{$vendor->id}");
        }
    }
}
