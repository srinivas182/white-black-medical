<?php

declare(strict_types=1);

namespace App\Packages;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Money of a centre that arrived at HQ. Never changed.
 *
 * @property string $id
 * @property string $invoice_id
 * @property int $amount_cents
 * @property string $day
 * @property ?string $note
 * @property ?string $undoes_id
 * @property string $written_by
 */
final class InvoicePayment extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    protected $table = 'hq_invoice_payments';

    protected $fillable = ['invoice_id', 'amount_cents', 'day', 'note', 'undoes_id', 'key', 'written_by'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'day' => 'string'];
    }
}
