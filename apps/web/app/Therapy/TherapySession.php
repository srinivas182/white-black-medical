<?php

declare(strict_types=1);

namespace App\Therapy;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One session. Never changed: a mistake is taken back with a second line.
 *
 * @property string $id
 * @property string $patient_id
 * @property string $plan_id
 * @property string $day
 * @property array{value: ?float, pain: ?int, words: string} $body
 * @property ?string $undoes_id
 * @property ?string $treatment_id
 * @property string $made_by
 */
final class TherapySession extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['patient_id', 'plan_id', 'day', 'body', 'undoes_id', 'treatment_id', 'made_by', 'key'];

    protected $attributes = ['undoes_id' => null, 'treatment_id' => null];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class];
    }
}
