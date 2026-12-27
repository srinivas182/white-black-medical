<?php

declare(strict_types=1);

namespace App\FollowUps;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What happened to one follow-up. Nobody can change a line.
 *
 * @property int $id
 * @property string $follow_id
 * @property string $words
 * @property string $actor
 * @property Carbon $created_at
 */
final class FollowLine extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['follow_id', 'words', 'actor'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'actor' => LockedByCentre::class];
    }
}
