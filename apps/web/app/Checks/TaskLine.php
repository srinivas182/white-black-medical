<?php

declare(strict_types=1);

namespace App\Checks;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What happened to a task. Nobody can change it.
 *
 * @property int $id
 * @property string $task_id
 * @property string $words
 * @property string $by_id
 * @property Carbon $created_at
 */
final class TaskLine extends Model
{
    use BelongsToCentre;

    public const null UPDATED_AT = null;

    protected $table = 'quality_task_lines';

    protected $fillable = ['task_id', 'words', 'by_id'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class];
    }
}
