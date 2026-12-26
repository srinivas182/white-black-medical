<?php

declare(strict_types=1);

namespace App\Packages;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * What a centre or a vendor owes HQ for one month. Never changed: a mistake gets a credit note.
 *
 * @property string $id
 * @property int $number
 * @property ?string $corrects_id
 * @property ?string $for_centre_id
 * @property ?string $vendor_id One of the two is filled
 * @property string $month
 * @property string $day
 * @property string $due_day
 * @property int $total_cents
 * @property int $vat_cents
 * @property array{from: array{name: string, address: string, vat: ?string, bank: string}, to: array{name: string, address: ?string, vat: ?string}, lines: list<array{title: string, units: int, unit: string, price: int, amount: int}>, vatRate: int, reason?: string} $details
 * @property Carbon $created_at
 */
final class Invoice extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    protected $table = 'hq_invoices';

    protected $fillable = ['number', 'corrects_id', 'for_centre_id', 'vendor_id', 'month', 'day', 'due_day', 'total_cents', 'vat_cents', 'details'];

    protected $attributes = ['corrects_id' => null];

    protected function casts(): array
    {
        return ['month' => 'string', 'day' => 'string', 'due_day' => 'string', 'total_cents' => 'integer', 'vat_cents' => 'integer', 'details' => 'encrypted:array'];
    }

    /** @return HasMany<InvoicePayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return HasOne<self, $this> */
    public function creditNote(): HasOne
    {
        return $this->hasOne(self::class, 'corrects_id');
    }

    public function open(): int
    {
        return $this->total_cents + ($this->creditNote->total_cents ?? 0) - (int) $this->payments->sum('amount_cents');
    }

    public function state(string $today): string
    {
        $open = $this->open();

        return match (true) {
            $this->corrects_id !== null => 'credit',
            $open < 0 => 'give_back',
            $this->creditNote !== null => 'cancelled',
            $open === 0 => 'paid',
            $this->due_day < $today => 'late',
            default => 'open',
        };
    }
}
