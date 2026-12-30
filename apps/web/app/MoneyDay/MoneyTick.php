<?php

declare(strict_types=1);

namespace App\MoneyDay;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something on the list is ready, or not any more.
 *
 * @property int $id
 * @property string $ready
 * @property bool $done
 * @property string $made_by
 * @property Carbon $created_at
 */
final class MoneyTick extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'money_ticks';

    protected $fillable = ['ready', 'done', 'made_by'];

    protected function casts(): array
    {
        return ['done' => 'boolean', 'created_at' => 'datetime'];
    }
}
