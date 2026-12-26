<?php

declare(strict_types=1);

namespace App\PhoneDesk;

use App\Patients\Patient;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One call, until it is finished. What was said is never recorded.
 *
 * @property string $id
 * @property ?string $patient_id
 * @property string $way in, out or missed
 * @property string $about
 * @property ?string $name
 * @property ?string $phone
 * @property ?string $phone_mark
 * @property ?string $words
 * @property string $state open or done
 * @property ?string $ended
 * @property ?string $owner_id
 * @property ?string $next_on
 * @property string $part
 * @property int $tries
 * @property int $wrongs
 * @property ?Carbon $proven_at
 * @property ?string $proven_by
 * @property ?string $made_by
 * @property ?Carbon $ended_at
 * @property Carbon $created_at
 * @property ?Patient $patient
 */
final class PhoneCall extends Model
{
    use BelongsToCentre, HasUuids;

    protected $attributes = ['state' => 'open', 'ended' => null, 'patient_id' => null, 'name' => null, 'phone' => null, 'words' => null, 'owner_id' => null, 'next_on' => null, 'part' => 'any', 'tries' => 0, 'wrongs' => 0, 'proven_at' => null, 'proven_by' => null, 'made_by' => null];

    protected $table = 'phone_calls';

    protected $fillable = ['patient_id', 'way', 'about', 'name', 'phone', 'phone_mark', 'words', 'state', 'ended', 'owner_id', 'next_on', 'part', 'tries', 'wrongs', 'proven_at', 'proven_by', 'made_by', 'ended_at', 'key'];

    protected function casts(): array
    {
        return [
            'name' => LockedByCentre::class, 'phone' => LockedByCentre::class, 'words' => LockedByCentre::class,
            'tries' => 'integer', 'wrongs' => 'integer', 'proven_at' => 'datetime', 'ended_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return HasMany<PhoneTry, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PhoneTry::class, 'call_id')->orderBy('created_at')->orderBy('id');
    }
}
