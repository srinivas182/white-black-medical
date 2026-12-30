<?php

declare(strict_types=1);

namespace App\HospitalJobs;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * What can hold somebody back, in the words of the hospital.
 *
 * @property string $id
 * @property string $name
 * @property string $who
 * @property bool $active
 */
final class LeaveReason extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['name', 'who', 'active', 'made_by'];

    protected $attributes = ['who' => '', 'active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
