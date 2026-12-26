<?php

declare(strict_types=1);

namespace App\Finance;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * That a file of the bank was read. The file itself is not kept.
 *
 * @property string $id
 * @property ?string $account_mark
 * @property ?string $account_end
 * @property string $from_on
 * @property string $to_on
 * @property int $added
 * @property int $known
 * @property string $made_by
 * @property Carbon $created_at
 */
final class BankFile extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['account_mark', 'account_end', 'from_on', 'to_on', 'added', 'known', 'made_by'];

    protected function casts(): array
    {
        return ['from_on' => 'string', 'to_on' => 'string', 'added' => 'integer', 'known' => 'integer'];
    }
}
