<?php

declare(strict_types=1);

namespace App\TheatreStock;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How the hospital counts the time of its theatre. The newest one counts.
 *
 * @property int $id
 * @property string $key
 * @property ?string $stay_item_id
 * @property ?string $since
 * @property ?string $till
 * @property ?int $step
 * @property ?int $least
 * @property string $made_by
 * @property Carbon $created_at
 */
final class TheatreTimeRule extends Model
{
    use BelongsToCentre;

    protected $table = 'theatre_time_rules';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['key', 'stay_item_id', 'since', 'till', 'step', 'least', 'made_by'];

    protected function casts(): array
    {
        return ['step' => 'integer', 'least' => 'integer', 'created_at' => 'datetime'];
    }

    public static function now(): ?self
    {
        return self::query()->orderByDesc('id')->first();
    }
}
