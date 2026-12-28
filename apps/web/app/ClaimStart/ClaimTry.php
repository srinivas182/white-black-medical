<?php

declare(strict_types=1);

namespace App\ClaimStart;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One time that a claim went out, and the first thing that came back. Later answers do not change it.
 *
 * @phpstan-type Facts array{scheme: string, services: list<string>, auth: bool, referral: bool, dependant: bool, codes: int, days: int, cents: int}
 *
 * @property string $id
 * @property string $claim_id
 * @property int $number
 * @property string $way link or hand
 * @property Facts $facts
 * @property Carbon $left_at
 * @property ?string $result paid, less, none, needs, refused, silent or stopped
 * @property ?string $reason
 * @property ?Carbon $ended_at
 */
final class ClaimTry extends Model
{
    use BelongsToCentre, HasUuids;

    public $timestamps = false;

    protected $table = 'claim_tries';

    protected $fillable = ['claim_id', 'number', 'way', 'facts', 'left_at', 'result', 'reason', 'ended_at'];

    protected $attributes = ['result' => null, 'reason' => null, 'ended_at' => null];

    protected function casts(): array
    {
        return ['facts' => LockedByCentre::class, 'reason' => LockedByCentre::class, 'left_at' => 'datetime', 'ended_at' => 'datetime'];
    }
}
