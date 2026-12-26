<?php

declare(strict_types=1);

namespace App\Lab;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A machine of the own laboratory, and what is measured to see that it is right.
 *
 * @property string $id
 * @property string $name
 * @property int $hours
 * @property list<array{key: string, name: string, unit: string, low: string, high: string}> $levels
 * @property bool $active
 * @property Carbon $created_at
 */
final class LabMachine extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'lab_machines';

    protected $fillable = ['name', 'hours', 'levels', 'active'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['levels' => 'array', 'hours' => 'integer', 'active' => 'boolean'];
    }
}
