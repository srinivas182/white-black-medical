<?php

declare(strict_types=1);

namespace App\Collecting;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A bag went from one person to the next. Two names, a time, and how warm it was. Nobody can change it.
 *
 * @property int $id
 * @property string $bag_id
 * @property string $step out, carry or lab
 * @property string $giver
 * @property string $taker
 * @property ?float $degrees
 * @property ?string $no_temp
 * @property ?float $low
 * @property ?float $high
 * @property string $warmth
 * @property ?string $by_id
 * @property Carbon $created_at
 */
final class BagHand extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'lab_hands';

    protected $fillable = ['bag_id', 'key', 'step', 'giver', 'taker', 'degrees', 'no_temp', 'low', 'high', 'warmth', 'by_id'];

    protected function casts(): array
    {
        return ['giver' => LockedByCentre::class, 'taker' => LockedByCentre::class, 'degrees' => 'float', 'low' => 'float', 'high' => 'float'];
    }
}
