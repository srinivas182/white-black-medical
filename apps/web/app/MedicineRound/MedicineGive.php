<?php

declare(strict_types=1);

namespace App\MedicineRound;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One answer to "did this person get this medicine?". Never deleted.
 *
 * @property string $id
 * @property string $key
 * @property string $made_by
 * @property string $stay_id
 * @property string $patient_id
 * @property string $medicine_id
 * @property ?Carbon $due_at
 * @property 'given'|'refused'|'not'|'later' $kind
 * @property ?string $why
 * @property ?string $words
 * @property ?string $amount
 * @property ?array<string, string> $reasons
 * @property ?Carbon $done_at
 * @property ?string $done_by
 * @property bool $band
 * @property bool $box
 * @property ?string $item_id
 * @property string $batch
 * @property ?string $use_id
 * @property bool $two
 * @property ?string $second_by
 * @property ?Carbon $second_at
 * @property ?Carbon $undone_at
 * @property ?string $undone_by
 * @property ?string $undone_words
 * @property Carbon $created_at
 */
final class MedicineGive extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['key', 'made_by', 'stay_id', 'patient_id', 'medicine_id', 'due_at', 'kind', 'why', 'words', 'amount', 'reasons', 'done_at', 'done_by', 'band', 'box', 'item_id', 'batch', 'use_id', 'two', 'second_by', 'second_at', 'undone_at', 'undone_by', 'undone_words'];

    protected $attributes = ['due_at' => null, 'why' => null, 'words' => null, 'amount' => null, 'reasons' => null, 'done_at' => null, 'done_by' => null, 'band' => false, 'box' => false, 'item_id' => null, 'batch' => '', 'use_id' => null, 'two' => false, 'second_by' => null, 'second_at' => null, 'undone_at' => null, 'undone_by' => null, 'undone_words' => null];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'done_at' => 'datetime', 'second_at' => 'datetime', 'undone_at' => 'datetime', 'band' => 'boolean', 'box' => 'boolean', 'two' => 'boolean', 'words' => LockedByCentre::class, 'amount' => LockedByCentre::class, 'reasons' => LockedByCentre::class, 'undone_words' => LockedByCentre::class];
    }

    /** @return Builder<self> Prepared, and nobody has given it or taken it back */
    public static function ready(): Builder
    {
        return self::query()->whereNull('done_at')->whereNull('undone_at')->where('kind', 'given');
    }
}
