<?php

declare(strict_types=1);

namespace App\ClaimTrial;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The yes of a real switch, copied from its paper. Without it nothing goes there.
 *
 * @property string $id
 * @property string $service
 * @property string $person Who said yes at the switch
 * @property string $number
 * @property string $day
 * @property ?string $until
 * @property string $trial_id
 * @property string $by
 * @property ?Carbon $stopped_at
 * @property ?string $stopped_by
 * @property ?string $why
 */
final class SwitchCertificate extends Model
{
    use HasUuids;

    protected $fillable = ['service', 'person', 'number', 'day', 'until', 'trial_id', 'by', 'stopped_at', 'stopped_by', 'why'];

    protected function casts(): array
    {
        return ['stopped_at' => 'datetime'];
    }
}
