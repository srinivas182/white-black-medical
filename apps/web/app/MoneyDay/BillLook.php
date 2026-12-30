<?php

declare(strict_types=1);

namespace App\MoneyDay;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A second person has looked at one of the first bills.
 *
 * @property int $id
 * @property string $final_id
 * @property bool $fine
 * @property ?string $words
 * @property string $made_by
 * @property Carbon $created_at
 */
final class BillLook extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'bill_looks';

    protected $fillable = ['final_id', 'fine', 'words', 'made_by'];

    protected function casts(): array
    {
        return ['fine' => 'boolean', 'words' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
