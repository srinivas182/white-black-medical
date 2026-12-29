<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What things of a stay cost from a day on: for people who pay themselves, or for one medical aid. After a second person said yes nobody can change it.
 *
 * @property string $id
 * @property ?string $scheme Null: for people who pay themselves
 * @property ?string $plan Null: every plan
 * @property string $starts_on
 * @property string $state draft, waiting, agreed or dropped
 * @property ?string $from_id
 * @property string $made_by
 * @property ?string $sent_by
 * @property ?Carbon $sent_at
 * @property ?string $agreed_by
 * @property ?Carbon $agreed_at
 * @property ?string $back_words
 */
final class StayList extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['scheme', 'plan', 'starts_on', 'state', 'from_id', 'made_by', 'sent_by', 'sent_at', 'agreed_by', 'agreed_at', 'back_words'];

    protected $attributes = ['state' => 'draft', 'scheme' => null, 'plan' => null, 'from_id' => null, 'sent_by' => null, 'sent_at' => null, 'agreed_by' => null, 'agreed_at' => null, 'back_words' => null];

    protected function casts(): array
    {
        return ['starts_on' => 'string', 'sent_at' => 'datetime', 'agreed_at' => 'datetime'];
    }
}
