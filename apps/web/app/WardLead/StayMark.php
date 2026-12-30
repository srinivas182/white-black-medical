<?php

declare(strict_types=1);

namespace App\WardLead;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How much care somebody needs, or a risk that a person has seen. Never changed: the newest counts.
 *
 * @property int $id
 * @property string $stay_id
 * @property string $rule_id
 * @property string $root_id
 * @property string $kind level, on, look or off
 * @property ?string $level
 * @property ?string $words
 * @property string $made_by
 * @property Carbon $created_at
 */
final class StayMark extends Model
{
    use BelongsToCentre;

    protected $table = 'stay_marks';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'rule_id', 'root_id', 'kind', 'level', 'words', 'key', 'made_by'];

    protected $attributes = ['level' => null, 'words' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
