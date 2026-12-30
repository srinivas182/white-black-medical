<?php

declare(strict_types=1);

namespace App\MoneyDay;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A person said that the first real bill may be closed.
 *
 * @property int $id
 * @property string $print
 * @property string $made_by
 * @property Carbon $created_at
 */
final class MoneyBegin extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'money_begins';

    protected $fillable = ['print', 'made_by'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
