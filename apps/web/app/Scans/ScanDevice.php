<?php

declare(strict_types=1);

namespace App\Scans;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A scanner, a phone or a printer of this hospital, in its own words.
 *
 * @property string $id
 * @property string $key
 * @property string $made_by
 * @property string $name
 * @property string $kind
 * @property bool $off
 * @property Carbon $created_at
 */
final class ScanDevice extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'scan_devices';

    protected $fillable = ['key', 'made_by', 'name', 'kind', 'off'];

    protected $attributes = ['off' => false];

    protected function casts(): array
    {
        return ['off' => 'boolean'];
    }
}
