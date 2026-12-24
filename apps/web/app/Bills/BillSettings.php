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
 */
final class BillSettings extends Model
{
    use BelongsToCentre;

    public $incrementing = false;

    protected $primaryKey = 'centre_id';

    protected $keyType = 'string';

    protected $fillable = ['address', 'bank_details', 'free_discount'];

    protected $attributes = ['address' => null, 'bank_details' => null, 'free_discount' => 0];

    protected function casts(): array
    {
        return ['bank_details' => LockedByCentre::class, 'free_discount' => 'integer'];
    }

    public static function current(): self
    {
        return self::query()->find(app(CentreContext::class)->requireCentreId()) ?? new self;
    }
}
