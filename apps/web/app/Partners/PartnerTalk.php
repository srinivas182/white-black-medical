<?php

declare(strict_types=1);

namespace App\Partners;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A practice that a partner talks with. Only the name and the place, no person.
 *
 * @property string $id
 * @property string $partner_id
 * @property string $name
 * @property string $town
 * @property string $state talk, shown, asked or no
 * @property string $note
 * @property ?string $next_on
 * @property string $by
 * @property Carbon $updated_at
 */
final class PartnerTalk extends Model
{
    use HasUuids;

    protected $table = 'partner_talks';

    protected $fillable = ['partner_id', 'name', 'town', 'state', 'note', 'next_on', 'by'];

    protected $attributes = ['state' => 'talk', 'note' => '', 'next_on' => null];

    public const array STATES = ['talk', 'shown', 'asked', 'no'];

    protected function casts(): array
    {
        return ['next_on' => 'string'];
    }
}
