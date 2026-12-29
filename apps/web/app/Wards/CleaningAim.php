<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * In how many minutes a bed should be clean. The hospital writes it. The newest line counts.
 *
 * @property int $id
 * @property ?int $minutes
 * @property string $made_by
 * @property Carbon $created_at
 */
final class CleaningAim extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['minutes', 'made_by'];

    protected function casts(): array
    {
        return ['minutes' => 'integer'];
    }
}
