<?php

declare(strict_types=1);

namespace App\Shelf;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A cupboard, a room, a fridge.
 *
 * @property string $id
 * @property string $name
 * @property ?string $ward_id The cupboard of this ward
 * @property bool $locked Each line needs a second name
 * @property bool $way On the way between shelf and wards
 * @property bool $off
 */
final class ShelfPlace extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'shelf_places';

    protected $fillable = ['name', 'ward_id', 'locked', 'way', 'off'];

    protected $attributes = ['ward_id' => null, 'locked' => false, 'way' => false, 'off' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['locked' => 'boolean', 'way' => 'boolean', 'off' => 'boolean'];
    }

    /** @return Builder<self> Cupboards of wards, and what is on the way. The shelf itself never takes from there */
    public static function wards(): Builder
    {
        return self::query()->select('id')->where(fn (Builder $q) => $q->whereNotNull('ward_id')->orWhere('way', true));
    }
}
