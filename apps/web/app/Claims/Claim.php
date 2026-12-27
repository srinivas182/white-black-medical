<?php

declare(strict_types=1);

namespace App\Claims;

use App\Bills\Bill;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One claim for one bill of a medical aid.
 *
 * @property string $id
 * @property string $bill_id
 * @property string $patient_id
 * @property ?string $person_id Who treated
 * @property ?string $visit_id
 * @property string $day
 * @property string $until
 * @property string $state open, ready, given, closed or gone
 * @property ?list<array{code: string, words: string}> $codes
 * @property ?string $confirmed_by
 * @property ?Carbon $confirmed_at
 * @property ?string $question
 * @property ?array{auth: string, authUntil: ?string, referral: string} $extra
 * @property list<string> $looked
 * @property ?array<string, mixed> $packet
 * @property ?string $ready_by
 * @property ?Carbon $ready_at
 * @property ?Carbon $first_ready_at
 * @property ?array{way: string, on: string, reference: string, by: string} $given
 * @property ?string $back_until
 * @property ?string $closed
 * @property ?string $answer_id The newest answer of the medical aid. Null: none yet, or the claim was opened again
 * @property ?string $answer_kind
 * @property Carbon $created_at
 * @property Bill $bill
 */
final class Claim extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['bill_id', 'patient_id', 'person_id', 'visit_id', 'day', 'until', 'state', 'codes', 'confirmed_by', 'confirmed_at', 'question', 'extra', 'looked', 'packet', 'ready_by', 'ready_at', 'first_ready_at', 'given', 'back_until', 'closed', 'answer_id', 'answer_kind'];

    protected $attributes = ['state' => 'open', 'person_id' => null, 'visit_id' => null, 'codes' => null, 'confirmed_by' => null, 'question' => null, 'extra' => null, 'looked' => '[]', 'packet' => null, 'ready_by' => null, 'given' => null, 'back_until' => null, 'closed' => null, 'answer_id' => null, 'answer_kind' => null];

    /** @return BelongsTo<Bill, $this> */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    protected function casts(): array
    {
        return ['codes' => LockedByCentre::class, 'question' => LockedByCentre::class, 'extra' => LockedByCentre::class, 'packet' => LockedByCentre::class, 'given' => LockedByCentre::class, 'looked' => 'array', 'confirmed_at' => 'datetime', 'ready_at' => 'datetime', 'first_ready_at' => 'datetime'];
    }
}
