<?php

declare(strict_types=1);

namespace App\Shop;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A place of a vendor that sends goods: a warehouse, or a distributor that works for it.
 *
 * @property string $id
 * @property string $vendor_id
 * @property string $name
 * @property string $town
 * @property string $phone
 * @property list<string> $places
 * @property bool $open
 * @property-read Vendor $vendor
 */
final class Branch extends Model
{
    use HasUuids;

    protected $table = 'vendor_branches';

    protected $fillable = ['vendor_id', 'name', 'town', 'phone', 'places', 'open'];

    protected $attributes = ['places' => '[]', 'open' => true];

    protected function casts(): array
    {
        return ['places' => 'array', 'open' => 'boolean'];
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** Is one of its towns a whole word in this address? We have no map. */
    public function servesAddress(string $address): bool
    {
        foreach ([$this->town, ...$this->places] as $place) {
            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($place, '/').'(?![\p{L}\p{N}])/iu', $address) === 1) {
                return true;
            }
        }

        return false;
    }
}
