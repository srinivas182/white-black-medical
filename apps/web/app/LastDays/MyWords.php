<?php

declare(strict_types=1);

namespace App\LastDays;

use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Country\Country;
use App\Identity\Account;
use App\Look\Looks;
use App\Wards\MyStays;
use App\Wards\Stay;

/** For "download my data": what somebody said in hospital, and what was decided. */
final readonly class MyWords
{
    public function __construct(private WordDesk $desk, private LinkedFiles $files, private Looks $looks) {}

    /** @return list<array<string, mixed>> Also when the hospital does not use it any more */
    public function export(Account $account): array
    {
        $out = [];

        foreach (CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->orderBy('id')->get()->filter(MyStays::sees(...)) as $link) {
            array_push($out, ...($this->files->inside($link, function (Centre $centre) use ($link): array {
                $country = Country::of($centre->country);
                $rows = [];

                foreach (Stay::query()->whereIn('patient_id', CareBook::filesOf($link->patient_id))->orderBy('asked_at')->get() as $s) {
                    $wishes = CareWord::query()->where(['stay_id' => $s->id, 'kind' => 'wish'])->orderBy('id')->get();
                    $decisions = $this->desk->decisions($s->id, $country);
                    $wishes->isEmpty() && $decisions === [] || $rows[] = ['person' => $link->person->first_name, 'centre' => $this->looks->of($centre)->name(), 'wishes' => array_values($wishes->map(fn (CareWord $w): array => ['about' => $w->body['topic'], 'words' => $w->body['words'], 'said_by' => $w->body['by'], 'at' => $w->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i')])->all()), 'decisions' => array_map(fn (array $d): array => array_diff_key($d, ['id' => 0, 'byId' => 0]), $decisions)];
                }

                return $rows;
            }) ?? []));
        }

        return $out;
    }
}
