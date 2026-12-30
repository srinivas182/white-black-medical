<?php

declare(strict_types=1);

namespace App\Shelf;

use App\Activity\ActivityLog;
use App\Booking\BookingSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use App\Safety\NoticeDesk;
use App\Safety\SafetyNotice;
use App\TheatreStock\TheatreUse;
use App\Updates\Updates;
use Closure;

/**
 * Pulls a batch back: nobody can give it from this second on, everybody who got it is found,
 * and gets one message without a word about health. Who has no phone is called or visited.
 */
final readonly class Pulls
{
    public function __construct(private ShelfBook $book, private NoticeDesk $notices, private ShelfRules $rules, private Messenger $messenger, private Looks $looks, private ActivityLog $log, private Updates $updates) {}

    public function start(ShelfItem $item, ?string $batch, string $why, ?StaffMember $by, Centre $centre, ?SafetyNotice $notice = null): ShelfPull
    {
        $this->book->oneByOne();
        $plain = NoticeDesk::plain($batch);
        ShelfPull::query()->where('item_id', $item->id)->where(fn ($q) => $q->whereNull('batch')->orWhere('batch_plain', $batch === null ? '' : $plain))->when($batch === null, fn ($q) => $q->whereNull('batch'))->exists() && throw new Refusal('This was pulled back already. Look at the list.');
        $pull = ShelfPull::create(['number' => (int) ShelfPull::query()->max('number') + 1, 'item_id' => $item->id, 'batch' => $batch, 'batch_plain' => $plain, 'why' => $why, 'started_by' => $by?->id, 'notice_id' => $notice?->id]);

        foreach ($this->people($item, $batch, $centre) as $patientId => $got) {
            ShelfPullPerson::create(['pull_id' => $pull->id, 'patient_id' => $patientId, ...$got]);
        }

        $by === null ? $this->log->centre(null, 'shelf.pulled', ['what' => $item->title(), 'number' => (string) $pull->number], $notice->sender ?? 'Black and White Medicals') : $this->log->centre($by, 'shelf.pulled', ['what' => $item->title(), 'number' => (string) $pull->number]);

        return $pull;
    }

    /** A vendor called it back. It is closed at once, a person decides about the messages. */
    public function afterNotice(SafetyNotice $notice, Centre $centre): void
    {
        if ($notice->kind !== 'recall' || $notice->product_id === null || ! $this->updates->has(ShelfBook::UPDATE, $centre)) {
            return;
        }

        foreach (ShelfItem::query()->where('product_id', $notice->product_id)->orderBy('id')->get() as $item) {
            try {
                $this->start($item, $notice->batch, $notice->words, null, $centre, $notice);
            } catch (Refusal) {
                // Somebody here was faster than the vendor.
            }
        }
    }

    /** One message to each, once. */
    public function tell(ShelfPull $pull, Centre $centre, StaffMember $by): int
    {
        $this->book->oneByOne();
        $phone = BookingSettings::current()->phone;
        $phone === '' && throw new Refusal('The phone number of the centre is missing. The owner fills it in under Settings, online booking. Until then call them yourself.');
        $told = 0;

        foreach (ShelfPullPerson::query()->with('patient')->where(['pull_id' => $pull->id, 'state' => 'found'])->whereNull('reached_at')->orderBy('id')->lockForUpdate()->get() as $person) {
            try {
                $this->messenger->toPatient('batch_pulled', ['centre' => $this->looks->of($centre)->name(), 'number' => $phone], $person->patient);
                $person->update(['state' => 'sent', 'told_at' => now()]);
                $told++;
            } catch (Refusal) {
                // No phone number, or no messages wanted. Then somebody has to call or go there.
                $person->update(['state' => 'call']);
            }
        }

        $pull->told_at ?? $pull->update(['told_at' => now()]);
        $this->log->centre($by, 'shelf.pull_told', ['number' => (string) $pull->number, 'people' => (string) $told]);

        return $told;
    }

    /** Somebody spoke with the patient. */
    public function reached(ShelfPullPerson $person, string $note, StaffMember $by): void
    {
        $person = ShelfPullPerson::query()->with('patient')->lockForUpdate()->findOrFail($person->id);
        $person->reached_at !== null && throw new Refusal('Somebody has spoken with this person already.');
        $person->update(['reached_at' => now(), 'reached_by' => $by->id, 'note' => $note]);
        $this->log->centre($by, 'shelf.pull_reached', ['person' => $person->patient->name()], patientId: $person->patient_id);
    }

    public static function isPulled(ShelfItem $item, string $batch): bool
    {
        return self::look([$item])($item, $batch);
    }

    /**
     * Asks the database once for many items.
     *
     * @param  iterable<ShelfItem>  $items
     * @return Closure(ShelfItem, string): bool
     */
    public static function look(iterable $items): Closure
    {
        $items = collect($items)->unique('id');
        $here = ShelfPull::query()->whereIn('item_id', $items->pluck('id'))->get(['item_id', 'batch', 'batch_plain'])->groupBy('item_id');
        $vendors = SafetyNotice::query()->where('kind', 'recall')->whereIn('product_id', $items->pluck('product_id')->filter())->get()->groupBy('product_id');

        return fn (ShelfItem $item, string $batch): bool => $here->get($item->id, collect())->contains(fn (ShelfPull $p): bool => $p->batch === null || ($batch !== '' && $p->batch_plain === NoticeDesk::plain($batch)))
            || $vendors->get((string) $item->product_id, collect())->contains(fn (SafetyNotice $n): bool => $n->batch === null || NoticeDesk::holds($batch ?: null, $n->batch));
    }

    /** @return array<string, array{amount: int, day: string, sure: bool}> By patient */
    private function people(ShelfItem $item, ?string $batch, Centre $centre): array
    {
        $zone = Country::of($centre->country)->timezone;
        $since = now()->subYears($this->rules->number('years'));
        $people = [];

        foreach (ShelfMove::query()->with('stock')->where('item_id', $item->id)->whereNotNull('patient_id')->where('created_at', '>=', $since)->orderBy('id')->lazy(500) as $move) {
            if ($batch !== null && $move->stock->batch_plain !== NoticeDesk::plain($batch)) {
                continue;
            }

            $id = (string) $move->patient_id;
            $people[$id] ??= ['amount' => 0, 'day' => '', 'sure' => true];
            $people[$id]['amount'] -= $move->amount;
            $move->amount < 0 && $people[$id]['day'] = $move->created_at->copy()->setTimezone($zone)->toDateString();
        }

        // Operated without a name, and known since then.
        foreach (TheatreUse::query()->with(['case.patient', 'case.arrival'])->where('item_id', $item->id)->whereNull('patient_id')->where('way', '<>', 'opened')->whereNull('undone_at')->when($batch !== null, fn ($q) => $q->whereIn('stock_id', ShelfStock::query()->where('batch_plain', NoticeDesk::plain($batch))->select('id')))->where('created_at', '>=', $since)->orderBy('created_at')->get() as $use) {
            $id = $use->case->file()?->id;

            if ($id !== null) {
                $people[$id] ??= ['amount' => 0, 'day' => '', 'sure' => true];
                $people[$id]['amount'] += $use->amount;
                $people[$id]['day'] = $use->day;
            }
        }

        $people = array_filter($people, fn (array $p): bool => $p['amount'] > 0);

        // Written by hand in a treatment, before there was a shelf. Only the batch number fits: a person has to look.
        foreach ($batch === null ? [] : $this->notices->patients($batch) as $found) {
            $people[$found['id']] ??= ['amount' => 1, 'day' => $found['day'], 'sure' => false];
        }

        // Two files that were put together are one person.
        $into = Patient::query()->withoutGlobalScope('real')->whereKey(array_keys($people))->whereNotNull('merged_into')->pluck('merged_into', 'id');
        $joined = [];

        foreach ($people as $id => $got) {
            $to = (string) ($into[$id] ?? $id);
            $has = $joined[$to] ?? ['amount' => 0, 'day' => '', 'sure' => false];
            $joined[$to] = ['amount' => $has['amount'] + $got['amount'], 'day' => max($has['day'], $got['day']), 'sure' => $has['sure'] || $got['sure']];
        }

        return $joined;
    }
}
