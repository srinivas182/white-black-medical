<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody who may be told during a stay, as long as the last answer is a yes.
 *
 * @property string $id
 * @property string $patient_id
 * @property ?string $plan_id
 * @property ?string $stay_id
 * @property string $name
 * @property string $phone
 * @property string $who
 * @property string $code
 * @property string $token
 * @property int $tries
 * @property ?Carbon $stopped_at
 * @property ?string $made_by Null: the patient
 * @property Carbon $created_at
 */
final class Relative extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['patient_id', 'plan_id', 'stay_id', 'name', 'phone', 'who', 'code', 'token', 'tries', 'stopped_at', 'made_by'];

    protected $table = 'family_people';

    protected $hidden = ['code', 'token'];

    protected function casts(): array
    {
        return ['name' => LockedByCentre::class, 'phone' => LockedByCentre::class, 'who' => LockedByCentre::class, 'code' => LockedByCentre::class, 'token' => LockedByCentre::class, 'tries' => 'integer', 'stopped_at' => 'datetime'];
    }
}
