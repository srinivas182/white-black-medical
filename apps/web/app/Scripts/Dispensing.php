<?php

declare(strict_types=1);

namespace App\Scripts;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One time that a pharmacy gave one medicine. In the words of the pharmacist, who has no account here yet.
 *
 * @property string $id
 * @property string $prescription_id
 * @property int $item
 * @property array{amount: string, pharmacy: string, pharmacist: string, registration: string, note: string} $details
 * @property Carbon $created_at
 */
final class Dispensing extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['prescription_id', 'item', 'details', 'key'];

    protected function casts(): array
    {
        return ['details' => LockedByCentre::class, 'item' => 'integer', 'created_at' => 'datetime'];
    }
}
