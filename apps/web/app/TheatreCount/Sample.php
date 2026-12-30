<?php

declare(strict_types=1);

namespace App\TheatreCount;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use App\Theatre\TheatreCase;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Something that was taken out to be looked at in a laboratory. It is on the list until somebody there has it.
 *
 * @property string $id
 * @property string $key
 * @property string $case_id
 * @property int $number
 * @property string $code
 * @property string $what
 * @property 'left'|'right'|'both'|'none' $side
 * @property ?string $keep
 * @property ?string $over
 * @property string $made_by
 * @property string $second_id
 * @property ?string $gone_by
 * @property ?Carbon $gone_at
 * @property ?string $gone_who
 * @property ?string $gone_to
 * @property ?string $here_by
 * @property ?Carbon $here_at
 * @property ?string $here_number
 * @property ?string $off_by
 * @property ?Carbon $off_at
 * @property ?string $off_words
 * @property Carbon $created_at
 * @property TheatreCase $case
 */
final class Sample extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'theatre_samples';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['key', 'case_id', 'number', 'code', 'what', 'side', 'keep', 'over', 'made_by', 'second_id', 'gone_by', 'gone_at', 'gone_who', 'gone_to', 'here_by', 'here_at', 'here_number', 'off_by', 'off_at', 'off_words'];

    protected $attributes = ['keep' => null, 'over' => null, 'gone_by' => null, 'gone_at' => null, 'gone_who' => null, 'gone_to' => null, 'here_by' => null, 'here_at' => null, 'here_number' => null, 'off_by' => null, 'off_at' => null, 'off_words' => null];

    protected function casts(): array
    {
        return ['number' => 'integer', 'what' => LockedByCentre::class, 'keep' => LockedByCentre::class, 'over' => LockedByCentre::class, 'off_words' => LockedByCentre::class, 'gone_at' => 'datetime', 'here_at' => 'datetime', 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<TheatreCase, $this> */
    public function case(): BelongsTo
    {
        return $this->belongsTo(TheatreCase::class);
    }
}
