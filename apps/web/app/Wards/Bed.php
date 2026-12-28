<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $ward_id
 * @property string $name
 * @property string $state open, cleaning, repair or closed
 * @property string $words
 * @property string $state_by
 * @property ?Carbon $state_at
 * @property bool $active
 */
final class Bed extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['ward_id', 'name', 'state', 'words', 'state_by', 'state_at', 'active'];

    protected $attributes = ['state' => 'open', 'words' => '', 'state_by' => '', 'state_at' => null, 'active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'state_at' => 'datetime'];
    }
}
