<?php

declare(strict_types=1);

namespace App\Shop;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A licence of a vendor. A new one is a new line, so nobody can change what HQ approved.
 *
 * @property string $id
 * @property string $vendor_id
 * @property string $kind
 * @property string $number
 * @property string $ends_on
 * @property string $stage waiting, approved or refused
 * @property ?string $reason
 * @property ?Carbon $decided_at
 * @property ?int $reminded
 * @property Carbon $created_at
 * @property-read Vendor $vendor
 */
final class Licence extends Model
{
    use HasUuids;

    protected $table = 'vendor_licences';

    protected $fillable = ['vendor_id', 'kind', 'number', 'ends_on', 'stage', 'reason', 'decided_at', 'reminded'];

    protected $attributes = ['stage' => 'waiting', 'reason' => null, 'decided_at' => null, 'reminded' => null];

    protected function casts(): array
    {
        return ['ends_on' => 'string', 'decided_at' => 'datetime', 'reminded' => 'integer'];
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function path(): string
    {
        return "licences/{$this->id}";
    }
}
