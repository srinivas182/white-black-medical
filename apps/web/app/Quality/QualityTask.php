<?php

declare(strict_types=1);

namespace App\Quality;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something to change, with a person and a day.
 *
 * @property string $id
 * @property ?string $incident_id
 * @property ?string $round_id
 * @property ?string $alarm_id
 * @property string $title
 * @property string $for_id
 * @property string $due_on
 * @property string $made_by
 * @property ?Carbon $done_at
 * @property ?string $done_by
 * @property ?string $note
 * @property ?string $ask_on
 * @property ?bool $helped
 */
final class QualityTask extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'quality_tasks';

    protected $fillable = ['incident_id', 'round_id', 'alarm_id', 'title', 'for_id', 'due_on', 'made_by', 'done_at', 'done_by', 'note', 'ask_on', 'helped', 'key'];

    protected $attributes = ['incident_id' => null, 'round_id' => null, 'alarm_id' => null, 'done_at' => null, 'done_by' => null, 'note' => null, 'ask_on' => null, 'helped' => null];

    protected function casts(): array
    {
        return ['title' => LockedByCentre::class, 'note' => LockedByCentre::class, 'done_at' => 'datetime', 'helped' => 'boolean'];
    }
}
