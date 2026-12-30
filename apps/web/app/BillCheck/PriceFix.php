<?php

declare(strict_types=1);

namespace App\BillCheck;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A price that was typed wrong. After the yes of a second person a new list takes the place of the old one, from the same day on.
 *
 * @property string $id
 * @property string $list_id
 * @property string $item_id
 * @property int $from_cents
 * @property int $cents
 * @property string $words
 * @property string $key
 * @property string $made_by
 * @property string $state asks, yes or no
 * @property ?string $answered_by
 * @property ?Carbon $answered_at
 * @property ?string $no_words
 * @property ?string $new_list_id
 * @property Carbon $created_at
 */
final class PriceFix extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['list_id', 'item_id', 'from_cents', 'cents', 'words', 'key', 'made_by', 'state', 'answered_by', 'answered_at', 'no_words', 'new_list_id'];

    protected $attributes = ['state' => 'asks', 'answered_by' => null, 'answered_at' => null, 'no_words' => null, 'new_list_id' => null];

    protected function casts(): array
    {
        return ['from_cents' => 'integer', 'cents' => 'integer', 'words' => LockedByCentre::class, 'no_words' => LockedByCentre::class, 'answered_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
