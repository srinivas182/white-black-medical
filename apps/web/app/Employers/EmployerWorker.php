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
 * @property string $name
 * @property ?string $staff_number
 * @property string $job
 * @property ?string $phone
 * @property ?string $patient_id
 * @property string $state on or off
 * @property Carbon $created_at
 */
final class EmployerWorker extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'employer_workers';

    protected $fillable = ['employer_id', 'name', 'staff_number', 'job', 'phone', 'patient_id', 'state'];

    protected $attributes = ['state' => 'on', 'staff_number' => null, 'phone' => null, 'patient_id' => null];

    protected function casts(): array
    {
        return ['name' => LockedByCentre::class, 'phone' => LockedByCentre::class];
    }
}
