<?php

declare(strict_types=1);

namespace App\Proof;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A letter that asks to look again, and what came of it.
 *
 * @property string $id
 * @property string $claim_id
 * @property string $answer_id
 * @property int $step
 * @property string $state draft, signed, given, won, part, lost, silent or off
 * @property int $cents
 * @property array{to: string, scheme: string, reason: string, parts: list<array{key: string, words: string}>, own: string, head: array<string, mixed>, signer: string} $body
 * @property string $made_by
 * @property ?string $signed_by
 * @property ?Carbon $signed_at
 * @property ?string $given_way
 * @property ?string $given_on
 * @property ?string $result_on
 * @property ?int $won_cents
 * @property ?string $result_id
 * @property Carbon $created_at
 */
final class ClaimAppeal extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'claim_appeals';

    protected $fillable = ['claim_id', 'answer_id', 'step', 'state', 'cents', 'body', 'made_by', 'signed_by', 'signed_at', 'given_way', 'given_on', 'result_on', 'won_cents', 'result_id'];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'signed_at' => 'datetime', 'step' => 'integer', 'cents' => 'integer', 'won_cents' => 'integer'];
    }
}
