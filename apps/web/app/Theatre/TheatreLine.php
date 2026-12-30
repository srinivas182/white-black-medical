<?php

declare(strict_types=1);

namespace App\Theatre;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One thing that was done or said around an operation. Never changed: the newest counts.
 *
 * @property int $id
 * @property string $case_id
 * @property string $key
 * @property string $kind yes, back, without, mark, unmark, check, on, note, signed, added or changed
 * @property ?string $moment
 * @property int $version
 * @property array<string, mixed> $body
 * @property string $staff_id
 * @property Carbon $happened_at
 * @property Carbon $created_at
 */
final class TheatreLine extends Model
{
    use BelongsToCentre;

    protected $table = 'theatre_lines';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['case_id', 'key', 'kind', 'moment', 'version', 'body', 'staff_id', 'happened_at'];

    protected $attributes = ['moment' => null];

    protected function casts(): array
    {
        return ['version' => 'integer', 'body' => LockedByCentre::class, 'happened_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** Typed in later than ten minutes after it happened. */
    public function late(): bool
    {
        return $this->happened_at->diffInMinutes($this->created_at) > 10;
    }
}
