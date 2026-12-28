<?php

declare(strict_types=1);

namespace App\LabQuality;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How something is done in this laboratory. The laboratory writes it, we deliver none.
 *
 * @property string $id
 * @property string $name
 * @property list<string> $test_ids Empty: for the whole laboratory
 * @property bool $active
 * @property string $area lab, or policy: for the whole centre
 * @property list<string> $roles Who has to read a policy. Empty: everybody
 * @property Carbon $created_at
 */
final class LabMethod extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['name', 'test_ids', 'active', 'area', 'roles'];

    protected $attributes = ['test_ids' => '[]', 'active' => true, 'area' => 'lab', 'roles' => '[]'];

    /** A policy of the centre is kept in the same way. It never stands among the methods of the laboratory. */
    protected static function booted(): void
    {
        self::addGlobalScope('area', fn (Builder $q) => $q->where('lab_methods.area', 'lab'));
    }

    protected function casts(): array
    {
        return ['test_ids' => 'array', 'roles' => 'array', 'active' => 'boolean'];
    }
}
