<?php

declare(strict_types=1);

namespace App\MoneyDay;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Why the bill of a stay waits, and who can help. The newest one counts.
 *
 * @property int $id
 * @property string $stay_id
 * @property string $why
 * @property ?string $who
 * @property ?string $until_on
 * @property string $made_by
 * @property Carbon $created_at
 */
final class BillWait extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'bill_waits';

    protected $fillable = ['stay_id', 'why', 'who', 'until_on', 'made_by'];

    protected function casts(): array
    {
        return ['why' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
