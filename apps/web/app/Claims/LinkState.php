<?php

declare(strict_types=1);

namespace App\Claims;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * If the link of a centre works. HQ reads this, so nothing about a person may ever stand here.
 *
 * @property string $for_centre_id
 * @property string $service
 * @property string $state works, down or off
 * @property ?Carbon $worked_at
 * @property ?Carbon $down_since
 * @property int $waiting
 * @property int $lost
 */
final class LinkState extends Model
{
    public $incrementing = false;

    protected $table = 'claim_links';

    protected $primaryKey = 'for_centre_id';

    protected $keyType = 'string';

    protected $fillable = ['for_centre_id', 'service', 'state', 'worked_at', 'down_since', 'waiting', 'lost'];

    protected $attributes = ['worked_at' => null, 'down_since' => null, 'waiting' => 0, 'lost' => 0];

    protected function casts(): array
    {
        return ['worked_at' => 'datetime', 'down_since' => 'datetime', 'waiting' => 'integer', 'lost' => 'integer'];
    }
}
