<?php

declare(strict_types=1);

namespace App\Scripts;

use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Country\Country;
use App\Identity\Account;
use App\Look\Looks;

/** The prescriptions of a family, from all centres, with the code for the pharmacy. */
final readonly class MyScripts
{
    private const int MOST = 50;

    public function __construct(private LinkedFiles $files, private Looks $looks) {}

    /** @return list<array<string, mixed>> Newest first */
    public function all(Account $account): array
    {
        $all = [];

        foreach (CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->get() as $link) {
            array_push($all, ...$this->files->inside($link, fn (Centre $centre, CareLink $link): array => $this->of($link, $centre)) ?? []);
        }

        usort($all, fn (array $a, array $b): int => [$b['day'], $b['number']] <=> [$a['day'], $a['number']]);

        return array_slice(array_values(array_column($all, null, 'id')), 0, self::MOST);
    }

    /** @return list<array<string, mixed>> */
    private function of(CareLink $link, Centre $centre): array
    {
        $today = Country::of($centre->country)->today()->toDateString();
        // Without the full view only what belongs to an own visit, as everywhere else.
        $scripts = Prescription::query()->with(['person', 'given'])->when($link->seesAll(), fn ($q) => $q->whereIn('patient_id', CareBook::filesOf($link->patient_id)), fn ($q) => $q->whereIn('visit_id', $this->files->seen($link)->select('id')))->orderByDesc('number')->limit(self::MOST)->get();
        $name = $this->looks->of($centre)->name();

        return array_values($scripts->map(function (Prescription $p) use ($link, $name, $today): array {
            $state = $p->state($today);
            $alive = in_array($state, ['open', 'part'], true);

            return [
                'id' => $p->id, 'number' => $p->number, 'centre' => $name, 'who' => $link->person->first_name, 'by' => $p->person->name, 'day' => $p->day, 'state' => $state, 'signed' => $p->signed, 'present' => $p->present_until,
                'code' => $alive ? $p->code : '', 'picture' => $alive ? ScriptCode::picture($p->code) : '',
                'items' => array_map(function (array $i, int $n) use ($p): array {
                    $given = $p->given->where('item', $n);

                    return ['name' => trim("{$i['name']} {$i['strength']}"), 'how' => $i['how'], 'left' => ScriptReport::left($i, $given), 'unit' => $i['unit'], 'until' => $i['until'], 'last' => $given->last()?->created_at->copy()->setTimezone('Africa/Johannesburg')->toDateString()];
                }, $p->read()['items'], array_keys($p->read()['items'])),
            ];
        })->all());
    }
}
