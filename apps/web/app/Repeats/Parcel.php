<?php

declare(strict_types=1);

namespace App\Repeats;

use App\Patients\Patient;
use App\Scripts\Prescription;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Medicine that a pharmacy has made ready. It counts as given only when somebody has it in the hand.
 *
 * @phpstan-type Who array{pharmacy: string, pharmacist: string, registration: string, phone: string, note: string}
 *
 * @property string $id
 * @property string $patient_id
 * @property string $prescription_id
 * @property string $state ready, sent, miss, done or back
 * @property string $way counter or home
 * @property list<array{line: int, amount: int}> $items
 * @property Who $who
 * @property bool $cold
 * @property string $day
 * @property ?string $due_on
 * @property ?bool $in_time
 * @property string $code
 * @property int $code_tries
 * @property ?string $receiver
 * @property ?array{name: string, kind: string} $bringer
 * @property ?string $carry
 * @property ?string $taker
 * @property ?string $no_code
 * @property ?string $why
 * @property ?Carbon $sent_at
 * @property ?Carbon $ended_at
 * @property ?Carbon $nudged_at
 * @property Carbon $created_at
 * @property Patient $patient
 * @property Prescription $script
 */
final class Parcel extends Model
{
    use BelongsToCentre, HasUuids;

    public const array OPEN = ['ready', 'sent', 'miss'];

    protected $table = 'script_parcels';

    protected $fillable = ['patient_id', 'prescription_id', 'state', 'way', 'items', 'who', 'cold', 'day', 'due_on', 'in_time', 'code', 'code_tries', 'receiver', 'bringer', 'carry', 'taker', 'no_code', 'why', 'sent_at', 'ended_at', 'nudged_at', 'key'];

    protected $attributes = ['state' => 'ready', 'way' => 'counter', 'code_tries' => 0, 'receiver' => null, 'bringer' => null, 'carry' => null, 'taker' => null, 'no_code' => null, 'why' => null, 'sent_at' => null, 'ended_at' => null, 'nudged_at' => null];

    protected function casts(): array
    {
        return array_fill_keys(['items', 'who', 'code', 'receiver', 'bringer', 'carry', 'taker', 'no_code', 'why'], LockedByCentre::class) + ['cold' => 'boolean', 'in_time' => 'boolean', 'code_tries' => 'integer', 'sent_at' => 'datetime', 'ended_at' => 'datetime', 'nudged_at' => 'datetime'];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withoutGlobalScope('real');
    }

    /** @return BelongsTo<Prescription, $this> */
    public function script(): BelongsTo
    {
        return $this->belongsTo(Prescription::class, 'prescription_id');
    }

    /** How much of one medicine lies ready somewhere, so nobody else gives it too. */
    public static function held(string $scriptId, int $line, ?string $except = null): int
    {
        return (int) self::query()->where('prescription_id', $scriptId)->whereIn('state', self::OPEN)->when($except, fn ($q) => $q->whereKeyNot($except))->get()
            ->sum(fn (Parcel $p): int => array_sum(array_column(array_filter($p->items, fn (array $i): bool => $i['line'] === $line), 'amount')));
    }
}
