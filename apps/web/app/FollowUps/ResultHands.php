<?php

declare(strict_types=1);

namespace App\FollowUps;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\DaysAway;
use App\Lab\LabResultLine;
use App\Lab\LabWork;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Staff\StaffLeave;
use App\Updates\Updates;
use Illuminate\Support\Collection;

/**
 * A result that cannot wait always has one named person. Nobody confirms it in time: it goes to the next one, by name.
 * A message to everybody at once makes everybody think that somebody else does it.
 */
final readonly class ResultHands
{
    public function __construct(private FollowRules $rules, private Messenger $messenger, private Looks $looks, private Updates $updates) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(FollowDesk::UPDATE, $centre);
    }

    /** It was released a moment ago. Nobody is left out because of a day off: then the stand-in is the first one. */
    public function start(LabWork $work, Centre $centre): void
    {
        $this->hand($work, $centre, collect());
    }

    /** Called every few minutes. Each result goes on until somebody has confirmed it. */
    public function pass(Centre $centre): int
    {
        if (! $this->on($centre) || $centre->practice_of !== null) {
            return 0;
        }

        $passed = 0;

        foreach (LabWork::query()->where('call', 'open')->whereNotNull('holder_at')->where('holder_at', '<=', now()->subMinutes($this->rules->handMinutes))->oldest('holder_at')->limit(50)->lockForUpdate()->get() as $work) {
            $hands = $this->since($work);
            $hands->count() >= $this->rules->mostHands || ! $this->hand($work, $centre, $hands) || $passed++;
        }

        return $passed;
    }

    /** @return list<array{name: string, why: string, at: string}> */
    public function story(LabWork $work, Country $country): array
    {
        $hands = ResultHand::query()->where('work_id', $work->id)->orderBy('id')->get();
        $names = StaffMember::query()->whereKey($hands->pluck('staff_id')->unique()->all())->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);

        return array_values($hands->map(fn (ResultHand $h): array => ['name' => (string) $names->get($h->staff_id), 'why' => $this->rules->handWords[$h->why], 'at' => $h->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i')])->all());
    }

    /** @return list<array{id: string, name: string, on: bool, away: bool}> For the settings: who can be on the list, in its order */
    public function people(Country $country): array
    {
        $duty = $this->duty();
        $away = $this->away($country);

        return array_values(StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::ShowResults))
            ->sortBy(fn (StaffMember $m): string => (($i = array_search($m->id, $duty, true)) === false ? '9' : '0'.str_pad((string) $i, 3, '0', STR_PAD_LEFT)).$m->name)
            ->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name, 'on' => in_array($m->id, $duty, true), 'away' => in_array($m->id, $away, true)])->all());
    }

    /** @param  list<string>  $people */
    public function choose(array $people, StaffMember $me): void
    {
        $may = StaffMember::query()->where('status', 'active')->whereKey($people)->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::ShowResults))->modelKeys();
        $row = ResultDuty::query()->first() ?? new ResultDuty;
        $row->fill(['people' => array_values(array_intersect($people, $may)), 'changed_by' => $me->id])->save();
    }

    /** @param  Collection<int, ResultHand>  $before  Who had this version already */
    private function hand(LabWork $work, Centre $centre, Collection $before): bool
    {
        $line = $this->line($work, Country::of($centre->country));
        $had = $before->pluck('staff_id')->all();
        $next = $line->first(fn (array $x): bool => ! in_array($x['who']->id, $had, true));

        if ($next === null) {
            // Everybody has been asked once. From the start again, whoever waited longest first.
            $next = $line->sortBy(fn (array $x): int => (int) array_search($x['who']->id, array_reverse($had), true) * -1)->first();
            $next === null || $next['why'] = 'again';
        }

        if ($next === null) {
            return false;
        }

        ResultHand::create(['work_id' => $work->id, 'staff_id' => $next['who']->id, 'why' => $next['why']]);
        $work->update(['holder_id' => $next['who']->id, 'holder_at' => now()]);
        LabResultLine::create(['work_id' => $work->id, 'words' => "With {$next['who']->name} now. {$this->rules->handWords[$next['why']]}", 'actor' => 'The program']);
        $next['who']->phone === '' || $this->messenger->toStaff('result_now', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('centre.tests.result', $work->id)], $next['who']->phone);

        return true;
    }

    /**
     * Everybody who can be asked, in this order. Without anybody who is here: the same people although they are away, then who leads the centre.
     *
     * @return Collection<int, array{who: StaffMember, why: string}>
     */
    private function line(LabWork $work, Country $country): Collection
    {
        $all = StaffMember::query()->where('status', 'active')->get()->keyBy('id');
        $cover = StaffLeave::query()->where(['staff_member_id' => $work->ordered_by, 'state' => 'yes'])->where('first_day', '<=', $country->today()->toDateString())->where('last_day', '>=', $country->today()->toDateString())->value('cover_id');
        $doctors = $all->filter(fn (StaffMember $m): bool => $m->may(Ability::ShowResults))->sortBy('name');
        $line = collect([['who' => $all->get($work->ordered_by), 'why' => 'asked'], ['who' => $all->get((string) $cover), 'why' => 'cover'], ...array_map(fn (string $id): array => ['who' => $doctors->get($id), 'why' => 'duty'], $this->duty()), ...$doctors->values()->map(fn (StaffMember $m): array => ['who' => $m, 'why' => 'next'])->all()])
            ->filter(fn (array $x): bool => $x['who'] instanceof StaffMember && ($x['who']->may(Ability::OrderTests) || $x['who']->may(Ability::ShowResults)))->unique(fn (array $x): string => $x['who']->id)->values();
        $away = $this->away($country);
        $here = $line->reject(fn (array $x): bool => in_array($x['who']->id, $away, true))->values();
        $lead = $all->filter(fn (StaffMember $m): bool => $m->may(Ability::ManageTeam))->map(fn (StaffMember $m): array => ['who' => $m, 'why' => 'next'])->values();

        /** @var Collection<int, array{who: StaffMember, why: string}> */
        return $here->isNotEmpty() ? $here : ($line->isNotEmpty() ? $line : $lead);
    }

    /** @return Collection<int, ResultHand> Of the version that is out now */
    private function since(LabWork $work): Collection
    {
        return ResultHand::query()->where('work_id', $work->id)->where('created_at', '>=', $work->released_at)->orderBy('id')->get()->toBase();
    }

    /** @return list<string> */
    private function duty(): array
    {
        return ResultDuty::query()->first()->people ?? [];
    }

    /** @return list<string> Away today */
    private function away(Country $country): array
    {
        $today = $country->today()->toDateString();

        return array_values(array_unique([
            ...StaffLeave::query()->where('state', 'yes')->where('first_day', '<=', $today)->where('last_day', '>=', $today)->pluck('staff_member_id')->all(),
            ...DaysAway::query()->where('first_day', '<=', $today)->where('last_day', '>=', $today)->pluck('staff_member_id')->all(),
        ]));
    }
}
