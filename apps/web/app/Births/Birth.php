<?php

declare(strict_types=1);

namespace App\Births;

use App\Patients\Patient;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One birth, in the file of the mother.
 *
 * @property string $id
 * @property string $patient_id
 * @property string $born_on
 * @property array{time: string, place: string, way: string, weeks: int, loss: ?int, words: string} $about
 * @property ?array{who: string, name: string, signs: list<string>, now: bool, day: string} $alert
 * @property Carbon $created_at
 * @property Patient $patient
 */
final class Birth extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['patient_id', 'born_on', 'about', 'alert', 'made_by', 'key'];

    protected function casts(): array
    {
        return ['about' => LockedByCentre::class, 'alert' => LockedByCentre::class];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return HasMany<BirthBaby, $this> */
    public function babies(): HasMany
    {
        return $this->hasMany(BirthBaby::class)->orderBy('position');
    }

    /** @return HasMany<BirthCheck, $this> */
    public function checks(): HasMany
    {
        return $this->hasMany(BirthCheck::class)->orderBy('created_at');
    }
}
