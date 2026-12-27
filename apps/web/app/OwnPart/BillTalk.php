<?php

declare(strict_types=1);

namespace App\OwnPart;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A question about a bill, or the answer of the desk. Nobody can change it.
 *
 * @property int $id
 * @property string $bill_id
 * @property string $side patient or centre
 * @property string $words
 * @property string $name
 * @property ?string $staff_id
 * @property string $key
 * @property Carbon $created_at
 */
final class BillTalk extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['bill_id', 'side', 'words', 'name', 'staff_id', 'key'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'name' => LockedByCentre::class];
    }
}
