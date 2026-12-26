<?php

declare(strict_types=1);

namespace App\Lab;

use App\Patients\Patient;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One tube, from the order until the laboratory has it.
 *
 * @property string $id
 * @property string $order_id
 * @property string $patient_id
 * @property string $lab_id
 * @property list<string> $tests
 * @property ?list<string> $test_ids Null: ordered before 2027.6
 * @property ?string $check_way said, paper or other
 * @property string $tube
 * @property string $keep
 * @property ?int $hours
 * @property string $state wait, label, taken, sent, here, refused, lost or off
 * @property ?string $code
 * @property bool $sticker
 * @property list<string> $old_codes
 * @property ?string $checked_by
 * @property ?Carbon $checked_at
 * @property ?string $taken_by
 * @property ?Carbon $taken_at
 * @property ?Carbon $due_at
 * @property ?string $bag_id
 * @property ?Carbon $here_at
 * @property ?string $refusal
 * @property ?string $problem
 * @property ?Carbon $ended_at
 * @property bool $settled
 * @property ?string $replaces_id
 * @property LabOrder $order
 * @property LabPlace $lab
 * @property Patient $patient
 * @property ?LabBag $bag
 * @property Carbon $created_at
 */
final class LabSample extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'lab_samples';

    protected $fillable = ['order_id', 'patient_id', 'lab_id', 'tests', 'test_ids', 'check_way', 'tube', 'keep', 'hours', 'state', 'code', 'sticker', 'old_codes', 'checked_by', 'checked_at', 'taken_by', 'taken_at', 'due_at', 'bag_id', 'here_at', 'refusal', 'problem', 'ended_at', 'settled', 'replaces_id'];

    protected $attributes = ['state' => 'wait', 'old_codes' => '[]', 'test_ids' => null, 'check_way' => null, 'sticker' => false, 'settled' => false];

    /** The laboratory wanted it before now. */
    public function isLate(int $waitDays): bool
    {
        return match ($this->state) {
            'wait', 'label' => $this->created_at->lt(now()->subDays($waitDays)),
            'taken' => $this->due_at !== null && $this->due_at->isPast(),
            'sent' => ($this->due_at !== null && $this->due_at->isPast()) || $this->bag?->expected_at->isPast() === true,
            default => false,
        };
    }

    protected function casts(): array
    {
        return ['tests' => LockedByCentre::class, 'problem' => LockedByCentre::class, 'old_codes' => 'array', 'test_ids' => 'array', 'sticker' => 'boolean', 'settled' => 'boolean', 'hours' => 'integer', 'checked_at' => 'datetime', 'taken_at' => 'datetime', 'due_at' => 'datetime', 'here_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<LabOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(LabOrder::class, 'order_id');
    }

    /** @return BelongsTo<LabBag, $this> */
    public function bag(): BelongsTo
    {
        return $this->belongsTo(LabBag::class, 'bag_id');
    }

    /** @return BelongsTo<LabPlace, $this> */
    public function lab(): BelongsTo
    {
        return $this->belongsTo(LabPlace::class, 'lab_id');
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }
}
