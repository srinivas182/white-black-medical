<?php

declare(strict_types=1);

namespace App\Lab;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One check of a machine, or a person who closed it. Nobody can change it.
 *
 * @property int $id
 * @property string $machine_id
 * @property string $kind check or closed
 * @property bool $ok
 * @property list<array{key: string, name: string, unit: string, low: string, high: string, value: string, ok: bool}> $values
 * @property ?string $words
 * @property string $done_by
 * @property Carbon $created_at
 */
final class LabMachineCheck extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'lab_machine_checks';

    protected $fillable = ['machine_id', 'kind', 'ok', 'values', 'words', 'done_by'];

    protected function casts(): array
    {
        return ['ok' => 'boolean', 'values' => 'array', 'words' => LockedByCentre::class];
    }
}
