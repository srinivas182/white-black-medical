<?php

declare(strict_types=1);

namespace App\BillCheck;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the other system calls a thing of ours. The newest one counts.
 *
 * @property int $id
 * @property string $words
 * @property ?string $item_id
 * @property string $made_by
 * @property Carbon $created_at
 */
final class BillName extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['words', 'item_id', 'made_by'];

    protected $attributes = ['item_id' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
