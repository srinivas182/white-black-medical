<?php

declare(strict_types=1);

namespace App\StartDays;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Ready, or not any more.
 *
 * @property int $id
 * @property 'theatre'|'emergency' $department
 * @property string $ready
 * @property bool $done
 * @property string $made_by
 * @property Carbon $created_at
 */
final class StartTick extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'start_ticks';

    protected $fillable = ['department', 'ready', 'done', 'made_by'];

    protected function casts(): array
    {
        return ['done' => 'boolean', 'created_at' => 'datetime'];
    }
}
