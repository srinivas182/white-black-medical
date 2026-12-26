<?php

declare(strict_types=1);

namespace App\Finance;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A cost that comes back every month.
 *
 * @property string $id
 * @property string $kind
 * @property array{name: string, from: string} $about
 * @property int $cents
 * @property int $vat_cents
 * @property int $day_of_month
 * @property string $from_month
 * @property ?string $until
 * @property string $made_by
 * @property ?string $approved_by
 */
final class CostRepeat extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['kind', 'about', 'cents', 'vat_cents', 'day_of_month', 'from_month', 'until', 'made_by', 'approved_by'];

    protected $attributes = ['until' => null, 'approved_by' => null];

    protected function casts(): array
    {
        return ['about' => LockedByCentre::class, 'cents' => 'integer', 'vat_cents' => 'integer', 'day_of_month' => 'integer', 'from_month' => 'string', 'until' => 'string'];
    }
}
