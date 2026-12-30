<?php

declare(strict_types=1);

namespace App\MoneyDay;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What somebody read from the card machine or the bank for one day.
 *
 * @property int $id
 * @property string $day
 * @property string $way card or bank
 * @property int $cents
 * @property string $made_by
 * @property Carbon $created_at
 */
final class MoneyRead extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'money_reads';

    protected $fillable = ['day', 'way', 'cents', 'made_by'];

    protected function casts(): array
    {
        return ['cents' => 'integer', 'created_at' => 'datetime'];
    }
}
