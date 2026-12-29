<?php

declare(strict_types=1);

namespace App\StayMedicines;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a doctor signed for a stay, once. Never changed.
 *
 * @phpstan-type Hours array{kind: string, at: list<string>, why: string, most: ?int, gap: ?int}
 * @phpstan-type Details array{name: string, strength: string, form: string, amount: string, spelled: string, way: string, schedule: string, hours: Hours, words: string}
 *
 * @property string $id
 * @property string $stay_id
 * @property string $patient_id
 * @property string $key
 * @property string $made_by
 * @property string $document
 * @property string $signed
 * @property ?array{signature: string, certificate: string, accreditation: string, at: string} $seal
 * @property Carbon $created_at
 */
final class MedicineOrder extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'patient_id', 'key', 'made_by', 'document', 'signed', 'seal'];

    protected $attributes = ['seal' => null];

    protected function casts(): array
    {
        return ['document' => LockedByCentre::class, 'seal' => LockedByCentre::class];
    }
}
