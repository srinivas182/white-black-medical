<?php

declare(strict_types=1);

namespace App\Scripts;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A pharmacist asks the doctor about one prescription.
 *
 * @property string $id
 * @property string $prescription_id
 * @property array{words: string, pharmacy: string, pharmacist: string, phone: string} $details
 * @property ?string $answer
 * @property ?string $answered_by
 * @property ?Carbon $answered_at
 * @property Carbon $created_at
 * @property Prescription $prescription
 */
final class ScriptQuestion extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['prescription_id', 'details', 'answer', 'answered_by', 'answered_at', 'key'];

    protected $attributes = ['answer' => null, 'answered_by' => null, 'answered_at' => null];

    protected function casts(): array
    {
        return ['details' => LockedByCentre::class, 'answer' => LockedByCentre::class, 'answered_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<Prescription, $this> */
    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }
}
