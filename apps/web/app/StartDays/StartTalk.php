<?php

declare(strict_types=1);

namespace App\StartDays;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The short talk of a day: is anything not safe?
 *
 * @property string $id
 * @property 'theatre'|'emergency' $department
 * @property string $day
 * @property string $words
 * @property string $made_by
 * @property Carbon $created_at
 */
final class StartTalk extends Model
{
    use BelongsToCentre;
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'start_talks';

    protected $fillable = ['id', 'department', 'day', 'words', 'made_by'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
