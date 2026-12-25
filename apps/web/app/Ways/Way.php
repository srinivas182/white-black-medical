<?php

declare(strict_types=1);

namespace App\Ways;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An own way of a centre through a visit. What it holds stands in its versions.
 *
 * @property string $id
 * @property string $name
 */
final class Way extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['name'];

    /** @return HasMany<WayVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(WayVersion::class)->orderByDesc('number');
    }
}
