<?php

declare(strict_types=1);

namespace App\Passport;

use App\Identity\Account;
use App\Privacy\AccountEvents;
use App\Refusal;
use Illuminate\Support\Facades\DB;

/** Medicines and allergies that patients write down for themselves and their family. They may change and delete them freely. */
final readonly class OwnRecords
{
    private const int MOST = 100;

    public function __construct(private AccountEvents $events) {}

    /** @param  array{name: string, how?: string, since?: string, from?: string, what?: string}  $details */
    public function add(Account $account, string $personId, string $kind, array $details): void
    {
        DB::transaction(function () use ($account, $personId, $kind, $details): void {
            $person = $account->people()->lockForUpdate()->findOrFail($personId);

            if (OwnRecord::query()->where('person_id', $person->id)->count() >= self::MOST) {
                throw new Refusal('This list is full. Delete old lines first.');
            }

            OwnRecord::create(['person_id' => $person->id, 'kind' => $kind, 'details' => $details]);
            $this->events->add($account, 'record_added', ['person' => $person->first_name, 'kind' => $kind === 'medicine' ? 'a medicine' : 'an allergy']);
        });
    }

    /** For the tile on the first page: own lines and papers of the whole family. */
    public function count(Account $account): int
    {
        $people = $account->people()->select('id');

        return OwnRecord::query()->whereIn('person_id', clone $people)->count() + Paper::query()->whereIn('person_id', $people)->count();
    }

    /** Stopped, or taken again. */
    public function stop(Account $account, string $id, bool $stopped, string $today): void
    {
        $record = $this->mine($account, $id);
        abort_unless($record->kind === 'medicine', 404);
        $record->update(['ended_on' => $stopped ? $today : null]);
    }

    public function remove(Account $account, string $id): void
    {
        $record = $this->mine($account, $id);
        $record->delete();
        $this->events->add($account, 'record_deleted', ['kind' => $record->kind === 'medicine' ? 'a medicine' : 'an allergy']);
    }

    /**
     * One line per box of the form before a visit. The patient reads it and gives it to the doctor, or not.
     *
     * @return array{medicines: string, allergies: string}
     */
    public function forForm(string $personId): array
    {
        $all = OwnRecord::query()->where('person_id', $personId)->whereNull('ended_on')->oldest()->get();
        $words = fn (string $kind, string $more): string => mb_substr($all->where('kind', $kind)->map(fn (OwnRecord $r): string => implode(', ', array_filter([$r->details['name'], $r->details[$more] ?? ''])))->implode("\n"), 0, 1000);

        return ['medicines' => $words('medicine', 'how'), 'allergies' => $words('allergy', 'what')];
    }

    private function mine(Account $account, string $id): OwnRecord
    {
        return OwnRecord::query()->whereIn('person_id', $account->people()->select('id'))->findOrFail($id);
    }
}
