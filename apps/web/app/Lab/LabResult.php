<?php

declare(strict_types=1);

namespace App\Lab;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What somebody typed, with the ranges of that day. The database lets nobody change or delete it.
 *
 * @property string $id
 * @property string $work_id
 * @property int $version
 * @property list<array{key: string, name: string, unit: string, kind: string, value: string, low: string, high: string, flag: string}> $values
 * @property ?string $words
 * @property ?string $reason
 * @property ?string $machine_id
 * @property string $typed_by
 * @property Carbon $created_at
 */
final class LabResult extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'lab_results';

    protected $fillable = ['work_id', 'version', 'values', 'words', 'reason', 'machine_id', 'typed_by'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'values' => LockedByCentre::class, 'words' => LockedByCentre::class, 'reason' => LockedByCentre::class];
    }

    public function flag(): string
    {
        $flags = array_column($this->values, 'flag');

        return in_array('call', $flags, true) ? 'call' : (array_intersect(['low', 'high', 'odd'], $flags) === [] ? '' : 'odd');
    }
}
