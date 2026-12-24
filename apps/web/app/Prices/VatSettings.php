<?php

declare(strict_types=1);

namespace App\Prices;

use App\Tenancy\BelongsToCentre;
use App\Tenancy\CentreContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Is this centre registered for VAT? One line per centre.
 *
 * @property bool $registered
 * @property ?string $number
 */
final class VatSettings extends Model
{
    use BelongsToCentre;

    public $incrementing = false;

    protected $primaryKey = 'centre_id';

    protected $keyType = 'string';

    protected $fillable = ['registered', 'number'];

    protected $attributes = ['registered' => false, 'number' => null];

    protected function casts(): array
    {
        return ['registered' => 'boolean'];
    }

    public static function current(): self
    {
        return self::query()->find(app(CentreContext::class)->requireCentreId()) ?? new self;
    }

    /** The rate that applies to a service, in hundredths of a percent. */
    public function rateFor(Service $service, int $standardRate): int
    {
        return $this->registered && $service->vat_kind === 'standard' ? $standardRate : 0;
    }
}
