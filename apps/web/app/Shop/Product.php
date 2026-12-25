<?php

declare(strict_types=1);

namespace App\Shop;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A product has two faces: what the vendor works on (wanted) and what HQ approved (shown).
 * So an approved product stays in the store while a change waits for its answer.
 *
 * @phpstan-type Facts array{name: string, brand: string, code: string, group: string, about: string, words: string, unit: string, kind: string, radiation: bool, sterile: bool, setup: bool, warranty: int, facts: list<array{title: string, value: string}>, photos: list<string>}
 *
 * @property string $id
 * @property int $number
 * @property string $vendor_id
 * @property Facts $wanted
 * @property ?Facts $shown
 * @property string $stage draft, waiting, approved or refused
 * @property ?string $reason
 * @property bool $off
 * @property int $price_cents
 * @property string $stock here or order
 * @property int $days
 * @property bool $cold Travels between 2 and 8 degrees
 * @property string $name
 * @property string $group
 * @property list<string> $needs
 * @property string $search
 * @property ?Carbon $sent_at
 * @property ?Carbon $approved_at
 * @property Carbon $updated_at
 * @property-read Vendor $vendor
 */
final class Product extends Model
{
    use HasUuids;

    protected $fillable = ['vendor_id', 'wanted', 'shown', 'stage', 'reason', 'off', 'price_cents', 'stock', 'days', 'cold', 'name', 'group', 'needs', 'search', 'sent_at', 'approved_at'];

    protected $attributes = ['shown' => null, 'stage' => 'draft', 'reason' => null, 'off' => false, 'stock' => 'here', 'days' => 3, 'cold' => false, 'search' => '', 'sent_at' => null, 'approved_at' => null];

    protected function casts(): array
    {
        return ['wanted' => 'array', 'shown' => 'array', 'needs' => 'array', 'off' => 'boolean', 'price_cents' => 'integer', 'days' => 'integer', 'cold' => 'boolean', 'sent_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }
}
