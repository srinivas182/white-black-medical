<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $name
 * @property string $starts HH:MM:SS
 * @property string $ends Before the start: on the next morning
 * @property bool $active
 */
final class WardShift extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['name', 'starts', 'ends', 'active'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
