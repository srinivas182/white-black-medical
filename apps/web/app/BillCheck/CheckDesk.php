<?php

declare(strict_types=1);

namespace App\BillCheck;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Prices\Money;
use App\Refusal;
use App\StayFinal\FinalDesk;
use App\StayFinal\StayFinal;
use App\Updates\Updates;
use App\Wards\Stay;
use App\Wards\StayItem;
use App\Wards\StayList;
use App\Wards\StayListPrice;
use App\Wards\WardBook;
use Illuminate\Validation\ValidationException;

/**
 * Every bill of a stay beside the bill of the system of before. A person types the old one without seeing ours, the program compares to the cent,
 * and a person says why something is different. A price that was typed wrong is repaired with two people. A bill that is made is never changed.
 *
 * @phpstan-import-type SideLine from BillSide
 */
final readonly class CheckDesk
{
    public const string UPDATE = 'bill-check';

    public function __construct(private Updates $updates, private FinalDesk $finals, private WardBook $book, private CheckRules $rules, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->finals->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /** @param  list<SideLine>  $lines */
    public function say(string $stayId, array $lines, int $total, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $lines, $total, $key, $me): void {
            if (BillSide::query()->where('key', $key)->exists()) {
                return;
            }

            $stay = $this->stay($stayId);
            $this->final($stay->id) ?? throw new Refusal('Write our bill of this stay first. Then type the old one.');
            $sum = array_sum(array_column($lines, 'cents'));
            $sum === $total || throw ValidationException::withMessages(['total' => 'The lines together are '.Money::text($sum).'. Look for a line that is missing or typed wrong.']);
            $items = array_values(array_unique(array_filter(array_column($lines, 'item'))));
            StayItem::query()->whereIn('id', $items)->count() === count($items) || throw new Refusal('Something on this page is not sold any more. Load the page again.');
            BillSide::create(['stay_id' => $stay->id, 'lines' => $lines, 'total_cents' => $total, 'key' => $key, 'made_by' => $me->id]);
            $known = $this->names();

            foreach ($lines as $l) {
                $plain = Compare::plain($l['words']);

                if (! array_key_exists($plain, $known) || $known[$plain] !== $l['item']) {
                    BillName::create(['words' => $l['words'], 'item_id' => $l['item'], 'made_by' => $me->id]);
                    $known[$plain] = $l['item'];
                }
            }

            $this->log->centre($me, 'billcheck.said', ['person' => $stay->patient->name()], patientId: $stay->patient_id);
        });
    }

    public function reason(string $stayId, string $print, string $reason, ?string $words, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $print, $reason, $words, $me): void {
            $stay = $this->stay($stayId);
            $row = array_find($this->rows($stay->id), fn (array $r): bool => $r['print'] === $print) ?? throw new Refusal('One of the two bills has changed. Load the page again.');
            $row['state'] !== 'same' || throw new Refusal('Both say the same here.');
            $this->rules->reasons[$reason]['words'] && $words === null && throw ValidationException::withMessages(['words' => 'Write in a few words how you know it.']);
            BillSideReason::create(['stay_id' => $stay->id, 'print' => $print, 'reason' => $reason, 'words' => $words, 'made_by' => $me->id]);
            $this->log->centre($me, 'billcheck.reason', ['person' => $stay->patient->name()], patientId: $stay->patient_id);
        });
    }

    /** Asks for another price. Nothing changes before a second person has said yes. */
    public function fix(string $listId, string $item, int $cents, string $words, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($listId, $item, $cents, $words, $key, $me): void {
            if (PriceFix::query()->where('key', $key)->exists()) {
                return;
            }

            $of = StayItem::query()->findOrFail($item);
            $lists = new Lists;
            StayList::query()->findOrFail($listId);
            $list = $lists->newest($listId) ?? throw new Refusal('This price list does not count.');
            $now = $lists->price($list->id, $of->id) ?? throw new Refusal('No price stands in this list. Add it with a new list, on the page of the prices.');
            $now !== $cents || throw ValidationException::withMessages(['cents' => 'This price stands there already. Did somebody else repair it?']);
            PriceFix::query()->where(['list_id' => $list->id, 'item_id' => $of->id, 'state' => 'asks'])->exists() && throw new Refusal('Somebody has asked for this repair already. It waits for a second person.');
            PriceFix::create(['list_id' => $list->id, 'item_id' => $of->id, 'from_cents' => $now, 'cents' => $cents, 'words' => $words, 'key' => $key, 'made_by' => $me->id]);
            $this->log->centre($me, 'billcheck.fix', ['what' => $of->name]);
        });
    }

    /** The old list stays as it is. A new one with one other price counts from the same day on. */
    public function yes(string $id, int $typed, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $typed, $me): void {
            $fix = $this->asks($id);
            $fix->made_by !== $me->id || throw new Refusal('Somebody else has to say yes to your own repair.');
            $typed === $fix->cents || throw ValidationException::withMessages(['cents' => 'This is not the price that was asked for. Look at the paper together.']);
            $lists = new Lists;
            $list = $lists->newest($fix->list_id) ?? throw new Refusal('This price list does not count any more.');
            $lists->price($list->id, $fix->item_id) === $fix->from_cents || throw new Refusal('This price has changed since somebody asked. Say no, and look again.');
            $new = StayList::create(['scheme' => $list->scheme, 'plan' => $list->plan, 'starts_on' => $list->starts_on, 'from_id' => $list->id, 'made_by' => $fix->made_by]);
            StayListPrice::query()->where('list_id', $list->id)->get()->each(fn (StayListPrice $p) => StayListPrice::create(['list_id' => $new->id, 'item_id' => $p->item_id, 'cents' => $p->item_id === $fix->item_id ? $fix->cents : $p->cents]));
            $new->update(['state' => 'waiting', 'sent_by' => $fix->made_by, 'sent_at' => now()]);
            $new->update(['state' => 'agreed', 'agreed_by' => $me->id, 'agreed_at' => now()]);
            $fix->update(['state' => 'yes', 'answered_by' => $me->id, 'answered_at' => now(), 'new_list_id' => $new->id]);
            $this->log->centre($me, 'billcheck.yes', ['what' => StayItem::query()->findOrFail($fix->item_id)->name]);
        });
    }

    public function no(string $id, string $words, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $words, $me): void {
            $fix = $this->asks($id);
            $fix->update(['state' => 'no', 'answered_by' => $me->id, 'answered_at' => now(), 'no_words' => $words]);
            $this->log->centre($me, 'billcheck.no', ['what' => StayItem::query()->findOrFail($fix->item_id)->name]);
        });
    }

    /** The same counts with the repaired prices, as a new draft. The old draft stays readable. */
    public function again(string $stayId, string $key, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $key, $centre, $me): void {
            $final = $this->final($this->stay($stayId)->id) ?? throw new Refusal('There is no bill of this stay.');

            if ($final->key === $key) {
                return;
            }

            $final->bill_id === null || throw new Refusal('This bill is made, and it stays as it is. Take the whole bill back first, then write it again on the page of the stay.');
            $list = $final->list_id === null ? null : (new Lists)->newest($final->list_id);
            $list !== null && $list->id !== $final->list_id || throw new Refusal('No price has changed since this draft.');

            try {
                $this->finals->write($stayId, ['list' => $list->id, 'lines' => array_map(fn (array $l): array => ['item' => $l['item'], 'count' => $l['count'], 'why' => $l['why']], $final->lines), 'left' => array_column($final->left_out, 'why', 'key'), 'words' => $final->words, 'key' => $key], $centre, $me);
            } catch (ValidationException) {
                throw new Refusal('Something was written down for this stay after the draft. Open the bill of the stay, look at it, and save it there.');
            }
        });
    }

    /** @return array<string, ?string> Words in small letters to a thing of ours. Null: nothing like it here */
    public function names(): array
    {
        $out = [];

        foreach (BillName::query()->orderByDesc('id')->limit($this->rules->number('mostNames'))->get()->reverse() as $n) {
            $out[Compare::plain($n->words)] = $n->item_id;
        }

        return $out;
    }

    /** Our bill: the draft that counts, or the one that was made. A bill that was taken back counts no more. */
    public function final(string $stay): ?StayFinal
    {
        $of = StayFinal::query()->where('stay_id', $stay)->whereNull('off_at')->whereNull('none_why')->first();

        return $of !== null && $of->bill_id !== null && ! FinalDesk::live($of) ? null : $of;
    }

    public function side(string $stay): ?BillSide
    {
        return BillSide::query()->where('stay_id', $stay)->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    public function stay(string $id): Stay
    {
        $stay = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->whereNotNull('in_at')->findOrFail($id);
        abort_if($stay->way === 'mistake' || $stay->state !== 'gone', 404);

        return $stay;
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $stay): array
    {
        [$ours, $theirs] = [$this->final($stay), $this->side($stay)];

        return $ours === null || $theirs === null ? [] : Compare::of($ours->lines, $theirs->lines);
    }

    private function asks(string $id): PriceFix
    {
        $fix = PriceFix::query()->findOrFail($id);

        return $fix->state === 'asks' ? $fix : throw new Refusal('Somebody has answered this already.');
    }
}
