<?php

declare(strict_types=1);

namespace App\Calls;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody who translates in one online visit.
 *
 * @property string $id
 * @property string $call_id
 * @property array{name: string, language: string, phone: string} $details
 * @property string $kind
 * @property ?bool $agreed
 * @property ?Carbon $answered_at
 * @property ?Carbon $promised_at
 * @property ?Carbon $ended_at
 */
final class Interpreter extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['call_id', 'details', 'kind', 'asked_by', 'agreed', 'answered_at', 'promised_at', 'ended_at'];

    protected $attributes = ['agreed' => null, 'answered_at' => null, 'promised_at' => null, 'ended_at' => null];

    protected function casts(): array
    {
        return ['details' => LockedByCentre::class, 'agreed' => 'boolean', 'answered_at' => 'datetime', 'promised_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public static function isWelcome(string $id, Call $call): bool
    {
        return $call->ended_at === null && self::query()->where(['id' => $id, 'call_id' => $call->id, 'agreed' => true])->whereNull('ended_at')->exists();
    }
}
