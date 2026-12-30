<?php

declare(strict_types=1);

namespace App\AfterCare;

use App\Bills\Bill;
use App\FirstHour\Arrival;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What happens with the money after one emergency. No illness and no words of the care team stand here.
 *
 * @property string $id
 * @property string $arrival_id
 * @property ?Carbon $calm_at
 * @property ?string $calm_by
 * @property ?bool $emergency
 * @property ?array<string, int> $done
 * @property ?string $done_by
 * @property ?Carbon $done_at
 * @property ?string $payer
 * @property ?string $given_on
 * @property ?string $reference
 * @property ?Carbon $settled_at
 * @property ?string $settled_by
 * @property ?string $watch_on
 * @property ?string $watch_words
 * @property ?string $bill_id
 * @property ?Carbon $told_at
 * @property ?string $off_why
 * @property ?string $off_asked_by
 * @property ?Carbon $off_asked_at
 * @property ?string $off_by
 * @property ?Carbon $off_at
 * @property bool $off_alone
 * @property Carbon $created_at
 */
final class AfterCare extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'after_cares';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['arrival_id', 'calm_at', 'calm_by', 'emergency', 'done', 'done_by', 'done_at', 'payer', 'given_on', 'reference', 'settled_at', 'settled_by', 'watch_on', 'watch_words', 'bill_id', 'told_at', 'off_why', 'off_asked_by', 'off_asked_at', 'off_by', 'off_at', 'off_alone'];

    protected $attributes = ['calm_at' => null, 'emergency' => null, 'done' => null, 'done_by' => null, 'done_at' => null, 'payer' => null, 'given_on' => null, 'reference' => null, 'settled_at' => null, 'watch_on' => null, 'watch_words' => null, 'bill_id' => null, 'told_at' => null, 'off_why' => null, 'off_asked_by' => null, 'off_asked_at' => null, 'off_by' => null, 'off_at' => null, 'off_alone' => false];

    protected function casts(): array
    {
        return ['calm_at' => 'datetime', 'emergency' => 'boolean', 'done' => 'array', 'done_at' => 'datetime', 'reference' => LockedByCentre::class, 'settled_at' => 'datetime', 'watch_words' => LockedByCentre::class, 'told_at' => 'datetime', 'off_why' => LockedByCentre::class, 'off_asked_at' => 'datetime', 'off_at' => 'datetime', 'off_alone' => 'boolean', 'created_at' => 'datetime'];
    }

    /** Somebody who was handed over inside the house can still be in danger. Who has left is not cared for here any more. */
    public static function calm(Arrival $a, ?self $c): bool
    {
        return $a->state === 'off' || ($a->state === 'over' && $c?->calm_at !== null);
    }

    /** A bill that was cancelled does not count. Then a new one can be made. */
    public static function counts(?Bill $bill): bool
    {
        return $bill !== null && $bill->state() !== 'cancelled';
    }

    /**
     * What comes next.
     *
     * @return 'off'|'billed'|'settled'|'care'|'unknown'|'asked'|'team'|'payer'|'give'|'waits'|'bill'
     */
    public static function state(Arrival $a, ?self $c, ?Bill $bill, AfterCareRules $rules): string
    {
        return match (true) {
            $c?->off_at !== null => 'off',
            self::counts($bill) => 'billed',
            $c?->settled_at !== null => 'settled',
            ! self::calm($a, $c) => 'care',
            $c?->off_asked_at !== null => 'asked',
            $a->patient_id === null => 'unknown',
            $c?->done === null => 'team',
            $c->payer === null => 'payer',
            $rules->outside($c->payer) => $c->given_on === null ? 'give' : 'waits',
            default => 'bill',
        };
    }
}
