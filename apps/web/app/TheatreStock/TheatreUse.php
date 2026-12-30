<?php

declare(strict_types=1);

namespace App\TheatreStock;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use App\Theatre\TheatreCase;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One thing that an operation used, with its batch. Never changed: a mistake is taken back and stays readable.
 *
 * @property string $id
 * @property string $key
 * @property string $case_id
 * @property ?string $patient_id
 * @property string $item_id
 * @property string $stock_id
 * @property int $move_id
 * @property 'stays'|'used'|'opened' $way
 * @property int $amount
 * @property string $serial
 * @property ?string $place
 * @property ?string $brought
 * @property bool $scanned
 * @property ?string $stop
 * @property ?string $over
 * @property string $day
 * @property string $made_by
 * @property ?string $settled_by
 * @property ?Carbon $settled_at
 * @property ?string $settled_words
 * @property ?string $undone_by
 * @property ?Carbon $undone_at
 * @property ?string $undone_words
 * @property ?string $out_case_id
 * @property ?string $out_by
 * @property ?Carbon $out_at
 * @property ?string $out_words
 * @property Carbon $created_at
 * @property TheatreCase $case
 */
final class TheatreUse extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'theatre_uses';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['key', 'case_id', 'patient_id', 'item_id', 'stock_id', 'move_id', 'way', 'amount', 'serial', 'place', 'brought', 'scanned', 'stop', 'over', 'day', 'made_by', 'settled_by', 'settled_at', 'settled_words', 'undone_by', 'undone_at', 'undone_words', 'out_case_id', 'out_by', 'out_at', 'out_words'];

    protected $attributes = ['out_case_id' => null, 'out_by' => null, 'out_at' => null, 'out_words' => null, 'patient_id' => null, 'serial' => '', 'place' => null, 'brought' => null, 'scanned' => false, 'stop' => null, 'over' => null, 'settled_by' => null, 'settled_at' => null, 'settled_words' => null, 'undone_by' => null, 'undone_at' => null, 'undone_words' => null];

    protected function casts(): array
    {
        return ['move_id' => 'integer', 'amount' => 'integer', 'scanned' => 'boolean', 'place' => LockedByCentre::class, 'over' => LockedByCentre::class, 'undone_words' => LockedByCentre::class, 'out_words' => LockedByCentre::class, 'out_at' => 'datetime', 'day' => 'string', 'settled_at' => 'datetime', 'undone_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<TheatreCase, $this> */
    public function case(): BelongsTo
    {
        return $this->belongsTo(TheatreCase::class, 'case_id');
    }
}
