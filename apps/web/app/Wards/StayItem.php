<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Something that a hospital sells in a stay: a night, a minute in the theatre, a package. Its own words.
 *
 * @property string $id
 * @property string $name
 * @property string $unit night, day, minute or once
 * @property ?string $ward_id
 * @property bool $active
 * @property ?string $vat_kind standard, zero or exempt. Null: nobody has said it
 * @property string $made_by
 */
final class StayItem extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['name', 'unit', 'ward_id', 'active', 'vat_kind', 'made_by'];

    protected $attributes = ['active' => true, 'ward_id' => null, 'vat_kind' => null];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
