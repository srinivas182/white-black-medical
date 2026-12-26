<?php

declare(strict_types=1);

namespace App\Quality;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * More than usual. It stays open until somebody writes what was found.
 *
 * @property string $id
 * @property string $kind_id
 * @property int $count
 * @property int $usual Tenths
 * @property ?Carbon $over_at
 * @property ?string $over_by
 * @property ?string $words
 * @property Carbon $created_at
 */
final class InfectionAlarm extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'infection_alarms';

    protected $fillable = ['kind_id', 'count', 'usual', 'over_at', 'over_by', 'words'];

    protected $attributes = ['over_at' => null, 'over_by' => null, 'words' => null];

    protected function casts(): array
    {
        return ['count' => 'integer', 'usual' => 'integer', 'over_at' => 'datetime', 'words' => LockedByCentre::class];
    }
}
