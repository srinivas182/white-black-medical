<?php

declare(strict_types=1);

namespace App\Scripts;

use App\Centres\StaffMember;
use App\Patients\Patient;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Signed once and never changed. The database lets us only stop it.
 *
 * @phpstan-type Item array{name: string, strength: string, form: string, quantity: int, unit: string, words: ?string, how: string, schedule: string, times: int, until: string, every?: ?int}
 * @phpstan-type Document array{code: string, day: string, presentUntil: string, prescriber: array<string, string>, patient: array<string, string>, items: list<Item>, allergies: string, reasons: list<array{words: string, because: string}>}
 *
 * @property string $id
 * @property string $centre_id
 * @property int $number
 * @property string $patient_id
 * @property ?string $visit_id
 * @property string $staff_member_id
 * @property string $document
 * @property string $signed paper, service or practice
 * @property ?array{signature: string, certificate: string, accreditation: string, at: string} $seal
 * @property string $code
 * @property string $day
 * @property string $present_until
 * @property string $ends_on
 * @property Carbon $created_at
 * @property ?Carbon $stopped_at
 * @property ?string $stopped_because
 * @property Patient $patient
 * @property StaffMember $person
 */
final class Prescription extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['number', 'patient_id', 'visit_id', 'staff_member_id', 'document', 'signed', 'seal', 'code', 'day', 'present_until', 'ends_on', 'key', 'stopped_at', 'stopped_by', 'stopped_because'];

    protected $attributes = ['visit_id' => null, 'seal' => null, 'stopped_at' => null, 'stopped_because' => null];

    protected function casts(): array
    {
        return ['document' => LockedByCentre::class, 'seal' => LockedByCentre::class, 'code' => LockedByCentre::class, 'number' => 'integer', 'stopped_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return Document */
    public function read(): array
    {
        return json_decode($this->document, true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withoutGlobalScope('real');
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_member_id');
    }

    /** @return HasMany<Dispensing, $this> */
    public function given(): HasMany
    {
        return $this->hasMany(Dispensing::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return 'open'|'part'|'given'|'stopped'|'ended' */
    public function state(string $today): string
    {
        $given = $this->given->count();
        $left = 0;

        foreach ($given === 0 ? [] : $this->read()['items'] as $n => $item) {
            $left += ScriptReport::left($item, $this->given->where('item', $n));
        }

        return match (true) {
            $given > 0 && $left === 0 => 'given',
            $this->stopped_at !== null => 'stopped',
            $today > $this->ends_on, $given === 0 && $today > $this->present_until => 'ended',
            $given > 0 => 'part',
            default => 'open',
        };
    }
}
