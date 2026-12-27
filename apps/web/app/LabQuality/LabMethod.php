<?php

declare(strict_types=1);

namespace App\LabQuality;

use App\Tenancy\BelongsToCentre;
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
 * @property Carbon $created_at
 */
final class LabMethod extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['name', 'test_ids', 'active'];

    protected $attributes = ['test_ids' => '[]', 'active' => true];

    protected function casts(): array
    {
        return ['test_ids' => 'array', 'active' => 'boolean'];
    }
}
