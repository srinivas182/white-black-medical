<?php

declare(strict_types=1);

namespace App\Failures;

use App\Watch\Alarm;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A hospital calls the support, at any hour. Outside the centres, because HQ reads it: no patient may stand here.
 *
 * @property string $id
 * @property string $for_centre_id
 * @property string $alarm_id
 * @property ?string $practice_id
 * @property string $name
 * @property string $phone
 * @property string $words
 * @property string $key
 * @property ?Carbon $back_at
 * @property Carbon $created_at
 * @property-read Alarm $alarm
 */
final class NightCall extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['for_centre_id', 'alarm_id', 'practice_id', 'name', 'phone', 'words', 'key', 'back_at'];

    protected $attributes = ['practice_id' => null, 'back_at' => null];

    protected function casts(): array
    {
        return ['name' => 'encrypted', 'phone' => 'encrypted', 'words' => 'encrypted', 'back_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<Alarm, $this> */
    public function alarm(): BelongsTo
    {
        return $this->belongsTo(Alarm::class);
    }
}
