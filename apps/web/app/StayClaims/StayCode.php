<?php

declare(strict_types=1);

namespace App\StayClaims;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The code of one thing on the price list of a stay. Typed by the hospital.
 *
 * @property string $item_id
 * @property string $code
 * @property string $made_by
 */
final class StayCode extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['item_id', 'code', 'made_by'];
}
