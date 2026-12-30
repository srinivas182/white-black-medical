<?php

declare(strict_types=1);

namespace App\WardPlan;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What has to be ready before a ward begins. The same for every ward. A change is a new list.
 *
 * @property int $id
 * @property list<array{key: string, words: string}> $lines
 * @property string $made_by
 * @property Carbon $created_at
 */
final class ReadyList extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'ward_ready_lists';

    protected $fillable = ['lines', 'made_by'];

    protected function casts(): array
    {
        return ['lines' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
