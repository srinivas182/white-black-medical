<?php

declare(strict_types=1);

namespace App\FirstHour;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One thing to do for one patient. It ends once, with a person and a time.
 *
 * @property string $id
 * @property string $arrival_id
 * @property ?string $form_id
 * @property string $kind
 * @property string $words
 * @property int $place
 * @property ?Carbon $due_at
 * @property string $made_by
 * @property ?string $done_by
 * @property ?Carbon $done_at
 * @property ?string $off_by
 * @property ?Carbon $off_at
 * @property ?string $end_words
 * @property Carbon $created_at
 */
final class ArrivalTask extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'arrival_tasks';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['arrival_id', 'form_id', 'kind', 'words', 'place', 'due_at', 'made_by', 'done_by', 'done_at', 'off_by', 'off_at', 'end_words'];

    protected $attributes = ['form_id' => null, 'due_at' => null, 'done_by' => null, 'done_at' => null, 'off_by' => null, 'off_at' => null, 'end_words' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'end_words' => LockedByCentre::class, 'place' => 'integer', 'due_at' => 'datetime', 'done_at' => 'datetime', 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function open(): bool
    {
        return $this->done_at === null && $this->off_at === null;
    }

    /** Only when the hospital has signed minutes for it. */
    public function late(): bool
    {
        return $this->open() && $this->due_at?->isPast() === true;
    }
}
