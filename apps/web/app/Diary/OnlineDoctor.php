<?php

declare(strict_types=1);

namespace App\Diary;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How somebody of the care team works online. One line per person.
 *
 * @property string $staff_member_id
 * @property bool $usual_too
 * @property ?string $now_service_id
 * @property ?Carbon $now_until
 * @property ?Carbon $now_seen_at
 */
final class OnlineDoctor extends Model
{
    use BelongsToCentre;

    public $incrementing = false;

    protected $primaryKey = 'staff_member_id';

    protected $keyType = 'string';

    protected $fillable = ['staff_member_id', 'usual_too', 'now_service_id', 'now_until', 'now_seen_at'];

    protected $attributes = ['usual_too' => true, 'now_service_id' => null, 'now_until' => null, 'now_seen_at' => null];

    protected function casts(): array
    {
        return ['usual_too' => 'boolean', 'now_until' => 'datetime', 'now_seen_at' => 'datetime'];
    }

    public static function of(string $staffId): self
    {
        return self::query()->find($staffId) ?? new self(['staff_member_id' => $staffId]);
    }
}
