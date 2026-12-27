<?php

declare(strict_types=1);

namespace App\Collecting;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * How warm a bag may be, as the handbook of the laboratory says. A person of the centre copied it from there.
 *
 * @property string $id
 * @property string $lab_id
 * @property string $keep
 * @property float $low
 * @property float $high
 * @property string $copied_by
 * @property string $copied_on
 */
final class KeepLimit extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'lab_limits';

    protected $fillable = ['lab_id', 'keep', 'low', 'high', 'copied_by', 'copied_on'];

    protected function casts(): array
    {
        return ['low' => 'float', 'high' => 'float'];
    }
}
