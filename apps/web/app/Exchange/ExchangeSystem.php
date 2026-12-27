<?php

declare(strict_types=1);

namespace App\Exchange;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Another computer system that may read here, for example of a hospital.
 *
 * @property string $id
 * @property string $centre_id
 * @property string $name
 * @property string $company
 * @property string $why
 * @property string $contact
 * @property list<string> $kinds
 * @property string $until
 * @property string $agreed_on
 * @property string $state on or stopped
 * @property string $key_name
 * @property string $key_print
 * @property Carbon $key_at
 * @property string $made_by
 * @property ?Carbon $stopped_at
 * @property ?string $stopped_why
 * @property Carbon $created_at
 */
final class ExchangeSystem extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['name', 'company', 'why', 'contact', 'kinds', 'until', 'agreed_on', 'state', 'key_name', 'key_print', 'key_at', 'made_by', 'stopped_at', 'stopped_why'];

    protected $attributes = ['state' => 'on', 'stopped_at' => null, 'stopped_why' => null];

    protected $hidden = ['key_print'];

    protected function casts(): array
    {
        return ['kinds' => 'array', 'key_at' => 'datetime', 'stopped_at' => 'datetime'];
    }

    /** The state as it counts today. Nobody has to tidy up for the last day to count. */
    public function now(string $today): string
    {
        return $this->state === 'on' && $this->until < $today ? 'ended' : $this->state;
    }
}
