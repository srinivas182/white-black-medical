<?php

declare(strict_types=1);

namespace App\Teeth;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One finding or one work on one tooth. Never changed: a mistake is taken back with a second line.
 *
 * @property string $id
 * @property string $patient_id
 * @property array{tooth: int, what: string, surfaces: list<string>, words: string, settles: list<string>} $about For a line that takes back only the words count
 * @property ?string $undoes_id
 * @property ?string $item_id
 * @property string $made_by
 * @property Carbon $created_at
 */
final class ToothMark extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['patient_id', 'about', 'undoes_id', 'item_id', 'made_by', 'key'];

    protected $attributes = ['undoes_id' => null, 'item_id' => null];

    protected function casts(): array
    {
        return ['about' => LockedByCentre::class];
    }
}
