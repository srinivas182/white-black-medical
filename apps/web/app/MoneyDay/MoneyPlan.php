<?php

declare(strict_types=1);

namespace App\MoneyDay;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What has to be ready before the first real bill of a stay. A change is a new list.
 *
 * @property int $id
 * @property list<array{key: string, words: string}> $lines
 * @property int $looks
 * @property string $made_by
 * @property Carbon $created_at
 */
final class MoneyPlan extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'money_plans';

    protected $fillable = ['lines', 'looks', 'made_by'];

    protected function casts(): array
    {
        return ['lines' => LockedByCentre::class, 'looks' => 'integer', 'created_at' => 'datetime'];
    }
}
