<?php

declare(strict_types=1);

namespace App\Bills;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody has seen this deposit on the bank statement.
 *
 * @property string $safe_move_id
 * @property string $checked_by
 * @property Carbon $created_at
 */
final class BankCheck extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['safe_move_id', 'checked_by'];
}
