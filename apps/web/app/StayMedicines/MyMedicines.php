<?php

declare(strict_types=1);

namespace App\StayMedicines;

use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Centres\Centre;
use App\Country\Country;
use App\Identity\Account;
use App\Look\Looks;
use App\Wards\MyStays;
use App\Wards\Stay;

/** The medicine list of a stay, on the phone of the patient. Only what a person has released. */
final readonly class MyMedicines
{
    public function __construct(private LinkedFiles $files, private OrderDesk $desk, private MedicinePages $pages, private Looks $looks) {}

    /** @return array{rows: list<array<string, mixed>>} */
    public function page(Account $account): array
    {
        $rows = [];

        foreach ($this->links($account) as $link) {
            array_push($rows, ...($this->files->inside($link, function (Centre $centre) use ($link): array {
                $country = Country::of($centre->country);
                $names = $this->pages->names();

                return $this->desk->on($centre) ? array_values(array_filter(array_map(function (Stay $s) use ($centre, $country, $link, $names): ?array {
                    $list = $this->pages->list($s, $names, $country);

                    return $list === null ? null : ['id' => $s->id, 'who' => $link->person->first_name, 'self' => $link->person->relation === 'self', 'centre' => $this->looks->of($centre)->name(), 'inside' => $s->state === 'in', 'list' => $list];
                }, $this->stays($link)))) : [];
            }) ?? []));
        }

        usort($rows, fn (array $a, array $b): int => strcmp($b['list']['at'], $a['list']['at']));

        return ['rows' => $rows];
    }

    /** Lists that can be read. For the button on the first page */
    public function many(Account $account): int
    {
        return count($this->page($account)['rows']);
    }

    /** @return list<array<string, mixed>> For "download my data": every list that was released, also old ones */
    public function export(Account $account): array
    {
        $out = [];

        foreach ($this->links($account) as $link) {
            array_push($out, ...($this->files->inside($link, function (Centre $centre) use ($link): array {
                $country = Country::of($centre->country);
                $names = $this->pages->names();

                return array_values(MedicineList::query()->where('patient_id', $link->patient_id)->orderBy('created_at')->orderBy('id')->get()->map(fn (MedicineList $l): array => ['person' => $link->person->first_name, 'centre' => $this->looks->of($centre)->name(), 'for' => $l->kind === 'home' ? 'at home' : 'in hospital', 'day' => $this->pages->time($l->created_at, $country), 'released_by' => (string) $names->get($l->made_by), 'taken_back' => $l->off_at !== null, 'medicines' => $l->lines])->all());
            }) ?? []));
        }

        return $out;
    }

    /** @return list<Stay> */
    private function stays(CareLink $link): array
    {
        return array_values(Stay::query()->where('patient_id', $link->patient_id)->whereIn('state', ['in', 'gone'])->orderByDesc('asked_at')->orderBy('id')->limit(5)->get()->all());
    }

    /** @return list<CareLink> */
    private function links(Account $account): array
    {
        return array_values(CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->orderBy('id')->get()->filter(MyStays::sees(...))->all());
    }
}
