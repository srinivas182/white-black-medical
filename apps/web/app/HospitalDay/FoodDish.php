<?php

declare(strict_types=1);

namespace App\HospitalDay;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something to choose. The kitchen writes what is in it.
 *
 * @property string $id
 * @property string $name
 * @property string $words
 * @property list<string> $meals
 * @property list<string> $kinds
 * @property list<int> $days
 * @property bool $active
 * @property string $made_by
 * @property Carbon $created_at
 */
final class FoodDish extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['name', 'words', 'meals', 'kinds', 'days', 'active', 'made_by'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'meals' => 'array', 'kinds' => 'array', 'days' => 'array'];
    }
}
