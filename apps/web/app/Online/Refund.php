<?php

declare(strict_types=1);

namespace App\Online;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Money that goes back to the card or account it came from.
 *
 * @property string $id
 * @property string $online_payment_id
 * @property string $bill_id
 * @property int $amount_cents
 * @property string $reason
 * @property string $state waiting, refused, sent, done or failed
 * @property ?string $note
 * @property string $asked_by
 * @property ?string $decided_by
 * @property ?Carbon $accepted_at
 * @property Carbon $created_at
 */
final class Refund extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['online_payment_id', 'bill_id', 'amount_cents', 'reason', 'state', 'note', 'key', 'asked_by', 'decided_by', 'accepted_at'];

    protected $attributes = ['state' => 'waiting', 'note' => null, 'decided_by' => null, 'accepted_at' => null];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'reason' => LockedByCentre::class, 'accepted_at' => 'datetime'];
    }
}
