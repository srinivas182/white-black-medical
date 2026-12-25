<?php

declare(strict_types=1);

namespace App\Scripts;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * What a doctor filled in about the own registration. We do not check it at the council.
 *
 * @property string $id
 * @property string $staff_member_id
 * @property array{qualification: string, registration: string, practice: string, credential: string} $details
 */
final class Prescriber extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['staff_member_id', 'details'];

    protected function casts(): array
    {
        return ['details' => LockedByCentre::class];
    }

    public static function of(string $staffId): ?self
    {
        return self::query()->where('staff_member_id', $staffId)->first();
    }
}
