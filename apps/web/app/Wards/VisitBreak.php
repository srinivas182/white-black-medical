<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Days on which it is different.
 *
 * @property string $id
 * @property ?string $ward_id
 * @property string $from_day
 * @property string $until_day
 * @property string $words
 * @property string $made_by
 * @property ?Carbon $off_at
 */
final class VisitBreak extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['ward_id', 'from_day', 'until_day', 'words', 'made_by', 'off_at'];

    protected function casts(): array
    {
        return ['from_day' => 'string', 'until_day' => 'string', 'off_at' => 'datetime'];
    }
}
