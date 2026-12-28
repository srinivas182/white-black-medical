<?php

declare(strict_types=1);

namespace App\LabTrial;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The own laboratory beside the system of before.
 *
 * @property string $id
 * @property string $system
 * @property string $from_on
 * @property string $to_on
 * @property int $least
 * @property array<string, string> $names What the other system calls our tests and words
 * @property string $made_by
 * @property ?Carbon $ended_at
 * @property ?string $ended_by
 * @property ?Carbon $stopped_at
 * @property ?string $stopped_by
 * @property ?string $why
 * @property Carbon $created_at
 */
final class LabTrial extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'lab_trials';

    protected $fillable = ['system', 'from_on', 'to_on', 'least', 'names', 'made_by', 'ended_at', 'ended_by', 'stopped_at', 'stopped_by', 'why'];

    protected $attributes = ['names' => '{}'];

    protected function casts(): array
    {
        return ['least' => 'integer', 'names' => 'array', 'ended_at' => 'datetime', 'stopped_at' => 'datetime'];
    }
}
