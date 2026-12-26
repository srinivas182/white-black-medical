<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What happened with a programme. Lines are only added.
 *
 * @property int $id
 * @property string $plan_id
 * @property ?string $step_id
 * @property string $kind started, booklet, done, back, skipped, moved, counted, called, told, phone or ended
 * @property string $words
 * @property string $actor
 * @property Carbon $created_at
 */
final class PlanLine extends Model
{
    use BelongsToCentre;

    protected $table = 'care_plan_lines';

    public const null UPDATED_AT = null;

    protected $fillable = ['plan_id', 'step_id', 'kind', 'words', 'actor'];

    protected $attributes = ['step_id' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'actor' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
