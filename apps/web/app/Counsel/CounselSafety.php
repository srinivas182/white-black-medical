<?php

declare(strict_types=1);

namespace App\Counsel;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A safety plan. A change is a new one, the newest counts.
 *
 * @property string $id
 * @property string $room_id
 * @property string $patient_id
 * @property array{helps: string, agreed: string, worse: string, people: list<array{name: string, phone: string}>, contact: ?string} $body
 * @property bool $team
 * @property string $because
 * @property string $made_by
 * @property Carbon $created_at
 */
final class CounselSafety extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $table = 'counsel_safety';

    protected $fillable = ['patient_id', 'room_id', 'body', 'team', 'because', 'made_by', 'key'];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'because' => LockedByCentre::class, 'team' => 'boolean'];
    }
}
