<?php

declare(strict_types=1);

namespace App\Inspections;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Chosen parts of one file for one inspection, as a copy of that moment.
 *
 * @property string $id
 * @property string $inspection_id
 * @property string $patient_id
 * @property int $number
 * @property list<string> $parts
 * @property string $from
 * @property string $until
 * @property string $why
 * @property bool $named
 * @property ?string $quiet
 * @property string $state wanted, ready, no or off
 * @property ?array{who: string, entries: list<array{day: string, title: string, lines: list<string>}>, left: int} $body
 * @property string $asked_by
 * @property ?string $done_by
 * @property ?Carbon $done_at
 * @property Carbon $created_at
 */
final class InspectionFile extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'inspection_files';

    protected $fillable = ['inspection_id', 'patient_id', 'number', 'parts', 'from', 'until', 'why', 'named', 'quiet', 'state', 'body', 'asked_by', 'done_by', 'done_at'];

    protected function casts(): array
    {
        return ['parts' => 'array', 'why' => LockedByCentre::class, 'body' => LockedByCentre::class, 'named' => 'boolean', 'number' => 'integer', 'done_at' => 'datetime'];
    }
}
