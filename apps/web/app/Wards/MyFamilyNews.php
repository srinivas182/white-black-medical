<?php

declare(strict_types=1);

namespace App\Wards;

use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Centres\Centre;
use App\Country\Country;
use App\Identity\Account;
use App\Look\Looks;
use App\Privacy\AccountEvents;
use Closure;

/** The patient says who may be told, and takes it back. Only for yourself and your young children. */
final readonly class MyFamilyNews
{
    public function __construct(private LinkedFiles $files, private NewsDesk $desk, private WardRules $rules, private Looks $looks, private VisitBook $visits, private AccountEvents $events) {}

    /** @return array{rows: list<array<string, mixed>>, most: int} */
    public function page(Account $account): array
    {
        $rows = [];

        foreach (CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->orderBy('id')->get()->filter(MyStays::sees(...)) as $link) {
            array_push($rows, ...($this->files->inside($link, fn (Centre $centre): array => $this->desk->on($centre) ? $this->rows($centre, $link) : []) ?? []));
        }

        return ['rows' => $rows, 'most' => $this->rules->mostRelatives];
    }

    /** @return ?int People who may be told while somebody is in hospital now. Null: nobody is */
    public function now(Account $account): ?int
    {
        $rows = array_filter($this->page($account)['rows'], fn (array $r): bool => $r['day'] === null);

        return $rows === [] ? null : array_sum(array_map(fn (array $r): int => count(array_filter($r['people'], fn (array $p): bool => $p['yes'])), $rows));
    }

    /**
     * @param  array{name: string, phone: string, who: string}  $about
     * @param  list<string>  $topics
     */
    public function add(Account $account, string $link, string $for, array $about, array $topics): void
    {
        $this->inside($account, $link, 'family_yes', function (CareLink $link) use ($for, $about, $topics): string {
            $of = Stay::query()->where('patient_id', $link->patient_id)->find($for) ?? StayPlan::query()->where('patient_id', $link->patient_id)->findOrFail($for);

            return $this->desk->add($of, $about, $topics, 'app', null, null)->name;
        });
    }

    /** @param  list<string>  $topics  None: taken back */
    public function change(Account $account, string $link, string $person, array $topics): void
    {
        $this->inside($account, $link, $topics === [] ? 'family_no' : 'family_yes', function (CareLink $link) use ($person, $topics): string {
            $of = $this->mine($link, $person);
            $topics === [] ? $this->desk->no($of->id, null) : $this->desk->yes($of->id, $topics, 'app', null, null);

            return $of->name;
        });
    }

    public function freshCode(Account $account, string $link, string $person): void
    {
        $this->inside($account, $link, 'family_code', function (CareLink $link) use ($person): string {
            $of = $this->mine($link, $person);
            $this->desk->freshCode($of->id, null);

            return $of->name;
        });
    }

    /** @return list<array<string, mixed>> For "download my data" */
    public function export(Account $account): array
    {
        return array_map(fn (array $r): array => ['person' => $r['who'], 'centre' => $r['centre'], 'may_be_told' => array_map(fn (array $p): array => array_diff_key($p, ['id' => 0, 'code' => 0]), $r['people'])], $this->page($account)['rows']);
    }

    /** @return list<array<string, mixed>> */
    private function rows(Centre $centre, CareLink $link): array
    {
        $country = Country::of($centre->country);
        $stays = Stay::query()->where('patient_id', $link->patient_id)->whereIn('state', ['asked', 'in'])->orderBy('asked_at')->orderBy('id')->get()->all();
        $plans = StayPlan::query()->where(['patient_id' => $link->patient_id, 'state' => 'planned'])->where('day', '>=', $country->today()->toDateString())->orderBy('day')->orderBy('id')->limit(5)->get()->all();

        return array_map(fn (Stay|StayPlan $s): array => [
            'id' => $s->id, 'link' => $link->id, 'who' => $link->person->first_name, 'self' => $link->person->relation === 'self', 'centre' => $this->looks->of($centre)->name(), 'day' => $s instanceof StayPlan ? $s->day : null,
            'people' => array_map(fn (Relative $r): array => $this->person($r, $country), $this->desk->of($s)), 'visits' => $this->visits->of($s instanceof Stay ? NewsReport::ward($s) : $s->ward_id, $centre), 'today' => $country->today()->toDateString(),
        ], [...$stays, ...$plans]);
    }

    /** @return array<string, mixed> */
    private function person(Relative $r, Country $country): array
    {
        $yes = NewsDesk::last($r->id);

        return [
            'id' => $r->id, 'name' => $r->name, 'phone' => $r->phone, 'who' => $r->who, 'yes' => $yes !== null && $yes->yes, 'topics' => $yes->topics ?? [], 'way' => $yes->way ?? 'app', 'code' => $yes?->yes === true ? $r->code : null, 'stopped' => $r->stopped_at !== null,
            'told' => array_values(FamilyNews::query()->where('relative_id', $r->id)->orderByDesc('created_at')->orderByDesc('id')->limit(30)->get()->map(fn (FamilyNews $n): array => ['id' => $n->id, 'kind' => $n->kind, 'words' => $n->words, 'at' => $n->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i')])->all()),
        ];
    }

    private function mine(CareLink $link, string $person): Relative
    {
        return Relative::query()->where('patient_id', $link->patient_id)->findOrFail($person);
    }

    /** @param  Closure(CareLink): string  $work */
    private function inside(Account $account, string $linkId, string $event, Closure $work): void
    {
        $link = CareLink::mine($account, $linkId);
        abort_unless(MyStays::sees($link), 404);
        $done = $this->files->inside($link, function (Centre $centre) use ($link, $work): array {
            abort_unless($this->desk->on($centre), 404);

            return [$work($link), $this->looks->of($centre)->name()];
        }) ?? abort(404);
        $this->events->add($account, $event, ['name' => $done[0], 'centre' => $done[1]]);
    }
}
