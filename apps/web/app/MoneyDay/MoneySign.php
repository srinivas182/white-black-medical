<?php

declare(strict_types=1);

namespace App\MoneyDay;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One of two people who looked before the first bill.
 *
 * @property int $id
 * @property string $print
 * @property string $words
 * @property string $name
 * @property string $made_by
 * @property Carbon $created_at
 */
final class MoneySign extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'money_signs';

    protected $fillable = ['print', 'words', 'name', 'made_by'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
