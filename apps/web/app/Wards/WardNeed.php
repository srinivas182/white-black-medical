<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $ward_id
 * @property string $shift_id
 * @property int $many
 */
final class WardNeed extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['ward_id', 'shift_id', 'many', 'made_by'];

    protected function casts(): array
    {
        return ['many' => 'integer'];
    }
}
