<?php

declare(strict_types=1);

namespace App\HospitalReports;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the hospital wants to reach. We propose no number. The newest counts.
 *
 * @property int $id
 * @property string $kind bed or going
 * @property ?int $minutes
 * @property string $made_by
 * @property Carbon $created_at
 */
final class HospitalGoal extends Model
{
    use BelongsToCentre;

    public const array KINDS = ['bed', 'going'];

    public const ?string UPDATED_AT = null;

    protected $fillable = ['kind', 'minutes', 'made_by'];

    protected function casts(): array
    {
        return ['minutes' => 'integer', 'created_at' => 'datetime'];
    }

    public static function now(string $kind): ?int
    {
        return self::query()->where('kind', $kind)->orderByDesc('id')->first()?->minutes;
    }
}
