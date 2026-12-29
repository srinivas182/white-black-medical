<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the medical aid said about a stay. A person wrote it down. Nobody can change it: something new is a new line.
 *
 * @property int $id
 * @property string $admission_id
 * @property string $state asked, yes, part or no
 * @property ?string $number
 * @property ?string $until_day
 * @property ?int $days
 * @property ?string $said_by
 * @property ?string $words
 * @property ?string $place For which kind of ward
 * @property string $made_by
 * @property Carbon $created_at
 */
final class StayPermission extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['admission_id', 'state', 'number', 'until_day', 'days', 'said_by', 'words', 'place', 'made_by', 'key'];

    protected function casts(): array
    {
        return ['number' => LockedByCentre::class, 'until_day' => 'string', 'days' => 'integer', 'said_by' => LockedByCentre::class, 'words' => LockedByCentre::class, 'place' => LockedByCentre::class];
    }
}
