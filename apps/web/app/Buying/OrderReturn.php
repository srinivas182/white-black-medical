<?php

declare(strict_types=1);

namespace App\Buying;

use App\Delivery\CrewMember;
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
 * @property ?string $collector_id Who fetches it
 * @property ?string $day
 * @property ?string $code
 * @property int $code_tries
 * @property ?Carbon $taken_at
 * @property ?string $taken_by
 * @property ?string $given_by
 * @property ?string $taken_proof
 * @property ?string $taken_state
 * @property ?string $taken_words
 * @property bool $taken_photo
 * @property ?Carbon $looked_at
 * @property ?string $looked_by
 * @property ?string $looked as_said, fine or not_as_said
 * @property ?string $looked_words
 * @property ?string $goes_to shelf, maker, repair or destroy
 * @property ?string $credit_note
 * @property-read ?CrewMember $collector
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Order $order
 */
final class OrderReturn extends Model
{
    use HasUuids;

    /** These count: the goods are on their way back, or are back. */
    public const array TAKEN = ['asked', 'agreed', 'settled', 'closed', 'referee'];

    protected $fillable = ['order_id', 'reason', 'words', 'wants', 'lines', 'amount_cents', 'off', 'stage', 'answer', 'how', 'referee_words', 'judge', 'judged_at', 'due_at', 'told', 'collector_id', 'day', 'code', 'code_tries', 'taken_at', 'taken_by', 'given_by', 'taken_proof', 'taken_state', 'taken_words', 'taken_photo', 'looked_at', 'looked_by', 'looked', 'looked_words', 'goes_to', 'credit_note'];

    protected $hidden = ['code', 'taken_by', 'given_by', 'looked_by'];

    protected $attributes = ['words' => '', 'off' => false, 'stage' => 'asked', 'answer' => null, 'how' => null, 'referee_words' => null, 'judge' => null, 'judged_at' => null, 'due_at' => null, 'told' => false, 'code_tries' => 0, 'taken_photo' => false];

    protected function casts(): array
    {
        return ['lines' => 'array', 'amount_cents' => 'integer', 'off' => 'boolean', 'told' => 'boolean', 'judged_at' => 'datetime', 'due_at' => 'datetime', 'code' => 'encrypted', 'code_tries' => 'integer', 'taken_by' => 'encrypted', 'given_by' => 'encrypted', 'looked_by' => 'encrypted', 'taken_photo' => 'boolean', 'taken_at' => 'datetime', 'looked_at' => 'datetime'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<CrewMember, $this> */
    public function collector(): BelongsTo
    {
        return $this->belongsTo(CrewMember::class, 'collector_id');
    }

    /** Is there anything to fetch? What never came, or was never sent, cannot come back. */
    public function hasGoods(): bool
    {
        return ! in_array($this->reason, ['missing', 'cancelled'], true);
    }
}
