<?php

declare(strict_types=1);

namespace App\Checks;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Words and a photo for one line of a walk, or the proof that something is repaired.
 *
 * @property string $id
 * @property ?string $round_id
 * @property ?string $task_id
 * @property ?string $line
 * @property ?string $words
 * @property bool $photo
 * @property string $by_id
 * @property ?Carbon $gone_at
 * @property ?string $gone_by
 * @property ?string $gone_why
 * @property Carbon $created_at
 */
final class Mark extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $table = 'quality_marks';

    protected $fillable = ['round_id', 'task_id', 'line', 'words', 'photo', 'by_id', 'gone_at', 'gone_by', 'gone_why'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'gone_why' => LockedByCentre::class, 'photo' => 'boolean', 'gone_at' => 'datetime'];
    }
}
