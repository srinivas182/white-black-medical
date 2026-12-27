<?php

declare(strict_types=1);

namespace App\Claims;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a medical aid said about one claim. Nobody can change it. Only that a person has read it is added.
 *
 * @phpstan-type Line array{name: string, asked: int, cents: int, code: string, words: string}
 *
 * @property string $id
 * @property string $claim_id
 * @property string $key
 * @property string $way link or hand
 * @property string $kind paid, less, none or needs
 * @property string $day
 * @property ?string $until
 * @property int $cents
 * @property array{reference: string, words: string, lines: list<Line>} $body
 * @property ?string $made_by
 * @property Carbon $created_at
 * @property ?string $confirmed_by
 * @property ?Carbon $confirmed_at
 * @property ?string $payment_id
 */
final class ClaimAnswer extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['claim_id', 'key', 'way', 'kind', 'day', 'until', 'cents', 'body', 'made_by', 'confirmed_by', 'confirmed_at', 'payment_id'];

    protected $attributes = ['until' => null, 'made_by' => null, 'confirmed_by' => null, 'confirmed_at' => null, 'payment_id' => null];

    protected function casts(): array
    {
        return ['cents' => 'integer', 'body' => LockedByCentre::class, 'confirmed_at' => 'datetime'];
    }
}
