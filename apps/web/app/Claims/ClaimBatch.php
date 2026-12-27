<?php

declare(strict_types=1);

namespace App\Claims;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Claims that were sent with one tap.
 *
 * @property string $id
 * @property int $number
 * @property int $many
 * @property int $cents
 * @property string $made_by
 * @property Carbon $created_at
 */
final class ClaimBatch extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['id', 'number', 'many', 'cents', 'made_by'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'many' => 'integer', 'cents' => 'integer'];
    }
}
