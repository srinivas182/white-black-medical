<?php

declare(strict_types=1);

namespace App\OwnStart;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One doctor who begins alone. HQ reads this: only dates and counts, never a patient.
 *
 * @property string $for_centre_id
 * @property Carbon $begun_at
 * @property int $steps
 * @property int $exercises
 * @property Carbon $moved_at
 * @property string $kept_until
 * @property ?Carbon $sent_at
 * @property ?Carbon $opened_at
 * @property ?int $free_days
 * @property ?string $free_until
 * @property ?string $answer yes or no
 * @property ?int $price_cents
 * @property ?string $pays_from
 * @property ?string $answered_by
 * @property ?Carbon $answered_at
 * @property ?string $words
 * @property ?Carbon $ended_at
 */
final class OwnStart extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'for_centre_id';

    protected $keyType = 'string';

    protected $fillable = ['for_centre_id', 'begun_at', 'steps', 'exercises', 'moved_at', 'kept_until', 'sent_at', 'opened_at', 'free_days', 'free_until', 'answer', 'price_cents', 'pays_from', 'answered_by', 'answered_at', 'words', 'ended_at'];

    protected $attributes = ['steps' => 0, 'exercises' => 0, 'sent_at' => null, 'opened_at' => null, 'free_days' => null, 'free_until' => null, 'answer' => null, 'price_cents' => null, 'pays_from' => null, 'answered_by' => null, 'answered_at' => null, 'words' => null, 'ended_at' => null];

    protected function casts(): array
    {
        return ['begun_at' => 'datetime', 'moved_at' => 'datetime', 'sent_at' => 'datetime', 'opened_at' => 'datetime', 'answered_at' => 'datetime', 'ended_at' => 'datetime', 'steps' => 'integer', 'exercises' => 'integer', 'free_days' => 'integer', 'price_cents' => 'integer'];
    }
}
