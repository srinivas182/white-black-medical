<?php

declare(strict_types=1);

namespace App\VisitPackages;

use App\Bills\Bill;
use App\Patients\Patient;
use App\Prices\Service;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Visits that a patient has paid ahead. What is left belongs to the patient, not to the centre.
 *
 * @property string $id
 * @property string $patient_id
 * @property string $package_offer_id
 * @property string $service_id
 * @property string $bill_id
 * @property string $name
 * @property int $visits
 * @property int $price_cents Of one visit
 * @property ?Carbon $asked_back_at
 * @property ?Carbon $ended_at
 * @property Carbon $created_at
 * @property Patient $patient
 * @property Service $service
 * @property Bill $bill
 */
final class PatientPackage extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['patient_id', 'package_offer_id', 'service_id', 'bill_id', 'name', 'visits', 'price_cents', 'asked_back_at', 'ended_at'];

    protected $attributes = ['asked_back_at' => null, 'ended_at' => null];

    protected function casts(): array
    {
        return ['name' => LockedByCentre::class, 'visits' => 'integer', 'price_cents' => 'integer', 'asked_back_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<Bill, $this> */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    /** @return HasMany<PackageUse, $this> */
    public function uses(): HasMany
    {
        return $this->hasMany(PackageUse::class)->oldest();
    }

    public function used(): int
    {
        return $this->uses->whereNull('undone_at')->count();
    }

    public function left(): int
    {
        return $this->ended_at === null ? max(0, $this->visits - $this->used()) : 0;
    }

    /** Only what is paid in full can be used. */
    public function paid(): bool
    {
        return $this->bill->creditNote === null && $this->bill->open() <= 0;
    }

    /** @return 'unpaid'|'open'|'used'|'ended' */
    public function state(): string
    {
        return match (true) {
            $this->ended_at !== null => 'ended', ! $this->paid() => 'unpaid', $this->left() === 0 => 'used', default => 'open'
        };
    }
}
