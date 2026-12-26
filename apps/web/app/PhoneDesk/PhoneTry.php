<?php

declare(strict_types=1);

namespace App\PhoneDesk;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What happened with a call. Never changed.
 *
 * @property string $id
 * @property string $call_id
 * @property string $what
 * @property ?string $note
 * @property ?string $made_by
 * @property Carbon $created_at
 */
final class PhoneTry extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $table = 'phone_tries';

    protected $fillable = ['call_id', 'what', 'note', 'made_by'];

    protected function casts(): array
    {
        return ['note' => LockedByCentre::class];
    }
}
