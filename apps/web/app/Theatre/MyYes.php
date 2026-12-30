<?php

declare(strict_types=1);

namespace App\Theatre;

use App\BeforeOperation\BeforePages;
use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\Account;
use App\Look\Looks;
use App\Sleep\SleepPages;
use App\TheatreCount\CountPages;
use App\Wards\MyStays;

/** What a patient has said yes to. The own copy, to read at home and to download. */
final readonly class MyYes
{
    public function __construct(private TheatreDesk $desk, private TheatreRules $rules, private BeforePages $pages, private LinkedFiles $files, private Looks $looks) {}

    /** @return ?array{what: string, side: string, name: string, doctor: string, at: ?string, words: ?string, lang: string, paper: string, counts: bool} */
    public function of(TheatreCase $case, Country $country): ?array
    {
        $lines = $this->desk->lines($case);
        $yes = $lines->where('kind', 'yes')->last();

        return $yes === null ? null : ['what' => $yes->body['what'], 'side' => $this->rules->sides[$yes->body['side']], 'name' => $yes->body['name'], 'doctor' => $yes->body['staff'], 'at' => $this->pages->time($yes->created_at, $country), 'words' => $yes->body['form'] === null ? null : TheatreForm::query()->whereKey((string) $yes->body['form'])->firstOrFail()->body['words'], 'lang' => $yes->body['lang'], 'paper' => $yes->body['where'], 'counts' => $this->desk->said($case, $lines) === 'yes'];
    }

    /** @return ?array<string, mixed> For the page before an operation */
    public function forOperation(string $operation, Country $country): ?array
    {
        $case = TheatreCase::query()->where('operation_id', $operation)->whereNull('off_at')->first();

        return $case === null ? null : $this->of($case, $country);
    }

    /** @return list<array<string, mixed>> For "download my data". Also when the hospital does not use this page any more */
    public function export(Account $account): array
    {
        $out = [];

        foreach (CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->orderBy('id')->get()->filter(MyStays::sees(...)) as $link) {
            array_push($out, ...($this->files->inside($link, function (Centre $centre) use ($link): array {
                $country = Country::of($centre->country);
                $names = StaffMember::query()->pluck('name', 'id');

                return array_values(TheatreCase::query()->where('patient_id', $link->patient_id)->orderBy('day')->orderBy('id')->get()->map(fn (TheatreCase $c): array => ['person' => $link->person->first_name, 'centre' => $this->looks->of($centre)->name(), 'day' => $c->day, 'operation' => $c->what, 'side' => $this->rules->sides[$c->side], 'surgeon' => (string) $names->get($c->surgeon_id), 'happened' => $c->off_at === null, 'yes' => $this->of($c, $country), 'note_signed' => $this->pages->time($c->closed_at, $country), 'anaesthesia' => app(SleepPages::class)->mine($c, $country), ...($c->closed_at === null ? [] : app(CountPages::class)->mine($c))])->all());
            }) ?? []));
        }

        return $out;
    }
}
