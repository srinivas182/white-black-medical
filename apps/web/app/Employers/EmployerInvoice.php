<?php

declare(strict_types=1);

namespace App\Employers;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $employer_id
 * @property int $number
 * @property string $month
 * @property string $day
 * @property string $due_on
 * @property list<array{day: string, name: string, many: int, cents: int, vat_rate: int, amount: int, vat: int}> $lines
 * @property int $total_cents
 * @property int $vat_cents
 * @property array<string, ?string> $details
 * @property string $made_by
 * @property ?string $paid_on
 * @property ?string $paid_by
 * @property ?int $credit_number
 * @property ?string $credit_day
 * @property ?string $credit_why
 * @property ?string $credit_by
 */
final class EmployerInvoice extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'employer_invoices';

    protected $fillable = ['employer_id', 'number', 'month', 'day', 'due_on', 'lines', 'total_cents', 'vat_cents', 'details', 'made_by', 'paid_on', 'paid_by', 'credit_number', 'credit_day', 'credit_why', 'credit_by'];

    protected $attributes = ['paid_on' => null, 'paid_by' => null, 'credit_number' => null, 'credit_day' => null, 'credit_why' => null, 'credit_by' => null];

    protected function casts(): array
    {
        return ['lines' => 'array', 'details' => LockedByCentre::class, 'total_cents' => 'integer', 'vat_cents' => 'integer', 'number' => 'integer', 'credit_number' => 'integer'];
    }
}
