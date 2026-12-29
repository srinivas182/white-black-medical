<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A ward practised a time without network.
 *
 * @property string $id
 * @property string $ward_id
 * @property string $day
 * @property list<string> $people
 * @property list<string> $steps
 * @property ?int $minutes
 * @property string $words
 * @property string $made_by
 * @property string $key
 * @property Carbon $created_at
 */
final class WardDrill extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['ward_id', 'day', 'people', 'steps', 'minutes', 'words', 'made_by', 'key'];

    protected function casts(): array
    {
        return ['day' => 'string', 'people' => 'array', 'steps' => 'array', 'minutes' => 'integer', 'words' => LockedByCentre::class];
    }
}
