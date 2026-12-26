<?php

declare(strict_types=1);

namespace App\Start;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How far a centre is with its set-up. HQ reads this, so nothing about a person may ever stand here.
 *
 * @property string $for_centre_id
 * @property list<string> $done
 * @property list<string> $skipped
 * @property int $patients
 * @property Carbon $moved_at
 * @property ?Carbon $seen_at
 * @property ?Carbon $ready_at
 * @property ?string $note
 * @property ?string $next_on
 * @property ?string $noted_by
 */
final class CentreStart extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'for_centre_id';

    protected $keyType = 'string';

    protected $fillable = ['for_centre_id', 'done', 'skipped', 'patients', 'moved_at', 'seen_at', 'ready_at', 'note', 'next_on', 'noted_by'];

    protected $attributes = ['done' => '[]', 'skipped' => '[]', 'patients' => 0, 'seen_at' => null, 'ready_at' => null, 'note' => null, 'next_on' => null, 'noted_by' => null];

    protected function casts(): array
    {
        return ['done' => 'array', 'skipped' => 'array', 'patients' => 'integer', 'moved_at' => 'datetime', 'seen_at' => 'datetime', 'ready_at' => 'datetime'];
    }
}
