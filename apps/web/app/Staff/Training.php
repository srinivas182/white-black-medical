<?php

declare(strict_types=1);

namespace App\Staff;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What people here have to learn, and how often.
 *
 * @property string $id
 * @property string $title
 * @property ?int $months
 * @property list<string> $roles Empty: everybody
 * @property bool $active
 * @property Carbon $created_at
 */
final class Training extends Model
{
    use BelongsToCentre, HasUuids;

    protected $attributes = ['roles' => '[]', 'active' => true];

    protected $table = 'staff_trainings';

    protected $fillable = ['title', 'months', 'roles', 'active'];

    protected function casts(): array
    {
        return ['months' => 'integer', 'roles' => 'array', 'active' => 'boolean'];
    }
}
