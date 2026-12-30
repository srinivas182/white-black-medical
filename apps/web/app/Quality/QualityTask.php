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
 * @property ?string $risk_id
 * @property ?string $pilot_id Found while a ward worked in two systems
 * @property ?string $practice_id Did not work while a failure was practised
 * @property ?string $line Which line of the walk
 * @property bool $want_photo
 * @property string $look Empty, wait, fine or back
 * @property ?string $looked_by
 * @property ?Carbon $looked_at
 * @property bool $alone Nobody else could look
 * @property Carbon $created_at
 */
final class QualityTask extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'quality_tasks';

    protected $fillable = ['incident_id', 'round_id', 'alarm_id', 'title', 'for_id', 'due_on', 'made_by', 'done_at', 'done_by', 'note', 'ask_on', 'helped', 'key', 'risk_id', 'practice_id', 'pilot_id', 'line', 'want_photo', 'look', 'looked_by', 'looked_at', 'alone'];

    protected $attributes = ['incident_id' => null, 'round_id' => null, 'alarm_id' => null, 'done_at' => null, 'done_by' => null, 'note' => null, 'ask_on' => null, 'helped' => null, 'risk_id' => null, 'practice_id' => null, 'pilot_id' => null, 'line' => null, 'want_photo' => false, 'look' => '', 'looked_by' => null, 'looked_at' => null, 'alone' => false];

    protected function casts(): array
    {
        return ['title' => LockedByCentre::class, 'note' => LockedByCentre::class, 'done_at' => 'datetime', 'helped' => 'boolean', 'want_photo' => 'boolean', 'looked_at' => 'datetime', 'alone' => 'boolean'];
    }
}
