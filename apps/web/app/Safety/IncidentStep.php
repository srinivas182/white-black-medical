<?php

declare(strict_types=1);

namespace App\Safety;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $incident_id
 * @property ?string $key Null: written by the centre
 * @property ?string $title
 * @property Carbon $due_at
 * @property ?string $done_by
 * @property ?Carbon $done_at
 * @property ?string $note
 */
final class IncidentStep extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['incident_id', 'key', 'title', 'due_at', 'done_by', 'done_at', 'note'];

    protected $attributes = ['key' => null, 'title' => null, 'done_by' => null, 'done_at' => null, 'note' => null];

    protected function casts(): array
    {
        return ['title' => LockedByCentre::class, 'note' => LockedByCentre::class, 'due_at' => 'datetime', 'done_at' => 'datetime'];
    }
}
