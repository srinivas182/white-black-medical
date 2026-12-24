<?php

declare(strict_types=1);

namespace App\Access;

/** What a person may do inside a centre. A role that is not listed may not. */
enum Ability
{
    case ManageTeam;
    case SeeActivity;
    case ManagePrices;
    case SeePatients;
    case RegisterPatients;
    case SeeBills;
    case MakeBills;
    case ApproveDiscounts;
    case CorrectBills;
    case SetBills;
    case SeeAllDrawers;
    case AgreeToDrawers;
    case GiveMoneyBack;
    case SeeDiary;
    case BookVisits;
    case PlanDiary;
    case SeeMessages;
    case ManageConnections;

    private const array DESK = ['centre-owner', 'practice-manager', 'receptionist'];

    private const array CARE = [
        'doctor-and-solo-gp', 'clinical-associate', 'nurse', 'midwife', 'paramedic', 'dentist-and-oral-hygienist', 'optometrist',
        'allied-health-therapist', 'counsellor-psychologist-or-social-worker', 'community-health-worker',
    ];

    /** @param  list<string>  $roles */
    public function allowed(array $roles): bool
    {
        return array_intersect($roles, match ($this) {
            self::ManageTeam, self::SeeActivity, self::ManagePrices, self::ApproveDiscounts, self::CorrectBills, self::AgreeToDrawers, self::GiveMoneyBack, self::SeeMessages, self::PlanDiary => ['centre-owner', 'practice-manager'],
            self::SetBills, self::ManageConnections => ['centre-owner'],
            self::SeeAllDrawers => ['centre-owner', 'practice-manager', 'centre-finance'],
            self::MakeBills => [...self::DESK, 'billing-and-claims'],
            self::SeeBills => [...self::DESK, 'billing-and-claims', 'centre-finance'],
            self::SeeDiary, self::BookVisits => [...self::DESK, ...self::CARE],
            self::RegisterPatients => self::DESK,
            self::SeePatients => [...self::DESK, ...self::CARE, 'billing-and-claims'],
        }) !== [];
    }
}
