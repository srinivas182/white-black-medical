<?php

declare(strict_types=1);

namespace App\Sharing;

use App\Identity\Account;
use App\Identity\Person;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A patient lets one centre read the passport: what, and until when.
 *
 * @property string $id
 * @property string $account_id
 * @property string $person_id
 * @property ?string $for_centre_id
 * @property ?string $patient_id
 * @property string $state asked, ready, open, ended or refused
 * @property ?string $asked_by
 * @property ?string $reason
 * @property list<string> $shows
 * @property list<string> $hides
 * @property ?int $hours
 * @property ?string $code
 * @property ?Carbon $code_ends_at
 * @property ?string $opened_by
 * @property ?string $known_by
 * @property ?Carbon $opened_at
 * @property ?Carbon $ends_at
 * @property Carbon $created_at
 * @property Person $person
 */
final class Share extends Model
{
    use HasUuids;

    /** A question that nobody answered goes away after a day. */
    public const int QUESTION_HOURS = 24;

    protected $table = 'passport_shares';

    protected $fillable = ['account_id', 'person_id', 'for_centre_id', 'patient_id', 'state', 'asked_by', 'reason', 'shows', 'hides', 'hours', 'code', 'code_ends_at', 'opened_by', 'known_by', 'opened_at', 'ends_at'];

    protected $attributes = ['shows' => '[]', 'hides' => '[]', 'for_centre_id' => null, 'patient_id' => null, 'asked_by' => null, 'reason' => null, 'hours' => null, 'code' => null, 'code_ends_at' => null, 'opened_by' => null, 'known_by' => null, 'opened_at' => null, 'ends_at' => null];

    protected function casts(): array
    {
        return ['shows' => 'array', 'hides' => 'array', 'hours' => 'integer', 'asked_by' => 'encrypted', 'opened_by' => 'encrypted', 'code_ends_at' => 'datetime', 'opened_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return HasMany<Look, $this> */
    public function looks(): HasMany
    {
        return $this->hasMany(Look::class)->orderByDesc('id');
    }

    /** Questions of centres that this person has not answered. */
    public static function waiting(Account $account): int
    {
        return self::query()->where(['account_id' => $account->id, 'state' => 'asked'])->where('created_at', '>', now()->subHours(self::QUESTION_HOURS))->count();
    }

    /** The state as it counts now. Nobody has to tidy up for a yes to end. */
    public function now(): string
    {
        return match (true) {
            $this->state === 'open' && ! $this->ends_at?->isFuture() => 'ended',
            $this->state === 'ready' && ! $this->code_ends_at?->isFuture() => 'lapsed',
            $this->state === 'asked' && $this->created_at->lt(now()->subHours(self::QUESTION_HOURS)) => 'lapsed',
            default => $this->state,
        };
    }
}
