<?php

declare(strict_types=1);

namespace App\Inspections;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One visit of one inspector: who, under which law, which lists, and until when.
 *
 * @property string $id
 * @property string $centre_id
 * @property int $number
 * @property string $office
 * @property array{office: string, law: string, why: string, name: string, card: string, letter: string, letterOn: string} $about
 * @property list<string> $subjects
 * @property string $records_from
 * @property string $records_until
 * @property string $from
 * @property string $until
 * @property bool $called
 * @property string $checked_by
 * @property Carbon $checked_at
 * @property string $state open or closed
 * @property ?string $code_print
 * @property int $tries
 * @property ?Carbon $stopped_at
 * @property ?string $stopped_why
 * @property ?string $report_on
 * @property ?string $answered_on
 * @property ?Carbon $closed_at
 * @property Carbon $created_at
 */
final class Inspection extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'inspections';

    protected $fillable = ['number', 'office', 'about', 'subjects', 'records_from', 'records_until', 'from', 'until', 'called', 'checked_by', 'checked_at', 'state', 'code_print', 'tries', 'stopped_at', 'stopped_why', 'report_on', 'answered_on', 'closed_at'];

    protected function casts(): array
    {
        return ['about' => LockedByCentre::class, 'subjects' => 'array', 'called' => 'boolean', 'checked_at' => 'datetime', 'stopped_at' => 'datetime', 'closed_at' => 'datetime', 'number' => 'integer', 'tries' => 'integer'];
    }
}
