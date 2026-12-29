<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A phone number for the card that hangs in the ward. Works also when everything else is dark.
 *
 * @property string $id
 * @property string $title
 * @property string $phone
 * @property int $place
 * @property ?Carbon $off_at
 * @property ?string $off_by
 * @property string $made_by
 * @property string $key
 * @property Carbon $created_at
 */
final class WardNumber extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['title', 'phone', 'place', 'off_at', 'off_by', 'made_by', 'key'];

    protected $attributes = ['off_at' => null, 'off_by' => null];

    protected function casts(): array
    {
        return ['place' => 'integer', 'off_at' => 'datetime'];
    }
}
