<?php

declare(strict_types=1);

namespace App\Collecting;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The report of another laboratory that a result was typed from. Nobody can change it.
 *
 * @property string $id
 * @property string $result_id
 * @property string $number
 * @property string $signed
 * @property string $day
 */
final class ResultPaper extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'lab_papers';

    protected $fillable = ['result_id', 'number', 'signed', 'day'];

    protected function casts(): array
    {
        return ['number' => LockedByCentre::class, 'signed' => LockedByCentre::class];
    }
}
