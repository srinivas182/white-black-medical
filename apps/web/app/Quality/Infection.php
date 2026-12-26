<?php

declare(strict_types=1);

namespace App\Quality;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One person with an infection. Somebody of the care team wrote it down, we find nothing by ourselves.
 *
 * @property string $id
 * @property string $kind_id
 * @property ?string $patient_id
 * @property string $who
 * @property string $began_on
 * @property bool $sure
 * @property string $from
 * @property string $place
 * @property bool $apart
 * @property ?string $words
 * @property int $report
 * @property ?Carbon $reported_at
 * @property ?string $reported_by
 * @property ?string $report_number
 * @property ?string $over_on
 * @property bool $wrong
 * @property string $made_by
 * @property Carbon $created_at
 */
final class Infection extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'infections';

    protected $fillable = ['kind_id', 'patient_id', 'who', 'began_on', 'sure', 'from', 'place', 'apart', 'words', 'report', 'reported_at', 'reported_by', 'report_number', 'over_on', 'wrong', 'made_by', 'key'];

    protected $attributes = ['patient_id' => null, 'words' => null, 'reported_at' => null, 'reported_by' => null, 'report_number' => null, 'over_on' => null, 'wrong' => false];

    protected function casts(): array
    {
        return ['sure' => 'boolean', 'apart' => 'boolean', 'words' => LockedByCentre::class, 'report' => 'integer', 'reported_at' => 'datetime', 'report_number' => LockedByCentre::class, 'wrong' => 'boolean'];
    }
}
