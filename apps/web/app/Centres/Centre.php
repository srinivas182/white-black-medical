<?php

declare(strict_types=1);

namespace App\Centres;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $name
 * @property string $cell
 * @property string $country
 * @property string $package
 * @property string $status
 * @property string $locked_key
 * @property ?Carbon $first_opened_at
 * @property Carbon $created_at
 */
final class Centre extends Model
{
    use HasUuids;

    protected $fillable = ['name', 'cell', 'country', 'package', 'status', 'locked_key', 'first_opened_at'];

    protected $attributes = ['first_opened_at' => null];

    protected $hidden = ['locked_key'];

    protected function casts(): array
    {
        return ['first_opened_at' => 'datetime'];
    }
}
