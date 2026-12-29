<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * When people may visit, in the words of the hospital. The newest line of a ward counts.
 *
 * @property int $id
 * @property ?string $ward_id Null: for all wards without own times
 * @property list<array{days: list<int>, from: string, until: string}> $hours
 * @property ?int $people
 * @property string $words
 * @property string $made_by
 * @property Carbon $created_at
 */
final class VisitTimes extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['ward_id', 'hours', 'people', 'words', 'made_by'];

    protected function casts(): array
    {
        return ['hours' => 'array', 'people' => 'integer'];
    }
}
