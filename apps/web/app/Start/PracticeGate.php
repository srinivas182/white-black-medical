<?php

declare(strict_types=1);

namespace App\Start;

use App\Access\Ability;
use App\Centres\Centre;
use App\Tenancy\CentreContext;

/**
 * Practice is a centre of its own with the status "practice". Commands, public links, screens, invoices and the store look only
 * at active centres, so they never see it. Inside, only what stands on this list is open: something new is closed until somebody has looked at it.
 */
final class PracticeGate
{
    private const array OPEN = [
        Ability::SeeActivity, Ability::ManagePrices, Ability::SeePatients, Ability::RegisterPatients, Ability::SeeBills, Ability::MakeBills, Ability::ApproveDiscounts, Ability::CorrectBills, Ability::SeeAllDrawers, Ability::SeeIncome,
        Ability::KeepSafe, Ability::AgreeToDrawers, Ability::SeeDiary, Ability::BookVisits, Ability::PlanDiary, Ability::ReadVisitForms, Ability::GiveCare, Ability::ReadNotes, Ability::WriteNotes, Ability::TreatTeeth, Ability::TestEyes,
        Ability::GiveTherapy, Ability::Counsel, Ability::CareForBirths, Ability::GoRound, Ability::PlanRounds, Ability::SeeQueue, Ability::SeeMessages, Ability::SeeShelf, Ability::KeepShelf, Ability::Dispense, Ability::AnswerCalls, Ability::SeeCalls,
    ];

    /** @var array<string, bool> */
    private array $known = [];

    public function __construct(private readonly CentreContext $context) {}

    public function isHere(): bool
    {
        $id = $this->context->currentCentreId();

        return $id !== null && ($this->known[$id] ??= Centre::query()->whereKey($id)->whereNotNull('practice_of')->exists());
    }

    public function closes(Ability $ability): bool
    {
        return $this->isHere() && ! in_array($ability, self::OPEN, true);
    }
}
