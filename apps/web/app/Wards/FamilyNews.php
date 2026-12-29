<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One piece of news that went to one person.
 *
 * @property string $id
 * @property string $relative_id
 * @property string $stay_id
 * @property string $kind
 * @property ?string $words
 * @property ?string $message_id
 * @property string $made_by
 * @property Carbon $created_at
 */
final class FamilyNews extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['relative_id', 'stay_id', 'kind', 'words', 'message_id', 'made_by'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class];
    }
}
