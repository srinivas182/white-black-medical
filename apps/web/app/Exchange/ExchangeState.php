<?php

declare(strict_types=1);

namespace App\Exchange;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * For HQ: does it work at this centre. Nothing about a person and no name of a system.
 *
 * @property string $for_centre_id
 * @property int $systems
 * @property string $day
 * @property int $answered
 * @property int $refused
 * @property int $slow
 * @property ?Carbon $worked_at
 */
final class ExchangeState extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'for_centre_id';

    protected $keyType = 'string';

    protected $fillable = ['for_centre_id', 'systems', 'day', 'answered', 'refused', 'slow', 'worked_at'];

    protected $attributes = ['systems' => 0, 'answered' => 0, 'refused' => 0, 'slow' => 0, 'worked_at' => null];

    protected function casts(): array
    {
        return ['systems' => 'integer', 'answered' => 'integer', 'refused' => 'integer', 'slow' => 'integer', 'worked_at' => 'datetime'];
    }
}
