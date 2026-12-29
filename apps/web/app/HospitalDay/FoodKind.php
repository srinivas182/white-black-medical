<?php

declare(strict_types=1);

namespace App\HospitalDay;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A kind of food that the hospital has written, for example without meat. None comes from us.
 *
 * @property string $id
 * @property string $name
 * @property bool $active
 * @property string $made_by
 * @property Carbon $created_at
 */
final class FoodKind extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['name', 'active', 'made_by'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
