<?php

declare(strict_types=1);

namespace App\Matching;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody said: the money of this day is at the bank. Nobody can change it.
 *
 * @property int $id
 * @property string $day
 * @property int $cents
 * @property string $by_id
 * @property Carbon $created_at
 */
final class BankDay extends Model
{
    use BelongsToCentre;

    public const null UPDATED_AT = null;

    protected $table = 'bank_days';

    protected $fillable = ['day', 'cents', 'by_id'];

    protected function casts(): array
    {
        return ['cents' => 'integer'];
    }
}
