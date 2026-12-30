<?php

declare(strict_types=1);

namespace App\StartDays;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What has to be ready before a department begins. A change is a new list.
 *
 * @property int $id
 * @property 'theatre'|'emergency' $department
 * @property list<array{key: string, words: string}> $lines
 * @property string $made_by
 * @property Carbon $created_at
 */
final class StartList extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'start_lists';

    protected $fillable = ['department', 'lines', 'made_by'];

    protected function casts(): array
    {
        return ['lines' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
