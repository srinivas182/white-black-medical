<?php

declare(strict_types=1);

namespace App\Ambulances;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One step with its time. Nobody can change it.
 *
 * @property int $id
 * @property string $ask_id
 * @property string $kind
 * @property string $side centre or service
 * @property string $by
 * @property ?string $service_id
 * @property ?string $words
 * @property Carbon $created_at
 */
final class AmbulanceStep extends Model
{
    use BelongsToCentre;

    protected $table = 'ambulance_steps';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['ask_id', 'kind', 'side', 'by', 'service_id', 'words'];

    protected $attributes = ['service_id' => null, 'words' => null];

    protected function casts(): array
    {
        return ['by' => LockedByCentre::class, 'words' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
