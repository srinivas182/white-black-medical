<?php

declare(strict_types=1);

namespace App\Partners;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What HQ owes a partner, line by line. The partner sends its own invoice for it. Never changed: a mistake comes back in the next one.
 *
 * @property string $id
 * @property string $partner_id
 * @property int $number
 * @property list<array{invoice: string, number: int, centre: string, month: string, cents: int}> $lines
 * @property int $total_cents
 * @property string $made_id
 * @property string $made_by
 * @property Carbon $created_at
 * @property ?string $paid_on
 * @property ?string $paid_id
 * @property ?string $paid_by
 */
final class PartnerPaper extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'partner_papers';

    protected $fillable = ['partner_id', 'number', 'lines', 'total_cents', 'made_id', 'made_by', 'paid_on', 'paid_id', 'paid_by'];

    protected $attributes = ['paid_on' => null, 'paid_id' => null, 'paid_by' => null];

    protected function casts(): array
    {
        return ['lines' => 'array', 'total_cents' => 'integer', 'number' => 'integer', 'paid_on' => 'string', 'created_at' => 'datetime'];
    }
}
