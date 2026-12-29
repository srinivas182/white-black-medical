<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How long an answer may take, and who is next. The hospital writes it, we have no numbers. The newest line counts.
 *
 * @property int $id
 * @property array{now: int, soon: int, today: int} $minutes
 * @property string $next_name
 * @property string $next_phone
 * @property string $words Who decided it
 * @property string $made_by
 * @property Carbon $created_at
 */
final class WardCallRule extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['minutes', 'next_name', 'next_phone', 'words', 'made_by'];

    protected function casts(): array
    {
        return ['minutes' => 'array'];
    }
}
