<?php

declare(strict_types=1);

namespace App\Lab;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A laboratory: of this centre itself, or outside.
 *
 * @property string $id
 * @property string $name
 * @property bool $own
 * @property string $phone
 * @property bool $active
 */
final class LabPlace extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'lab_places';

    protected $fillable = ['name', 'own', 'phone', 'active'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['own' => 'boolean', 'active' => 'boolean'];
    }
}
