<?php

declare(strict_types=1);

namespace App\OwnPart;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the patient pays of a bill for a medical aid. A new amount is a new line, the old one is only marked as gone.
 *
 * @property string $id
 * @property string $bill_id
 * @property int $amount_cents
 * @property string $why
 * @property ?string $words
 * @property string $set_by
 * @property ?Carbon $gone_at
 * @property Carbon $created_at
 */
final class OwnPart extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['bill_id', 'amount_cents', 'why', 'words', 'set_by', 'gone_at'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'words' => LockedByCentre::class, 'gone_at' => 'datetime'];
    }
}
