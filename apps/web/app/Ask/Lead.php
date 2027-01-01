<?php

declare(strict_types=1);

namespace App\Ask;

use App\Identity\HqMember;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A place that may become a customer, from the first question to the open centre. Never a patient.
 *
 * @property string $id
 * @property int $number
 * @property string $name
 * @property string $phone
 * @property string $phone_index
 * @property string $place
 * @property string $town
 * @property string $kind
 * @property ?int $units
 * @property ?string $words
 * @property string $source
 * @property ?string $agent_id
 * @property string $stage
 * @property ?string $owner_id
 * @property ?Carbon $meet_at
 * @property ?string $next_on
 * @property ?string $join_request_id
 * @property ?string $lost_why
 * @property Carbon $created_at
 * @property Carbon $moved_at
 * @property-read ?HqMember $owner
 */
final class Lead extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    public const array STAGES = ['new', 'talk', 'shown', 'offer', 'order', 'won', 'lost'];

    /** Somebody has to do something with these. */
    public const array OPEN = ['new', 'talk', 'shown', 'offer', 'order'];

    protected $fillable = ['name', 'phone', 'phone_index', 'place', 'town', 'kind', 'units', 'words', 'source', 'agent_id', 'stage', 'owner_id', 'meet_at', 'next_on', 'join_request_id', 'lost_why', 'moved_at'];

    protected $attributes = ['stage' => 'new', 'units' => null, 'words' => null, 'agent_id' => null, 'owner_id' => null, 'meet_at' => null, 'next_on' => null, 'join_request_id' => null, 'lost_why' => null];

    /** @return BelongsTo<HqMember, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(HqMember::class)->withoutGlobalScope('working');
    }

    protected function casts(): array
    {
        return ['name' => 'encrypted', 'phone' => 'encrypted', 'words' => 'encrypted', 'units' => 'integer', 'meet_at' => 'datetime', 'next_on' => 'string', 'created_at' => 'datetime', 'moved_at' => 'datetime'];
    }
}
