<?php

declare(strict_types=1);

namespace App\Rounds;

use App\Patients\Patient;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One visit at a home.
 *
 * @property string $id
 * @property string $patient_id
 * @property string $staff_member_id
 * @property string $day
 * @property string $state plan, done, away, no or off
 * @property string $need none, soon or now
 * @property ?Carbon $seen_at
 * @property array{address: string, why: string, careful: string, tasks: list<array{key: string, title: string}>} $about
 * @property ?string $answer
 * @property string $made_by
 * @property Patient $patient
 */
final class Round extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['patient_id', 'staff_member_id', 'day', 'state', 'need', 'seen_at', 'about', 'answer', 'made_by', 'key'];

    protected function casts(): array
    {
        return ['about' => LockedByCentre::class, 'answer' => LockedByCentre::class, 'seen_at' => 'datetime'];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return HasMany<RoundLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(RoundLine::class)->orderBy('at')->orderBy('created_at');
    }
}
