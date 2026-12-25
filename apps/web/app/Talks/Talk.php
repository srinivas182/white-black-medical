<?php

declare(strict_types=1);

namespace App\Talks;

use App\Centres\StaffMember;
use App\Patients\Patient;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A question to another doctor about one patient.
 *
 * @phpstan-type Shown array{age: string, sex: string, name?: string, allergies?: string, medicines?: string, vitals?: array{at: ?string, values: array<string, int|float|string>}}
 * @phpstan-type Yes array{by: string, name: string, how: string, at: string, lines?: list<list<array{0: int, 1: int}>>}
 *
 * @property string $id
 * @property string $centre_id
 * @property string $patient_id
 * @property string $asked_by
 * @property string $kind team, named or nameless
 * @property bool $urgent
 * @property string $question
 * @property Shown $shown
 * @property ?Yes $yes
 * @property ?string $ended
 * @property ?string $end_words
 * @property ?string $ended_by
 * @property ?Carbon $ended_at
 * @property Carbon $created_at
 * @property Patient $patient
 * @property StaffMember $asker
 * @property Collection<int, TalkGuest> $guests
 * @property Collection<int, TalkLine> $lines
 */
final class Talk extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['patient_id', 'asked_by', 'kind', 'urgent', 'question', 'shown', 'yes', 'ended', 'end_words', 'ended_by', 'ended_at', 'key'];

    protected $attributes = ['yes' => null, 'ended' => null, 'end_words' => null, 'ended_by' => null, 'ended_at' => null];

    protected function casts(): array
    {
        return ['urgent' => 'boolean', 'question' => LockedByCentre::class, 'shown' => LockedByCentre::class, 'yes' => LockedByCentre::class, 'end_words' => LockedByCentre::class, 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withoutGlobalScope('real');
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'asked_by');
    }

    /** @return HasMany<TalkGuest, $this> */
    public function guests(): HasMany
    {
        return $this->hasMany(TalkGuest::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return HasMany<TalkLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(TalkLine::class)->orderBy('created_at')->orderBy('id');
    }
}
