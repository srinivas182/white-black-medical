<?php

declare(strict_types=1);

namespace App\OwnStart;

use App\Access\Ability;
use App\Centres\Centre;
use App\Tenancy\CentreContext;

/**
 * A centre that nobody of HQ has checked has the status "trying". Commands, public links, messages and invoices look only at active centres,
 * so they never see it. Inside, only the set-up is open: no patient, no colleague, no message. Something new is closed until somebody has looked at it.
 */
final class TryingGate
{
    public const string STATUS = 'trying';

    private const array OPEN = [Ability::ManagePrices, Ability::SeeBills, Ability::SetBills, Ability::SeeDiary, Ability::PlanDiary, Ability::SeeActivity];

    /** Method and address. Everything else goes back to the first page. */
    private const array PAGES = [
        'GET' => ['centre/begin', 'centre/prices', 'centre/diary/plan', 'centre/bills', 'centre/activity', 'centre/practice'],
        'POST' => ['centre/begin/numbers', 'centre/prices/starter', 'centre/prices/services', 'centre/prices/services/*', 'centre/prices/raise'],
        'PUT' => ['centre/prices/services/*', 'centre/prices/vat', 'centre/diary/plan/*', 'centre/bills/settings'],
    ];

    /** @var array<string, bool> */
    private array $known = [];

    public function __construct(private readonly CentreContext $context) {}

    public function isHere(): bool
    {
        $id = $this->context->currentCentreId();

        return $id !== null && ($this->known[$id] ??= Centre::query()->whereKey($id)->where('status', self::STATUS)->exists());
    }

    public function closes(Ability $ability): bool
    {
        return $this->isHere() && ! in_array($ability, self::OPEN, true);
    }

    public static function mayGo(string $method, string $path): bool
    {
        return str($path)->is(self::PAGES[$method === 'HEAD' ? 'GET' : $method] ?? []);
    }

    /** After HQ has opened it in this same moment. */
    public function forget(): void
    {
        $this->known = [];
    }
}
