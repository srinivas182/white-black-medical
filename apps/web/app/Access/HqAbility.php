<?php

declare(strict_types=1);

namespace App\Access;

/** What an HQ person may do. HQ never sees inside a centre from here. */
enum HqAbility
{
    case OpenCentres;
    case HandleRequests;
    case ManageSettings;
    case SetWarningLevels;
    case SetPackages;
    case HandleInvoices;
    case HandleStore;
    /** Late orders only. */
    case MoveOrders;
    case HandleHelp;
    case HandleSafety;
    /** New functions go to a few centres first. */
    case HandleUpdates;
    /** Numbers over many centres. */
    case SeeTrends;
    /** Our texts in other languages. */
    case CheckWords;

    public function allowed(string $role): bool
    {
        return in_array($role, match ($this) {
            self::OpenCentres, self::CheckWords => ['hq-super-admin', 'hq-onboarding-and-training'],
            self::ManageSettings, self::SetWarningLevels => ['hq-super-admin'],
            self::SetPackages, self::HandleUpdates => ['hq-super-admin'],
            self::SeeTrends => ['hq-super-admin', 'hq-data-analyst'],
            self::HandleInvoices => ['hq-super-admin', 'hq-finance'],
            self::HandleHelp => ['hq-super-admin', 'hq-support', 'hq-onboarding-and-training'],
            self::HandleSafety => ['hq-super-admin', 'hq-compliance-and-privacy'],
            self::HandleStore => ['hq-super-admin', 'hq-vendor-manager'],
            self::MoveOrders => ['hq-super-admin', 'hq-order-and-delivery-manager'],
            self::HandleRequests => ['hq-super-admin', 'hq-onboarding-and-training', 'hq-country-manager', 'hq-sales'],
        }, true);
    }
}
