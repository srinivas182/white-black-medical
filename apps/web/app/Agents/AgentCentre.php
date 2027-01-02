<?php

declare(strict_types=1);

namespace App\Agents;

use App\Centres\Centre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A centre that came through the link of an agent.
 *
 * @property string $for_centre_id
 * @property string $agent_id
 * @property Carbon $since
 * @property ?Carbon $ended_at
 * @property ?string $ended_by
 * @property ?string $ended_why
 * @property-read Centre $centre
 */
final class AgentCentre extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'for_centre_id';

    protected $keyType = 'string';

    protected $fillable = ['for_centre_id', 'agent_id', 'since', 'ended_at', 'ended_by', 'ended_why'];

    protected $attributes = ['ended_at' => null, 'ended_by' => null, 'ended_why' => null];

    /** @return BelongsTo<Centre, $this> */
    public function centre(): BelongsTo
    {
        return $this->belongsTo(Centre::class, 'for_centre_id');
    }

    protected function casts(): array
    {
        return ['since' => 'datetime', 'ended_at' => 'datetime'];
    }
}
