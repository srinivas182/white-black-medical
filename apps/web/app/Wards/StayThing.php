<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $words
 * @property bool $active
 */
final class StayThing extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['words', 'active', 'place', 'made_by'];

    protected $attributes = ['active' => true, 'place' => 0];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'place' => 'integer'];
    }
}
