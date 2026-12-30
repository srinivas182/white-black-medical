<?php

declare(strict_types=1);

namespace App\Partners;

use App\Centres\Centre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A centre that came through a partner. It decides itself if the partner sees how far it is.
 *
 * @property string $for_centre_id
 * @property string $partner_id
 * @property Carbon $since
 * @property ?Carbon $shares_at
 * @property ?Carbon $ended_at
 * @property ?string $ended_by
 * @property ?string $ended_why
 * @property-read Centre $centre
 * @property-read Partner $partner
 */
final class PartnerCentre extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'for_centre_id';

    protected $keyType = 'string';

    protected $table = 'partner_centres';

    protected $fillable = ['for_centre_id', 'partner_id', 'since', 'shares_at', 'ended_at', 'ended_by', 'ended_why'];

    protected $attributes = ['shares_at' => null, 'ended_at' => null, 'ended_by' => null, 'ended_why' => null];

    /** @return BelongsTo<Centre, $this> */
    public function centre(): BelongsTo
    {
        return $this->belongsTo(Centre::class, 'for_centre_id');
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    protected function casts(): array
    {
        return ['since' => 'datetime', 'shares_at' => 'datetime', 'ended_at' => 'datetime'];
    }
}
