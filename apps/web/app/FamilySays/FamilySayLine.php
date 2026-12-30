<?php

declare(strict_types=1);

namespace App\FamilySays;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the centre did with it.
 *
 * @property int $id
 * @property string $say_id
 * @property 'look'|'hq'|'answer' $kind
 * @property ?string $words
 * @property ?string $help_id
 * @property string $made_by
 * @property Carbon $created_at
 */
final class FamilySayLine extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['say_id', 'kind', 'words', 'help_id', 'key', 'made_by'];

    protected $attributes = ['words' => null, 'help_id' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
