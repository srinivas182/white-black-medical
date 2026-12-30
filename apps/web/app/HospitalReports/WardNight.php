<?php

declare(strict_types=1);

namespace App\HospitalReports;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How many beds a ward had in one night, and how many were taken at midnight. Written once.
 *
 * @property int $id
 * @property string $ward_id
 * @property string $day
 * @property int $beds
 * @property int $shut
 * @property int $taken
 * @property Carbon $created_at
 */
final class WardNight extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['ward_id', 'day', 'beds', 'shut', 'taken', 'created_at'];

    protected function casts(): array
    {
        return ['day' => 'string', 'beds' => 'integer', 'shut' => 'integer', 'taken' => 'integer', 'created_at' => 'datetime'];
    }
}
