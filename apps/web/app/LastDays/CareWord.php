<?php

declare(strict_types=1);

namespace App\LastDays;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A wish of the patient, or a decision of a doctor and what became of it. Never changed.
 *
 * @property int $id
 * @property string $stay_id
 * @property string $key
 * @property 'wish'|'decision'|'agree'|'off' $kind
 * @property array<string, mixed> $body
 * @property string $staff_id
 * @property Carbon $created_at
 */
final class CareWord extends Model
{
    use BelongsToCentre;

    protected $table = 'care_words';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'key', 'kind', 'body', 'staff_id'];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
