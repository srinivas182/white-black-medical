<?php

declare(strict_types=1);

namespace App\WardPlan;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something is ready on a ward, or not any more.
 *
 * @property int $id
 * @property string $ward_id
 * @property string $ready
 * @property bool $done
 * @property string $made_by
 * @property Carbon $created_at
 */
final class ReadyTick extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'ward_ready_ticks';

    protected $fillable = ['ward_id', 'ready', 'done', 'made_by'];

    protected function casts(): array
    {
        return ['done' => 'boolean', 'created_at' => 'datetime'];
    }
}
