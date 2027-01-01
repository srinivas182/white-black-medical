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
    /** On call: take alarms, day and night. */
    case KeepRunning;
    /** Our texts in other languages. */
    case CheckWords;
    /** What has to be true before a centre opens in a country. */
    case KeepCountries;
    /** What a cell costs, and how full it is. */
    case SeeCosts;
    /** Companies that bring centres, and what is agreed with them. */
    case KeepPartners;
    /** The public website and the words of the packages. */
    case WriteWebsite;

    public function allowed(string $role): bool
    {
        return in_array($role, match ($this) {
            self::OpenCentres, self::CheckWords => ['hq-super-admin', 'hq-onboarding-and-training'],
            self::ManageSettings, self::SetWarningLevels => ['hq-super-admin'],
            self::SetPackages, self::HandleUpdates => ['hq-super-admin'],
            self::KeepRunning => ['hq-super-admin', 'hq-support'],
            self::SeeTrends => ['hq-super-admin', 'hq-data-analyst'],
            self::HandleInvoices, self::SeeCosts => ['hq-super-admin', 'hq-finance'],
            self::HandleHelp => ['hq-super-admin', 'hq-support', 'hq-onboarding-and-training'],
            self::HandleSafety => ['hq-super-admin', 'hq-compliance-and-privacy'],
            self::HandleStore => ['hq-super-admin', 'hq-vendor-manager'],
            self::MoveOrders => ['hq-super-admin', 'hq-order-and-delivery-manager'],
            self::KeepCountries => ['hq-super-admin', 'hq-country-manager'],
            self::KeepPartners, self::WriteWebsite => ['hq-super-admin', 'hq-country-manager', 'hq-sales'],
            self::HandleRequests => ['hq-super-admin', 'hq-onboarding-and-training', 'hq-country-manager', 'hq-sales'],
        }, true);
    }

    /** For the list of who may do what. A new one without words stops here. */
    public function words(): string
    {
        return match ($this) {
            self::OpenCentres => 'Open centres', self::HandleRequests => 'Handle requests', self::ManageSettings => 'Change settings and keys', self::SetWarningLevels => 'Set warning levels', self::SetPackages => 'Set packages and prices',
            self::HandleInvoices => 'Handle invoices', self::HandleStore => 'Handle the store', self::MoveOrders => 'Move late orders', self::HandleHelp => 'Answer help', self::HandleSafety => 'Handle safety and breaches',
            self::HandleUpdates => 'Switch new functions on', self::SeeTrends => 'See numbers over many centres', self::CheckWords => 'Handle languages',
            self::KeepRunning => 'Take alarms', self::KeepCountries => 'Prepare countries', self::SeeCosts => 'See what the hosting costs',
            self::KeepPartners => 'Look after partners', self::WriteWebsite => 'Write the website',
        };
    }
}
