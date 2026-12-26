<?php

declare(strict_types=1);

namespace App\Finance;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A cost of the centre. Amount and day never change. It counts in the month of its day.
 *
 * @property string $id
 * @property string $kind
 * @property array{name: string, from: string, words: string} $about
 * @property int $cents With VAT. Below zero: money that came back
 * @property int $vat_cents
 * @property string $day
 * @property string $due_on
 * @property ?string $paid_on
 * @property string $made_by
 * @property ?string $approved_by
 * @property ?Carbon $approved_at
 * @property ?string $ended refused or cancelled
 * @property ?string $ended_because
 * @property bool $photo
 * @property ?string $order_id
 * @property ?string $return_id Money back of the store
 * @property ?list<string> $less Returns that were taken off before
 * @property ?string $repeat_id
 * @property ?string $repeat_month
 */
final class CentreCost extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['kind', 'about', 'cents', 'vat_cents', 'day', 'due_on', 'paid_on', 'made_by', 'approved_by', 'approved_at', 'ended', 'ended_because', 'photo', 'order_id', 'return_id', 'less', 'repeat_id', 'repeat_month', 'key'];

    protected $attributes = ['vat_cents' => 0, 'paid_on' => null, 'approved_by' => null, 'approved_at' => null, 'ended' => null, 'ended_because' => null, 'photo' => false, 'order_id' => null, 'return_id' => null, 'less' => null, 'repeat_id' => null, 'repeat_month' => null];

    protected function casts(): array
    {
        return ['about' => LockedByCentre::class, 'ended_because' => LockedByCentre::class, 'cents' => 'integer', 'vat_cents' => 'integer', 'day' => 'string', 'due_on' => 'string', 'paid_on' => 'string', 'approved_at' => 'datetime', 'photo' => 'boolean', 'less' => 'array'];
    }

    /** What still has to go out, after the parts that the bank shows. Same sign as the amount. */
    public function rest(): int
    {
        return $this->cents - self::parts([$this->id])[$this->id];
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, int> What the bank shows for each, with the sign of the cost
     */
    public static function parts(array $ids): array
    {
        $found = $ids === [] ? [] : BankMatch::query()->toBase()->where('kind', 'cost')->whereNull('undone_at')->whereIn('target_id', $ids)->selectRaw('target_id, -sum(cents) as cents')->groupBy('target_id')->pluck('cents', 'target_id')->all();

        return array_map(intval(...), [...array_fill_keys($ids, 0), ...$found]);
    }

    public function path(): string
    {
        return "costs/{$this->id}";
    }

    public function state(string $today): string
    {
        return match (true) {
            $this->ended !== null => $this->ended,
            $this->approved_by === null => 'asked',
            $this->paid_on !== null => 'paid',
            $this->due_on < $today => 'late',
            default => 'open',
        };
    }
}
