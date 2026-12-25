<?php

declare(strict_types=1);

namespace App\Updates;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Who has a new function. An update without a row here has not been started: nobody has it.
 *
 * @property string $key
 * @property string $state running, paused, back or done
 * @property int $percent
 * @property list<string> $first
 * @property int $step
 * @property ?string $why
 * @property Carbon $started_at
 * @property Carbon $step_at
 */
final class Update extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'state', 'percent', 'first', 'step', 'why', 'started_at', 'step_at'];

    protected $attributes = ['why' => null, 'percent' => 0, 'step' => 0];

    protected function casts(): array
    {
        return ['percent' => 'integer', 'step' => 'integer', 'first' => 'array', 'started_at' => 'datetime', 'step_at' => 'datetime'];
    }

    /** People have it now. Paused means: nobody new gets it, who has it keeps it. */
    public function isOut(): bool
    {
        return in_array($this->state, ['running', 'paused'], true);
    }
}
