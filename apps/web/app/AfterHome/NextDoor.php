<?php

declare(strict_types=1);

namespace App\AfterHome;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One named doctor may read one signed report, after the yes of the patient.
 *
 * @property string $id
 * @property string $centre_id
 * @property string $report_id
 * @property string $key
 * @property array{name: string, practice: string, phone: string} $who
 * @property string $state asked, yes, no, open or stopped
 * @property ?array{by: string, how: string} $answer
 * @property ?Carbon $answered_at
 * @property ?string $code_print
 * @property int $tries
 * @property ?Carbon $opened_at
 * @property ?Carbon $until
 * @property ?string $stopped_why
 * @property ?Carbon $read_at
 * @property string $made_by
 * @property Carbon $created_at
 */
final class NextDoor extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'next_doors';

    protected $fillable = ['report_id', 'key', 'who', 'state', 'answer', 'answered_at', 'code_print', 'tries', 'opened_at', 'until', 'stopped_why', 'read_at', 'made_by'];

    protected $attributes = ['state' => 'asked', 'answer' => null, 'answered_at' => null, 'code_print' => null, 'tries' => 0, 'opened_at' => null, 'until' => null, 'stopped_why' => null, 'read_at' => null];

    protected function casts(): array
    {
        return ['who' => LockedByCentre::class, 'answer' => LockedByCentre::class, 'tries' => 'integer', 'answered_at' => 'datetime', 'opened_at' => 'datetime', 'until' => 'datetime', 'read_at' => 'datetime'];
    }
}
