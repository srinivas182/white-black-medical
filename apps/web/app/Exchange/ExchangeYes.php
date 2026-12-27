<?php

declare(strict_types=1);

namespace App\Exchange;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One patient said yes to one system.
 *
 * @property string $id
 * @property string $system_id
 * @property string $patient_id
 * @property ?string $link_id
 * @property list<string> $kinds
 * @property string $way app, paper or here
 * @property ?string $made_by
 * @property string $until
 * @property ?Carbon $ended_at
 * @property ?string $ended_by
 * @property Carbon $created_at
 * @property ExchangeSystem $system
 */
final class ExchangeYes extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'exchange_yeses';

    protected $fillable = ['system_id', 'patient_id', 'link_id', 'kinds', 'way', 'made_by', 'until', 'ended_at', 'ended_by'];

    protected $attributes = ['link_id' => null, 'made_by' => null, 'ended_at' => null, 'ended_by' => null];

    protected function casts(): array
    {
        return ['kinds' => 'array', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<ExchangeSystem, $this> */
    public function system(): BelongsTo
    {
        return $this->belongsTo(ExchangeSystem::class);
    }
}
