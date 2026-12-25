<?php

declare(strict_types=1);

namespace App\Delivery;

use App\Buying\Order;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One machine that a technician sets up. When it is safe, this is the certificate.
 *
 * @property string $id
 * @property int $number
 * @property string $order_id
 * @property string $order_line_id
 * @property string $vendor_id
 * @property string $branch_id
 * @property ?string $technician_id
 * @property string $stage open, planned, unsafe or done
 * @property string $product
 * @property bool $radiation
 * @property ?string $sent_serial
 * @property ?string $day
 * @property ?string $serial
 * @property array<string, string> $checks ok, no or not (not needed)
 * @property ?string $reading
 * @property ?string $words
 * @property ?string $next_on
 * @property ?string $worker
 * @property ?string $signer
 * @property ?string $proof code, wait or centre
 * @property ?string $problem
 * @property int $code_tries
 * @property ?string $code
 * @property bool $photo
 * @property ?Carbon $ended_at
 * @property ?Carbon $signed_at
 * @property Carbon $created_at
 * @property-read Order $order
 * @property-read ?CrewMember $technician
 */
final class SetupJob extends Model
{
    use HasUuids;

    protected $fillable = ['order_id', 'order_line_id', 'vendor_id', 'branch_id', 'technician_id', 'stage', 'product', 'radiation', 'sent_serial', 'day', 'serial', 'checks', 'reading', 'words', 'next_on', 'worker', 'signer', 'proof', 'problem', 'code_tries', 'code', 'photo', 'ended_at', 'signed_at'];

    protected $attributes = ['stage' => 'open', 'radiation' => false, 'checks' => '{}', 'code_tries' => 0, 'photo' => false];

    protected $hidden = ['code', 'signer', 'worker'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'radiation' => 'boolean', 'photo' => 'boolean', 'checks' => 'array', 'code_tries' => 'integer', 'worker' => 'encrypted', 'signer' => 'encrypted', 'code' => 'encrypted', 'ended_at' => 'datetime', 'signed_at' => 'datetime'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<CrewMember, $this> */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(CrewMember::class, 'technician_id');
    }

    /** Good for the wall only when the centre has signed too. */
    public function isSigned(): bool
    {
        return $this->stage === 'done' && in_array($this->proof, ['code', 'centre'], true);
    }
}
