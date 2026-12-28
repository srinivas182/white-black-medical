<?php

declare(strict_types=1);

namespace App\Matching;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One claim in a payment of a medical aid.
 *
 * @property string $id
 * @property string $remit_id
 * @property int $n
 * @property array{ours: string, member: string, patient: string, day: ?string, words: string} $said
 * @property ?int $asked
 * @property int $cents Below zero: the medical aid took money back
 * @property string $mark
 * @property string $state open, done or aside
 * @property string $how itself or person
 * @property ?string $bill_id
 * @property ?string $payment_id
 * @property bool $made
 * @property ?string $answer_id
 * @property bool $made_answer
 * @property ?string $done_by
 * @property ?Carbon $done_at
 */
final class RemitLine extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'remit_lines';

    protected $fillable = ['remit_id', 'n', 'said', 'asked', 'cents', 'mark', 'state', 'how', 'bill_id', 'payment_id', 'made', 'answer_id', 'made_answer', 'done_by', 'done_at'];

    protected $attributes = ['asked' => null, 'state' => 'open', 'how' => '', 'bill_id' => null, 'payment_id' => null, 'made' => false, 'answer_id' => null, 'made_answer' => false, 'done_by' => null, 'done_at' => null];

    protected function casts(): array
    {
        return ['said' => LockedByCentre::class, 'n' => 'integer', 'asked' => 'integer', 'cents' => 'integer', 'made' => 'boolean', 'made_answer' => 'boolean', 'done_at' => 'datetime'];
    }
}
