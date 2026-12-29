<?php

declare(strict_types=1);

namespace App\Scans;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One test scan. Only test codes, never one of a patient.
 *
 * @property string $id
 * @property string $key
 * @property string $made_by
 * @property string $device_id
 * @property ?string $printer_id
 * @property string $kind
 * @property string $want
 * @property string $got
 * @property string $result
 * @property Carbon $created_at
 */
final class ScanTest extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'scan_tests';

    protected $fillable = ['key', 'made_by', 'device_id', 'printer_id', 'kind', 'want', 'got', 'result'];

    protected $attributes = ['printer_id' => null];

    protected function casts(): array
    {
        return [];
    }
}
