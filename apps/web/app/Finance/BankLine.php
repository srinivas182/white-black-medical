<?php

declare(strict_types=1);

namespace App\Finance;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of the bank. Nobody can change it.
 *
 * @property string $id
 * @property string $file_id
 * @property string $day
 * @property int $cents Below zero: money went out
 * @property string $words
 * @property string $mark
 */
final class BankLine extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['file_id', 'day', 'cents', 'words', 'mark'];

    protected function casts(): array
    {
        return ['day' => 'string', 'cents' => 'integer', 'words' => LockedByCentre::class];
    }
}
