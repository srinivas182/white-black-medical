<?php

declare(strict_types=1);

namespace App\Sleep;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One step of an anaesthesia or of recovery. Never changed. What was wrong is crossed out by a new line, and stays readable.
 *
 * @property int $id
 * @property string $case_id
 * @property string $key
 * @property string $kind look, unseen, begin, given, note, undo, end, came, score, left, without, seen, signed or added
 * @property int $version
 * @property array<string, mixed> $body
 * @property string $staff_id
 * @property Carbon $happened_at
 * @property Carbon $created_at
 */
final class SleepLine extends Model
{
    use BelongsToCentre;

    protected $table = 'sleep_lines';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['case_id', 'key', 'kind', 'version', 'body', 'staff_id', 'happened_at'];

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
