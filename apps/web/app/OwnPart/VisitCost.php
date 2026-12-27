<?php

declare(strict_types=1);

namespace App\OwnPart;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What stood on the screen of the patient when the visit was booked. Nobody can change it.
 *
 * @property int $id
 * @property string $visit_id
 * @property string $payer
 * @property string $kind
 * @property int $price_cents
 * @property int $least_cents
 * @property int $most_cents
 * @property ?string $said_on
 * @property Carbon $created_at
 */
final class VisitCost extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['visit_id', 'payer', 'kind', 'price_cents', 'least_cents', 'most_cents', 'said_on'];

    protected function casts(): array
    {
        return ['price_cents' => 'integer', 'least_cents' => 'integer', 'most_cents' => 'integer'];
    }
}
