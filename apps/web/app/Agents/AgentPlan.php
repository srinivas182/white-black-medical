<?php

declare(strict_types=1);

namespace App\Agents;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What HQ pays to agents, the same for all. It counts when a second person of HQ has agreed. A new one never changes months that are over.
 *
 * @property string $id
 * @property string $from_month
 * @property list<float|int> $percents
 * @property int $months
 * @property string $words
 * @property string $made_id
 * @property string $made_by
 * @property Carbon $created_at
 * @property ?string $second_id
 * @property ?string $second_by
 * @property ?Carbon $second_at
 * @property ?Carbon $off_at
 * @property ?string $off_why
 */
final class AgentPlan extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['from_month', 'percents', 'months', 'words', 'made_id', 'made_by', 'second_id', 'second_by', 'second_at', 'off_at', 'off_why'];

    protected $attributes = ['second_id' => null, 'second_by' => null, 'second_at' => null, 'off_at' => null, 'off_why' => null];

    public function state(): string
    {
        return $this->off_at !== null ? 'no' : ($this->second_at !== null ? 'yes' : 'hq');
    }

    protected function casts(): array
    {
        return ['percents' => 'array', 'months' => 'integer', 'from_month' => 'string', 'created_at' => 'datetime', 'second_at' => 'datetime', 'off_at' => 'datetime'];
    }
}
