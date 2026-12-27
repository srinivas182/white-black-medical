<?php

declare(strict_types=1);

namespace App\Inspections;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something that is not right. The words stay as they were written.
 *
 * @property string $id
 * @property string $inspection_id
 * @property string $key
 * @property int $number
 * @property string $subject
 * @property string $weight now, must or tip
 * @property string $words
 * @property bool $by_inspector
 * @property string $due_on
 * @property ?string $for_id
 * @property string $state open, done or closed
 * @property ?string $proof
 * @property ?string $done_by
 * @property ?string $done_on
 * @property ?Carbon $closed_at
 * @property ?bool $closed_by_inspector
 * @property Carbon $created_at
 */
final class InspectionFinding extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'inspection_findings';

    protected $fillable = ['inspection_id', 'key', 'number', 'subject', 'weight', 'words', 'by_inspector', 'due_on', 'for_id', 'state', 'proof', 'done_by', 'done_on', 'closed_at', 'closed_by_inspector'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'proof' => LockedByCentre::class, 'by_inspector' => 'boolean', 'closed_by_inspector' => 'boolean', 'number' => 'integer', 'closed_at' => 'datetime'];
    }
}
