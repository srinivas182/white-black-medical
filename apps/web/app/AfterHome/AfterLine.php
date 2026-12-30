<?php

declare(strict_types=1);

namespace App\AfterHome;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One thing that happened after going home, or for it. Never changed.
 *
 * @property int $id
 * @property string $stay_id
 * @property string $key
 * @property string $kind asked, said, called, missed, seen, stop, thing or step
 * @property array<string, mixed> $body
 * @property string $by
 * @property ?string $staff_id
 * @property Carbon $created_at
 */
final class AfterLine extends Model
{
    use BelongsToCentre;

    protected $table = 'after_lines';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'key', 'kind', 'body', 'by', 'staff_id'];

    protected $attributes = ['staff_id' => null];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'by' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
