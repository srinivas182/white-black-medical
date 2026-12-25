<?php

declare(strict_types=1);

namespace App\Bills;

use App\Prices\Payer;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A finished bill, or a credit note when corrects_id is filled. The database does not let us change it.
 *
 * @property string $id
 * @property int $number
 * @property ?string $corrects_id
 * @property string $patient_id
 * @property ?string $staff_member_id
 * @property Payer $payer
 * @property string $day
 * @property int $total_cents
 * @property int $vat_cents
 * @property int $discount_cents
 * @property array<string, mixed> $details
 * @property string $key
 * @property string $made_by
 * @property Carbon $created_at
 */
final class Bill extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['number', 'corrects_id', 'patient_id', 'staff_member_id', 'payer', 'day', 'total_cents', 'vat_cents', 'discount_cents', 'details', 'key', 'made_by', 'approved_by'];

    protected $attributes = ['corrects_id' => null];

    protected function casts(): array
    {
        return ['payer' => Payer::class, 'day' => 'string', 'details' => LockedByCentre::class, 'total_cents' => 'integer', 'vat_cents' => 'integer', 'discount_cents' => 'integer'];
    }

    /** @return HasMany<BillLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(BillLine::class)->orderBy('id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('number');
    }

    /** @return HasOne<self, $this> */
    public function creditNote(): HasOne
    {
        return $this->hasOne(self::class, 'corrects_id');
    }

    /** What is still to be paid. Below zero: the centre gives money back. */
    public function open(): int
    {
        return $this->total_cents + ($this->creditNote->total_cents ?? 0) - (int) $this->payments->sum('amount_cents');
    }

    public function state(): string
    {
        $open = $this->open();

        return match (true) {
            $open < 0 => 'give_back',
            // Only a part was taken back: the rest of a package.
            $this->creditNote !== null && $this->creditNote->total_cents === -$this->total_cents => 'cancelled',
            $open === 0 => 'paid',
            $open < $this->total_cents => 'part',
            default => 'open',
        };
    }
}
