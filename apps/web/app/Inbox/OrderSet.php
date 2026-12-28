<?php

declare(strict_types=1);

namespace App\Inbox;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Tests that are often ordered together.
 *
 * @property string $id
 * @property string $name
 * @property list<string> $tests
 * @property ?string $reason
 * @property ?string $staff_id Null: for the whole centre
 * @property string $made_by
 * @property ?Carbon $gone_at
 * @property ?string $gone_by
 */
final class OrderSet extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['name', 'tests', 'reason', 'staff_id', 'made_by', 'gone_at', 'gone_by'];

    protected function casts(): array
    {
        return ['tests' => 'array', 'gone_at' => 'datetime'];
    }
}
