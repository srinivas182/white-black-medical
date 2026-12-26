<?php

declare(strict_types=1);

namespace App\HomeCare;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One tap of who helps. Never changed: a wrong tap gets a newer line, and the newest one counts.
 *
 * @property int $id
 * @property string $help_id
 * @property string $task_id
 * @property string $key
 * @property string $day
 * @property string $time
 * @property string $state done or not
 * @property ?string $note
 * @property Carbon $at When it was tapped
 * @property Carbon $created_at
 */
final class HomeTick extends Model
{
    public const null UPDATED_AT = null;

    protected $fillable = ['help_id', 'task_id', 'key', 'day', 'time', 'state', 'note', 'at'];

    protected function casts(): array
    {
        return ['note' => 'encrypted', 'at' => 'datetime', 'created_at' => 'datetime'];
    }
}
