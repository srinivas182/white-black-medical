<?php

declare(strict_types=1);

namespace App\LabMachines;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a machine says about one test of one tube, or about its control. It counts for nothing until a person has confirmed it.
 *
 * @phpstan-type Row array{code: string, value: string, unit: string, flag: string, words: string, key: string, name: string, why: string}
 *
 * @property string $id
 * @property string $machine_id
 * @property string $message_id
 * @property string $kind result or control
 * @property ?string $work_id
 * @property array{sample: string, rows: list<Row>} $said
 * @property list<string> $reasons
 * @property bool $outside
 * @property string $state wait, taken, away or old
 * @property ?string $result_id
 * @property bool $changed
 * @property ?string $words
 * @property ?string $done_by
 * @property ?Carbon $done_at
 * @property Carbon $created_at
 */
final class MachineSay extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'lab_says';

    protected $fillable = ['machine_id', 'message_id', 'kind', 'work_id', 'said', 'reasons', 'outside', 'state', 'result_id', 'changed', 'words', 'done_by', 'done_at'];

    protected $attributes = ['state' => 'wait', 'outside' => false, 'changed' => false];

    protected function casts(): array
    {
        return ['said' => LockedByCentre::class, 'words' => LockedByCentre::class, 'reasons' => 'array', 'outside' => 'boolean', 'changed' => 'boolean', 'done_at' => 'datetime'];
    }
}
