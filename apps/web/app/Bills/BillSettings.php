<?php

declare(strict_types=1);

namespace App\Bills;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use App\Tenancy\CentreContext;
use Illuminate\Database\Eloquent\Model;

/**
 * What stands on the bills of this centre. One line per centre.
 *
 * @property ?string $address
 * @property ?string $bank_details
 * @property int $free_discount
 * @property int $small_difference_cents Up to this a reason is enough
 */
final class BillSettings extends Model
{
    use BelongsToCentre;

    public $incrementing = false;

    protected $primaryKey = 'centre_id';

    protected $keyType = 'string';

    protected $fillable = ['address', 'bank_details', 'free_discount', 'small_difference_cents'];

    protected $attributes = ['address' => null, 'bank_details' => null, 'free_discount' => 0, 'small_difference_cents' => 0];

    protected function casts(): array
    {
        return ['bank_details' => LockedByCentre::class, 'free_discount' => 'integer', 'small_difference_cents' => 'integer'];
    }

    public static function current(): self
    {
        return self::query()->find(app(CentreContext::class)->requireCentreId()) ?? new self;
    }
}
