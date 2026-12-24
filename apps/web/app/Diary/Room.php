<?php

declare(strict_types=1);

namespace App\Diary;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $name
 * @property bool $active
 */
final class Room extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['name', 'active'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
