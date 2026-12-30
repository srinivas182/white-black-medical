<?php

declare(strict_types=1);

namespace App\Monitors;

use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Country\Country;
use App\FirstHour\Arrival;
use App\Identity\Account;
use App\Look\Looks;
use App\Theatre\TheatreCase;
use App\Wards\MyStays;

/** For "download my data": what monitors wrote during an own operation, after the note is signed. */
final readonly class MyNumbers
{
    public function __construct(private MonitorPages $pages, private LinkedFiles $files, private Looks $looks) {}

    /** @return list<array<string, mixed>> Also when the hospital does not use monitors here any more */
    public function export(Account $account): array
    {
        $out = [];

        foreach (CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->orderBy('id')->get()->filter(MyStays::sees(...)) as $link) {
            array_push($out, ...($this->files->inside($link, function (Centre $centre) use ($link): array {
                $country = Country::of($centre->country);
                $files = CareBook::filesOf($link->patient_id);
                $cases = TheatreCase::query()->with(['patient', 'arrival'])->whereNotNull('closed_at')->where(fn ($q) => $q->whereIn('patient_id', $files)->orWhereIn('arrival_id', Arrival::query()->whereIn('patient_id', $files)->select('id')))->whereIn('id', MonitorNumber::query()->select('case_id'))->orderBy('day')->orderBy('id')->get();

                return array_values($cases->map(fn (TheatreCase $c): array => ['person' => $link->person->first_name, 'centre' => $this->looks->of($centre)->name(), 'day' => $c->day, 'operation' => $c->what,
                    'numbers' => array_values($this->pages->numbers($c)->map(fn (MonitorNumber $n): array => ['at' => $n->at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i:s'), 'from' => $n->link_id === null ? 'typed by a person' : 'monitor', ...array_map(fn (array $v): string => "{$v[0]} {$v[1]}", $n->values)])->all())])->all());
            }) ?? []));
        }

        return $out;
    }
}
