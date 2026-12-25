<?php

declare(strict_types=1);

namespace App\Safety;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A look at a file that somebody should ask about. It is a question, not an accusation.
 *
 * @property string $id
 * @property string $staff_member_id
 * @property ?string $patient_id Null: about many files
 * @property string $day
 * @property int $looks
 * @property list<string> $reasons
 * @property string $state open, fine or incident
 * @property ?string $note
 * @property ?string $checked_by
 * @property ?Carbon $checked_at
 */
final class LookFlag extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['staff_member_id', 'patient_id', 'day', 'looks', 'reasons', 'state', 'note', 'checked_by', 'checked_at'];

    protected $attributes = ['patient_id' => null, 'state' => 'open', 'note' => null, 'checked_by' => null, 'checked_at' => null];

    protected function casts(): array
    {
        return ['reasons' => 'array', 'looks' => 'integer', 'note' => LockedByCentre::class, 'checked_at' => 'datetime'];
    }
}
