<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $name
 * @property string $kind
 * @property bool $active
 */
final class Ward extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['name', 'kind', 'active'];

    protected $attributes = ['kind' => '', 'active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
