<?php

declare(strict_types=1);

namespace App\Counsel;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What was said. Read only behind the extra lock: the database gives nothing back without it.
 *
 * @property string $id
 * @property string $room_id
 * @property string $kind talk or contact
 * @property string $day
 * @property array<string, string> $body
 * @property string $written_by
 * @property ?string $corrects_id
 * @property ?string $why
 * @property Carbon $created_at
 */
final class CounselNote extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['patient_id', 'room_id', 'kind', 'day', 'body', 'written_by', 'corrects_id', 'why', 'key'];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'why' => LockedByCentre::class];
    }
}
