<?php

declare(strict_types=1);

namespace App\LabQuality;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something in the laboratory that has to become better: a person, a cause, what we do, and proof that it worked.
 *
 * @property string $id
 * @property int $number
 * @property string $kind correction, late, machine, sample or other
 * @property ?string $test_id
 * @property ?string $result_id
 * @property ?string $machine_id
 * @property ?int $check_id
 * @property ?string $sample_id
 * @property string $title
 * @property string $for_id
 * @property string $due_on
 * @property string $step open, doing, proof or closed
 * @property ?string $cause
 * @property ?string $why
 * @property ?string $what
 * @property ?string $proof
 * @property ?Carbon $done_at
 * @property ?string $done_by
 * @property ?Carbon $closed_at
 * @property ?string $closed_by
 * @property string $made_by
 * @property Carbon $created_at
 */
final class LabFix extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['number', 'kind', 'test_id', 'result_id', 'machine_id', 'check_id', 'sample_id', 'title', 'for_id', 'due_on', 'step', 'cause', 'why', 'what', 'proof', 'done_at', 'done_by', 'closed_at', 'closed_by', 'made_by', 'key'];

    protected $attributes = ['test_id' => null, 'result_id' => null, 'machine_id' => null, 'check_id' => null, 'sample_id' => null, 'step' => 'open', 'cause' => null, 'why' => null, 'what' => null, 'proof' => null, 'done_at' => null, 'done_by' => null, 'closed_at' => null, 'closed_by' => null];

    protected function casts(): array
    {
        return ['number' => 'integer', 'check_id' => 'integer', 'title' => LockedByCentre::class, 'why' => LockedByCentre::class, 'what' => LockedByCentre::class, 'proof' => LockedByCentre::class, 'done_at' => 'datetime', 'closed_at' => 'datetime'];
    }
}
