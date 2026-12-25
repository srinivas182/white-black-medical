<?php

declare(strict_types=1);

namespace App\Service;

use App\Shop\Branch;
use App\Shop\Vendor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A machine of a vendor that helps a centre while its own one is repaired.
 *
 * @property string $id
 * @property string $vendor_id
 * @property string $branch_id
 * @property string $name
 * @property string $serial
 * @property string $serial_plain
 * @property bool $radiation
 * @property bool $keeps_data
 * @property int $value_cents
 * @property string $good_until
 * @property string $stage home, away, repair or gone
 * @property-read Branch $branch
 * @property-read Vendor $vendor
 */
final class LoanMachine extends Model
{
    use HasUuids;

    protected $fillable = ['vendor_id', 'branch_id', 'name', 'serial', 'serial_plain', 'radiation', 'keeps_data', 'value_cents', 'good_until', 'stage'];

    protected $attributes = ['stage' => 'home'];

    protected function casts(): array
    {
        return ['radiation' => 'boolean', 'keeps_data' => 'boolean', 'value_cents' => 'integer'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return HasMany<Loan, $this> */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }
}
