<?php

declare(strict_types=1);

namespace App\StartDays;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\FirstHour\Arrival;
use App\Theatre\TheatreCase;
use App\TheatrePlan\TheatreSlot;
use App\TheatreStock\TheatreTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @phpstan-import-type Department from StartStates
 */
final readonly class StartDaysPages
{
    public function __construct(private StartStates $states, private StartDaysRules $rules) {}

    /** @return array<string, mixed> */
    public function all(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);

        return ['today' => $country->today()->toDateString(), 'rows' => array_map(fn (string $d): array => [...$this->states->row($d, $centre), 'help' => $this->helps($d, $country, 1)], $this->states->here($centre)), 'may' => ['run' => $me->may(Ability::LeadStart)]];
    }

    /**
     * @param  Department  $d
     * @return array<string, mixed>
     */
    public function one(string $d, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $row = $this->states->row($d, $centre);
        $names = StaffMember::query()->pluck('name', 'id')->toBase();
        $date = $this->states->date($d);
        $print = $this->states->print($d);
        $ready = $this->states->ready($d);
        $run = $me->may(Ability::LeadStart);
        $team = $run ? StaffMember::query()->where('status', 'active')->orderBy('id')->get()->toBase()->sortBy('name') : new Collection;
        $can = fn (Ability $as): array => array_values($team->filter(fn (StaffMember $m): bool => $m->may($as))->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all());
        $lives = in_array($row['state'], ['live', 'over'], true);
        $talks = StartTalk::query()->where('department', $d)->orderByDesc('created_at')->orderByDesc('id')->limit($this->rules->number('talks'))->get();
        $points = StartPoint::query()->where('department', $d)->orderByRaw('done_at is not null')->orderByDesc('serious')->orderBy('created_at')->orderBy('id')->limit(60)->get();
        $serious = StartPoint::query()->where(['department' => $d, 'serious' => true])->orderByDesc('created_at')->first();

        return [
            'today' => $today, 'row' => $row, 'missing' => $lives ? [] : StartStates::missing($row, $today), 'print' => $print, 'other' => array_values(array_diff($this->states->here($centre), [$d])) !== [],
            'leads' => $date?->goes_on === null ? null : ['doctor' => (string) $names->get((string) $date->doctor_id), 'nurse' => (string) $names->get((string) $date->nurse_id), 'doctorId' => $date->doctor_id, 'nurseId' => $date->nurse_id],
            'ready' => array_map(fn (array $l): array => [...$l, 'done' => isset($ready[$l['key']]) ? ['by' => (string) $names->get($ready[$l['key']]->made_by), 'at' => $this->time($ready[$l['key']]->created_at, $country)] : null], $this->states->list($d)),
            'signs' => array_values(StartSign::query()->where('department', $d)->orderByDesc('id')->limit(6)->get()->toBase()->unique('kind')->map(fn (StartSign $s): array => ['kind' => $s->kind, 'name' => $s->name, 'words' => $s->words, 'at' => $this->time($s->created_at, $country), 'old' => $s->print !== $print])->all()),
            'helps' => $this->helps($d, $country, $this->rules->number('helpDays')),
            'talks' => array_values($talks->toBase()->map(fn (StartTalk $t): array => ['id' => $t->id, 'day' => $t->day, 'words' => $t->words, 'by' => (string) $names->get($t->made_by), 'at' => $this->time($t->created_at, $country)])->all()),
            'points' => array_values($points->toBase()->map(fn (StartPoint $p): array => ['id' => $p->id, 'talk' => $p->talk_id, 'serious' => $p->serious, 'words' => $p->words, 'day' => $p->created_at->copy()->setTimezone($country->timezone)->toDateString(), 'done' => $p->done_at === null ? null : ['words' => (string) $p->done_words, 'by' => (string) $names->get((string) $p->done_by), 'at' => $this->time($p->done_at, $country)]])->all()),
            // Counted from the last serious point, or from the first day.
            'quiet' => $row['since'] === null || $row['serious'] > 0 ? null : (int) Carbon::parse(max($row['since'], $serious === null ? '' : $serious->created_at->copy()->setTimezone($country->timezone)->toDateString()))->diffInDays(Carbon::parse($today)),
            'chart' => $d === 'theatre' ? $this->theatre($country) : $this->emergency($country), 'story' => $this->story($d, $names, $country),
            'doctors' => $can(Ability::LeadStartAsDoctor), 'nurses' => $can(Ability::LeadStartAsNurse),
            'may' => ['run' => $run, 'sign' => $lives ? null : match ($me->id) {
                $date?->doctor_id => 'doctor', $date?->nurse_id => 'nurse', default => null
            }],
        ];
    }

    /** @return list<array{id: string, day: string, from: int, until: int, who: string}> */
    private function helps(string $d, Country $country, int $days): array
    {
        $today = $country->today();

        return array_values(StartHelp::query()->where('department', $d)->whereNull('off_at')->whereBetween('day', [$today->toDateString(), $today->copy()->addDays($days - 1)->toDateString()])->orderBy('day')->orderBy('from_minute')->orderBy('id')->get()->toBase()
            ->map(fn (StartHelp $h): array => ['id' => $h->id, 'day' => $h->day, 'from' => $h->from_minute, 'until' => $h->until_minute, 'who' => $h->who])->all());
    }

    /** @return array{days: list<string>, many: list<int>, minutes: list<?int>} Operations with a signed note, and the minutes until the next patient came into it */
    private function theatre(Country $country): array
    {
        [$days, $from] = $this->days($country);
        $times = TheatreTime::query()->whereIn('moment', ['room', 'out'])->where('at', '>=', $from)->orderBy('id')->get()->toBase()->groupBy('case_id')->map(fn (Collection $t): Collection => $t->pluck('at', 'moment'));
        $rooms = TheatreSlot::query()->whereNull('off_at')->whereIn('case_id', $times->keys())->pluck('room_id', 'case_id');
        $many = array_fill_keys($days, 0);
        $gaps = $byRoom = [];

        foreach (TheatreCase::query()->whereNull('off_at')->where('closed_at', '>=', $from)->pluck('closed_at') as $at) {
            $at instanceof Carbon && isset($many[$day = $this->day($at, $country)]) && $many[$day]++;
        }

        foreach ($times as $case => $t) {
            $out = $t->get('out');
            $rooms->has($case) && $t->get('room') instanceof Carbon && $byRoom[$rooms[$case]][] = [$t->get('room'), $out];
        }

        foreach ($byRoom as $list) {
            usort($list, fn (array $a, array $b): int => $a[0] <=> $b[0]);

            foreach ($list as $i => [$in]) {
                $before = $list[$i - 1][1] ?? null;
                $before instanceof Carbon && $before->lte($in) && $this->day($before, $country) === $this->day($in, $country) && $gaps[$this->day($in, $country)][] = $before->diffInMinutes($in);
            }
        }

        return ['days' => $days, 'many' => array_values($many), 'minutes' => $this->halves($days, $gaps)];
    }

    /** @return array{days: list<string>, many: list<int>, minutes: list<?int>} People who came, and how long they stayed */
    private function emergency(Country $country): array
    {
        [$days, $from] = $this->days($country);
        $many = array_fill_keys($days, 0);
        $stays = [];

        foreach (Arrival::query()->where('state', '!=', 'off')->where('came_at', '>=', $from)->get(['id', 'came_at', 'ended_at', 'state']) as $a) {
            $day = $this->day($a->came_at, $country);

            if (isset($many[$day])) {
                $many[$day]++;
                $a->ended_at !== null && $stays[$day][] = $a->came_at->diffInMinutes($a->ended_at);
            }
        }

        return ['days' => $days, 'many' => array_values($many), 'minutes' => $this->halves($days, $stays)];
    }

    /**
     * @param  list<string>  $days
     * @param  array<string, list<float>>  $of
     * @return list<?int> Half were faster. Null: nothing to count
     */
    private function halves(array $days, array $of): array
    {
        return array_map(fn (string $day): ?int => isset($of[$day]) ? (int) round((float) (new Collection($of[$day]))->median()) : null, $days);
    }

    /** @return array{list<string>, Carbon} */
    private function days(Country $country): array
    {
        $first = $country->today()->subDays($this->rules->number('days') - 1);

        return [array_map(fn (int $n): string => $first->copy()->addDays($n)->toDateString(), range(0, $this->rules->number('days') - 1)), $first->copy()->utc()];
    }

    private function day(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->toDateString();
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return list<array{kind: string, day: ?string, words: ?string, by: string, at: string}> The newest on top
     */
    private function story(string $d, Collection $names, Country $country): array
    {
        $rows = [];

        foreach (StartDate::query()->where('department', $d)->whereNotNull('goes_on')->get() as $x) {
            $rows[] = [[$x->created_at->getTimestampMs(), 0, $x->id], ['kind' => 'date', 'day' => $x->goes_on, 'words' => $x->why, 'by' => (string) $names->get($x->made_by), 'at' => $this->time($x->created_at, $country)]];
        }

        foreach (StartLife::query()->where('department', $d)->get() as $x) {
            $rows[] = [[$x->created_at->getTimestampMs(), 1, $x->id], ['kind' => $x->state, 'day' => null, 'words' => $x->why, 'by' => (string) $names->get($x->made_by), 'at' => $this->time($x->created_at, $country)]];
        }

        usort($rows, fn (array $a, array $b): int => $b[0] <=> $a[0]);

        return array_slice(array_column($rows, 1), 0, 20);
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
