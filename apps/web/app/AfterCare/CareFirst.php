<?php

declare(strict_types=1);

namespace App\AfterCare;

use App\Care\CareBook;
use App\Centres\Centre;
use App\FirstHour\Arrival;
use App\Patients\Patient;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Updates\Updates;

/** Care comes first. As long as somebody is in an emergency, nobody here asks this person for money. */
final readonly class CareFirst
{
    public const string UPDATE = 'after-care';

    public function __construct(private AfterCareRules $rules, private Updates $updates, private CentreContext $context) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre);
    }

    public function stop(string $patientId): void
    {
        $why = $this->why($patientId);
        $why === null || throw new Refusal($why);
    }

    /** @return ?string Null: nothing stands in the way */
    public function why(string $patientId): ?string
    {
        return $this->waits($patientId) ? Patient::query()->withoutGlobalScope('real')->findOrFail($patientId)->first_name.' is in an emergency now. Care comes first: ask for no money and no medical aid. It opens when the care team has written that the emergency is over.' : null;
    }

    public function waits(string $patientId): bool
    {
        if (! $this->on(Centre::query()->findOrFail($this->context->requireCentreId()))) {
            return false;
        }

        $here = Arrival::query()->whereIn('patient_id', CareBook::filesOf($patientId))->where(fn ($q) => $q->where('state', 'on')->orWhere(fn ($r) => $r->where('state', 'over')->where('ended_at', '>', now()->subDays($this->rules->number('gateDays')))))->get();
        $calm = AfterCare::query()->whereIn('arrival_id', $here->modelKeys())->get()->keyBy('arrival_id');

        return $here->contains(fn (Arrival $a): bool => ! AfterCare::calm($a, $calm->get($a->id)));
    }
}
