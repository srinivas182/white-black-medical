<?php

declare(strict_types=1);

namespace App\Employers;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $employer_id
 * @property string $account_id
 * @property string $name
 * @property string $phone
 * @property string $state invited, active or stopped
 * @property Carbon $invited_at
 */
final class EmployerPerson extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'employer_people';

    protected $fillable = ['employer_id', 'account_id', 'name', 'phone', 'state', 'invited_at'];

    protected function casts(): array
    {
        return ['name' => LockedByCentre::class, 'phone' => LockedByCentre::class, 'invited_at' => 'datetime'];
    }
}
