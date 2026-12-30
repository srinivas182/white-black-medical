<?php

declare(strict_types=1);

namespace App\TheatreStock;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * When something happened in the theatre. The newest line of a moment counts, older ones stay.
 *
 * @property int $id
 * @property string $key
 * @property string $case_id
 * @property string $moment room, cut, close or out
 * @property Carbon $at
 * @property string $made_by
 * @property Carbon $created_at
 */
final class TheatreTime extends Model
{
    use BelongsToCentre;

    protected $table = 'theatre_times';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['key', 'case_id', 'moment', 'at', 'made_by'];

    protected function casts(): array
    {
        return ['at' => 'datetime', 'created_at' => 'datetime'];
    }
}
