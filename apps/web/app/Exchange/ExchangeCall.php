<?php

declare(strict_types=1);

namespace App\Exchange;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One time that a system asked. Nobody can change a line, and what was read does not stand in it.
 *
 * @property int $id
 * @property string $system_id
 * @property ?string $yes_id
 * @property string $what key, or the kind of data
 * @property string $result read or refused
 * @property ?string $why
 * @property int $many
 * @property int $ms
 * @property Carbon $created_at
 */
final class ExchangeCall extends Model
{
    use BelongsToCentre;

    public const null UPDATED_AT = null;

    protected $fillable = ['system_id', 'yes_id', 'what', 'result', 'why', 'many', 'ms'];

    protected $attributes = ['yes_id' => null, 'why' => null, 'many' => 0, 'ms' => 0];

    protected function casts(): array
    {
        return ['many' => 'integer', 'ms' => 'integer'];
    }
}
