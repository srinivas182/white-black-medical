<?php

declare(strict_types=1);

namespace App\MoneyDay;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A day of money. One line says why something is different, one closes it.
 *
 * @property int $id
 * @property string $day
 * @property string $print
 * @property int $off_cents
 * @property ?string $why
 * @property bool $agrees
 * @property string $made_by
 * @property Carbon $created_at
 */
final class MoneyClose extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'money_days';

    protected $fillable = ['day', 'print', 'off_cents', 'why', 'agrees', 'made_by'];

    protected function casts(): array
    {
        return ['off_cents' => 'integer', 'why' => LockedByCentre::class, 'agrees' => 'boolean', 'created_at' => 'datetime'];
    }
}
