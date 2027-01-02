<?php

declare(strict_types=1);

namespace App\Agents;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What HQ owes an agent, line by line. Never changed: a mistake comes back in the next one.
 *
 * @property string $id
 * @property string $agent_id
 * @property int $number
 * @property list<array{invoice: string, number: int, centre: string, month: string, level: int, cents: int}> $lines
 * @property int $total_cents
 * @property array{holder: string, bank: string, branch: string, account: string} $bank
 * @property string $made_id
 * @property string $made_by
 * @property Carbon $created_at
 * @property ?string $paid_on
 * @property ?string $paid_id
 * @property ?string $paid_by
 * @property-read Agent $agent
 */
final class AgentPaper extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['agent_id', 'number', 'lines', 'total_cents', 'bank', 'made_id', 'made_by', 'paid_on', 'paid_id', 'paid_by'];

    protected $attributes = ['paid_on' => null, 'paid_id' => null, 'paid_by' => null];

    /** @return BelongsTo<Agent, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    protected function casts(): array
    {
        return ['lines' => 'array', 'bank' => 'encrypted:array', 'total_cents' => 'integer', 'number' => 'integer', 'paid_on' => 'string', 'created_at' => 'datetime'];
    }
}
