<?php

declare(strict_types=1);

namespace App\TheatreStock;

use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\FirstHour\Arrival;
use App\Identity\Account;
use App\Look\Looks;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfPull;
use App\Shelf\ShelfPullPerson;
use App\Shelf\ShelfStock;
use App\Theatre\TheatreCase;
use App\Theatre\TheatreRules;
use App\Wards\MyStays;

/** What a patient carries in the body: name, batch and serial number, for the own card. From the moment when the surgeon has signed the note. */
final readonly class MyImplants
{
    public function __construct(private TheatreRules $rules, private LinkedFiles $files, private Looks $looks) {}

    /** @return array{rows: list<array<string, mixed>>} */
    public function page(Account $account): array
    {
        $rows = [];

        foreach (CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->orderBy('id')->get()->filter(MyStays::sees(...)) as $link) {
            array_push($rows, ...($this->files->inside($link, fn (Centre $centre): array => $this->rows($link, $centre)) ?? []));
        }

        usort($rows, fn (array $a, array $b): int => [$b['day'], $a['id']] <=> [$a['day'], $b['id']]);

        return ['rows' => $rows];
    }

    /** @return ?int How many. Null: none */
    public function many(Account $account): ?int
    {
        return count($this->page($account)['rows']) ?: null;
    }

    /** @return list<array<string, mixed>> Not with the update: what somebody carries has to stay readable */
    private function rows(CareLink $link, Centre $centre): array
    {
        $files = CareBook::filesOf($link->patient_id);
        $cases = TheatreCase::query()->with(['patient', 'arrival'])->whereNotNull('closed_at')->where(fn ($q) => $q->whereIn('patient_id', $files)->orWhereIn('arrival_id', Arrival::query()->whereIn('patient_id', $files)->select('id')))->get()->keyBy('id');
        $uses = TheatreUse::query()->whereIn('case_id', $cases->keys())->where('way', 'stays')->whereNull('undone_at')->whereNull('out_at')->orderBy('created_at')->orderBy('id')->get();
        $items = ShelfItem::query()->whereIn('id', $uses->pluck('item_id'))->get()->keyBy('id');
        $stock = ShelfStock::query()->whereIn('id', $uses->pluck('stock_id'))->get()->keyBy('id');
        $names = StaffMember::query()->pluck('name', 'id');
        // Only when a person of the hospital has told the patient. This page never says it first.
        $told = ShelfPull::query()->whereIn('item_id', $items->keys())->whereIn('id', ShelfPullPerson::query()->whereIn('patient_id', $files)->where(fn ($q) => $q->whereNotNull('told_at')->orWhereNotNull('reached_at'))->select('pull_id'))->get();

        return array_values($uses->map(function (TheatreUse $u) use ($link, $centre, $cases, $items, $stock, $names, $told): array {
            [$case, $lies] = [$cases->firstOrFail('id', $u->case_id), $stock->firstOrFail('id', $u->stock_id)];

            return ['id' => $u->id, 'who' => $link->person->first_name, 'name' => $items->firstOrFail('id', $u->item_id)->title(), 'amount' => $u->amount, 'batch' => $lies->batch, 'serial' => $u->serial, 'place' => $u->place, 'side' => $case->side === 'none' ? null : $this->rules->sides[$case->side], 'operation' => $case->what, 'day' => $case->day, 'centre' => $this->looks->of($centre)->name(), 'surgeon' => (string) $names->get($case->surgeon_id),
                'told' => $told->contains(fn (ShelfPull $p): bool => $p->item_id === $u->item_id && ($p->batch === null || $p->batch_plain === $lies->batch_plain))];
        })->all());
    }
}
