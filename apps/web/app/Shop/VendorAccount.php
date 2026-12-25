<?php

declare(strict_types=1);

namespace App\Shop;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A bank account to which centres pay a vendor. The newest one that has started counts.
 *
 * @property string $id
 * @property string $vendor_id
 * @property string $details
 * @property string $state waiting, agreed or stopped
 * @property string $asked_by
 * @property ?string $agreed_by
 * @property bool $first
 * @property ?Carbon $starts_at
 * @property Carbon $created_at
 */
final class VendorAccount extends Model
{
    use HasUuids;

    protected $fillable = ['vendor_id', 'details', 'state', 'asked_by', 'agreed_by', 'first', 'starts_at'];

    protected $hidden = ['details'];

    protected $attributes = ['agreed_by' => null, 'first' => false, 'starts_at' => null];

    protected function casts(): array
    {
        return ['details' => 'encrypted', 'first' => 'boolean', 'starts_at' => 'datetime'];
    }
}
