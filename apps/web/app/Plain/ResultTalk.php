<?php

declare(strict_types=1);

namespace App\Plain;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A question of a patient about one result, or the answer. Nobody can change a line.
 *
 * @property int $id
 * @property string $work_id
 * @property string $letter_id
 * @property string $side
 * @property string $way
 * @property string $words
 * @property string $name
 * @property ?string $staff_id
 * @property ?int $waited
 * @property Carbon $created_at
 */
final class ResultTalk extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['work_id', 'letter_id', 'side', 'way', 'words', 'name', 'staff_id', 'key', 'waited'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'name' => LockedByCentre::class, 'waited' => 'integer'];
    }
}
