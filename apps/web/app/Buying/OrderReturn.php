<?php

declare(strict_types=1);

namespace App\Buying;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Something goes back, or money has to come back. We only keep the promise of the vendor, never the money.
 *
 * @property string $id
 * @property string $order_id
 * @property string $reason broken, wrong, missing, fault, unopened or cancelled
 * @property string $words
 * @property string $wants money or new
 * @property list<array{line: string, name: string, amount: int}> $lines
 * @property int $amount_cents
 * @property bool $off
 * @property string $stage asked, agreed, no, settled, closed, withdrawn or referee
 * @property ?string $answer
 * @property ?string $how
 * @property ?string $referee_words
 * @property ?string $judge
 * @property ?Carbon $judged_at
 * @property ?Carbon $due_at
 * @property bool $told
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Order $order
 */
final class OrderReturn extends Model
{
    use HasUuids;

    /** These count: the goods are on their way back, or are back. */
    public const array TAKEN = ['asked', 'agreed', 'settled', 'closed', 'referee'];

    protected $fillable = ['order_id', 'reason', 'words', 'wants', 'lines', 'amount_cents', 'off', 'stage', 'answer', 'how', 'referee_words', 'judge', 'judged_at', 'due_at', 'told'];

    protected $attributes = ['words' => '', 'off' => false, 'stage' => 'asked', 'answer' => null, 'how' => null, 'referee_words' => null, 'judge' => null, 'judged_at' => null, 'due_at' => null, 'told' => false];

    protected function casts(): array
    {
        return ['lines' => 'array', 'amount_cents' => 'integer', 'off' => 'boolean', 'told' => 'boolean', 'judged_at' => 'datetime', 'due_at' => 'datetime'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
