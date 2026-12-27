<?php

declare(strict_types=1);

namespace App\Lab;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tubes that travel together: to one laboratory, kept in one way.
 *
 * @property string $id
 * @property string $lab_id
 * @property string $keep
 * @property string $code
 * @property string $carrier
 * @property Carbon $sent_at
 * @property Carbon $expected_at
 * @property ?Carbon $here_at
 * @property string $packed_by
 * @property ?string $carry For the courier, on the outside
 * @property string $watch open or seen: it was too warm or too cold
 * @property ?string $watch_words
 * @property ?string $watch_by
 * @property ?Carbon $watch_at
 * @property LabPlace $lab
 */
final class LabBag extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'lab_bags';

    protected $fillable = ['lab_id', 'keep', 'code', 'carrier', 'sent_at', 'expected_at', 'here_at', 'packed_by', 'key', 'carry', 'watch', 'watch_words', 'watch_by', 'watch_at'];

    protected $attributes = ['watch' => ''];

    protected function casts(): array
    {
        return ['code' => LockedByCentre::class, 'carrier' => LockedByCentre::class, 'sent_at' => 'datetime', 'expected_at' => 'datetime', 'here_at' => 'datetime', 'carry' => LockedByCentre::class, 'watch_words' => LockedByCentre::class, 'watch_at' => 'datetime'];
    }

    /** @return BelongsTo<LabPlace, $this> */
    public function lab(): BelongsTo
    {
        return $this->belongsTo(LabPlace::class, 'lab_id');
    }
}
