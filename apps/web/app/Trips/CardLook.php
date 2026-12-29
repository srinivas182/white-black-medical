<?php

declare(strict_types=1);

namespace App\Trips;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody opened an emergency card, for one hour, and one trip or one patient who has arrived. Never changed, and the patient sees it.
 *
 * @property int $id
 * @property string $card_id
 * @property string $for_centre_id
 * @property ?string $trip_id
 * @property ?string $arrival_id
 * @property string $staff_member_id
 * @property string $name
 * @property string $reason
 * @property ?string $words
 * @property string $fingerprint
 * @property Carbon $ends_at
 * @property Carbon $created_at
 */
final class CardLook extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'emergency_looks';

    protected $fillable = ['card_id', 'for_centre_id', 'trip_id', 'arrival_id', 'staff_member_id', 'name', 'reason', 'words', 'fingerprint', 'ends_at'];

    protected function casts(): array
    {
        return ['name' => 'encrypted', 'words' => 'encrypted', 'ends_at' => 'datetime'];
    }
}
