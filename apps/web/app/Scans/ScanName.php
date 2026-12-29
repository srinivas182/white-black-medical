<?php

declare(strict_types=1);

namespace App\Scans;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * This box is what doctors write under another name. A pharmacist writes it, a second person signs it.
 *
 * @property string $id
 * @property string $key
 * @property string $made_by
 * @property string $item_id
 * @property string $name
 * @property string $strength
 * @property string $source
 * @property ?string $signed_by
 * @property ?Carbon $signed_at
 * @property ?Carbon $off_at
 * @property ?string $off_by
 * @property Carbon $created_at
 */
final class ScanName extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'scan_names';

    protected $fillable = ['key', 'made_by', 'item_id', 'name', 'strength', 'source', 'signed_by', 'signed_at', 'off_at', 'off_by'];

    protected $attributes = ['signed_by' => null, 'signed_at' => null, 'off_at' => null, 'off_by' => null];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime', 'off_at' => 'datetime'];
    }
}
