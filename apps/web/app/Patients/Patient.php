<?php

declare(strict_types=1);

namespace App\Patients;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A person in the files of one centre. An account can be linked to it, see CareLink.
 *
 * @property string $id
 * @property int $file_number
 * @property string $first_name
 * @property string $last_name
 * @property string $birth_date
 * @property ?string $id_number
 * @property string $id_kind za, passport or none
 * @property ?string $phone
 * @property string $sex female, male or other
 * @property string $payer cash or medical_aid
 * @property ?array{scheme: string, plan: string, member: string, dependant: string} $medical_aid
 * @property ?string $messages yes, no or stop. Null: not asked
 * @property bool $unchecked Made by the patient online, nobody at the desk has seen who it is
 * @property ?array{kind: string, number: string} $typed_id What the patient typed, until it is checked
 * @property ?string $merged_into
 * @property ?string $old_number File number of the system before this one
 * @property Carbon $created_at
 */
final class Patient extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['file_number', 'first_name', 'last_name', 'birth_date', 'id_number', 'id_kind', 'phone', 'sex', 'payer', 'medical_aid', 'messages', 'id_mark', 'phone_mark', 'birth_mark', 'name_marks', 'seconds', 'registered_by', 'unchecked', 'typed_id', 'merged_into', 'old_number'];

    protected $attributes = ['messages' => null, 'unchecked' => false, 'typed_id' => null, 'merged_into' => null, 'old_number' => null];

    protected $hidden = ['id_mark', 'phone_mark', 'birth_mark', 'name_marks'];

    /** A file that was put together with another one is not a patient any more. */
    protected static function booted(): void
    {
        self::addGlobalScope('real', fn (Builder $q) => $q->whereNull('merged_into'));
    }

    protected function casts(): array
    {
        return [
            'first_name' => LockedByCentre::class, 'last_name' => LockedByCentre::class, 'birth_date' => LockedByCentre::class,
            'id_number' => LockedByCentre::class, 'phone' => LockedByCentre::class, 'medical_aid' => LockedByCentre::class, 'typed_id' => LockedByCentre::class, 'unchecked' => 'boolean',
        ];
    }

    public function name(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }
}
