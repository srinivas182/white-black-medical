<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * What a bed or its room has, in the words of the hospital. No list comes from us.
 *
 * @property string $id
 * @property string $name
 * @property bool $active
 * @property string $made_by
 */
final class BedMark extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['name', 'active', 'made_by'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
