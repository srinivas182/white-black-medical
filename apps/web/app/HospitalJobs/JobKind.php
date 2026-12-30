<?php

declare(strict_types=1);

namespace App\HospitalJobs;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A kind of job, in the words of the hospital.
 *
 * @property string $id
 * @property string $name
 * @property string $group carry, clean, kitchen or other
 * @property bool $person
 * @property string $words
 * @property ?int $minutes
 * @property bool $active
 */
final class JobKind extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['name', 'group', 'person', 'words', 'minutes', 'active', 'made_by'];

    protected $attributes = ['words' => '', 'minutes' => null, 'active' => true];

    protected function casts(): array
    {
        return ['person' => 'boolean', 'minutes' => 'integer', 'active' => 'boolean'];
    }
}
