<?php

declare(strict_types=1);

namespace App\HospitalJobs;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\GoingHome\HomeDesk;
use App\GoingHome\HomePaper;
use App\GoingHome\HomeTold;
use App\HospitalDay\DayDesk;
use App\HospitalDay\DayPages;
use App\HospitalDay\FoodMeal;
use App\StayMedicines\MedicineList;
use App\StayMedicines\OrderDesk;
use App\Wards\Bed;
use App\Wards\BedDesk;
use App\Wards\ShiftPages;
use App\Wards\Stay;
use App\Wards\Ward;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The list of jobs, the trays, and who could go home. */
final readonly class JobPages
{
    public function __construct(private JobDesk $desk, private JobLimits $limits, private ShiftPages $shift) {}

    /** For the menu: jobs that nobody has taken. */
    public function waiting(): int
    {
        return $this->desk->openJobs()->with('lines')->where(fn ($q) => $q->whereNull('at')->orWhere('at', '<=', now()))->get()->filter(fn (HospitalJob $j): bool => $j->state() === 'open')->count();
    }

    /** For the menu: people who may go, and something holds them. */
    public function held(): int
    {
        return Stay::query()->where('state', 'in')->whereNotNull('ready_at')->whereIn('id', LeaveHold::query()->whereNull('ended_at')->select('stay_id'))->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $begins = Carbon::parse($country->today()->subDays($this->limits->number('chartDays') - 1)->toDateString(), $country->timezone);
        $asks = $me->may(Ability::AskJobs);
        $open = $this->desk->openJobs()->with(['lines', 'kind'])->orderBy('created_at')->orderBy('id')->get()->toBase();
        // Without "asks" only a place. The places come from the beds as they are now.
        $places = $this->shift->here($centre, $me, true)['stays']->keyBy(fn (array $s): string => $s['stay']->id);
        $names = StaffMember::query()->pluck('name', 'id');
        $rows = $open->map(function (HospitalJob $j) use ($places, $names, $me, $country): array {
            $mine = $j->by() === $me->id;
            $at = $j->stay_id === null ? null : $places->get($j->stay_id);
            $last = $j->lines->last();

            return ['id' => $j->id, 'kind' => $j->kind->name, 'group' => $j->kind->group, 'person' => $j->kind->person, 'how' => $j->kind->words, 'state' => $j->state(), 'mine' => $mine, 'by' => $j->by() === null ? null : (string) $names->get($j->by()),
                'place' => $j->place !== '' ? $j->place : ($at['place'] ?? ''), 'goal' => $j->goal, 'needs' => $j->needs, 'first' => $j->first, 'at' => $j->at === null ? null : $this->time($j->at, $country), 'later' => $j->at?->isFuture() ?? false,
                'gone' => $j->stay_id !== null && $at === null, 'minutes' => max(0, (int) $j->since()->diffInMinutes(now())), 'late' => $j->state() === 'open' && $j->kind->minutes !== null && $j->since()->copy()->addMinutes($j->kind->minutes)->isPast(),
                // Only whoever goes there now, and only for this job.
                'who' => $mine && $at !== null ? ['name' => $at['stay']->patient->name(), 'born' => $at['stay']->patient->birth_date] : null,
                'back' => $last?->kind === 'back' ? ['words' => $last->words, 'by' => (string) $names->get($last->made_by)] : null, 'asker' => (string) $names->get($j->made_by), 'asked' => $this->time($j->created_at, $country)];
        });
        $past = HospitalJob::query()->with(['lines', 'kind'])->where('created_at', '>=', $begins->copy()->subDays(2))->get()->toBase();
        $done = $past->filter(fn (HospitalJob $j): bool => $j->state() === 'done' && ($j->lines->last()?->created_at->gte($begins) ?? false))->groupBy(fn (HospitalJob $j): string => $this->day($j->lines->last()->created_at ?? now(), $country));
        $days = array_map(fn (int $n): string => $begins->copy()->addDays($n)->toDateString(), range(0, $this->limits->number('chartDays') - 1));
        $today = $done->get(end($days)) ?? new Collection;

        return [
            'at' => now($country->timezone)->format('H:i'), 'rows' => $this->order($rows), 'kinds' => $this->kinds(), 'can' => ['ask' => $asks, 'do' => $me->may(Ability::DoJobs), 'setup' => $me->may(Ability::SetUpJobs), 'clean' => $me->may(Ability::CleanBeds) && app(BedDesk::class)->on($centre), 'trays' => $me->may(Ability::BringMeals) && app(DayDesk::class)->on($centre)],
            'clean' => Bed::query()->where(['active' => true, 'state' => 'cleaning'])->whereIn('ward_id', Ward::query()->where('active', true)->select('id'))->count(),
            'people' => $asks ? array_values($this->shift->here($centre, $me)['stays']->map(fn (array $s): array => ['id' => $s['stay']->id, 'name' => $s['stay']->patient->name(), 'place' => $s['place'] ?? ''])->all()) : [],
            // The middle of all, never of one person.
            'done' => ['today' => $today->count(), 'middle' => $this->middle($today->map(fn (HospitalJob $j): int => $this->took($j)))],
            'chart' => ['labels' => array_map(fn (string $d): string => Carbon::parse($d)->format('j M'), $days), 'done' => array_map(fn (string $d): int => $done->get($d)?->count() ?? 0, $days), 'minutes' => array_map(fn (string $d): int => $this->middle(($done->get($d) ?? new Collection)->map(fn (HospitalJob $j): int => $this->took($j))) ?? 0, $days)],
            'byKind' => array_values($done->flatten(1)->countBy(fn (HospitalJob $j): string => $j->kind->name)->sortDesc()->take(8)->map(fn (int $n, string $k): array => ['name' => $k, 'value' => $n])->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function setup(): array
    {
        return ['kinds' => $this->kinds(), 'reasons' => $this->reasons()];
    }

    /** @return array<string, mixed> One meal of today, ward by ward */
    public function trays(Centre $centre, StaffMember $me, string $meal): array
    {
        $country = Country::of($centre->country);
        $day = $country->today()->toDateString();
        $clock = now($country->timezone);
        $meals = FoodMeal::query()->where('active', true)->orderBy('at')->orderBy('id')->get();
        // What is carried now: the last one whose hour comes in the next half hour, or has come.
        $now = $meals->filter(fn (FoodMeal $m): bool => $m->at <= $clock->copy()->addMinutes(30)->format('H:i') || $m->at < '00:30')->last() ?? $meals->first();
        $list = app(DayPages::class)->kitchen($centre, $me, $day, $meals->firstWhere('id', $meal)->id ?? $now?->id);
        $trays = $list['meal'] === null ? new Collection : MealTray::query()->where(['day' => $day, 'meal_id' => $list['meal']])->orderBy('id')->get()->toBase()->keyBy('stay_id');
        $names = StaffMember::query()->pluck('name', 'id');

        return [...$list, 'rows' => array_map(function (array $r) use ($trays, $names, $country): array {
            $t = $trays->get($r['id']);

            return [...$r, 'tray' => $t === null ? null : ['kind' => $t->kind, 'why' => $t->why === null ? null : $this->limits->left[$t->why], 'by' => (string) $names->get($t->made_by), 'at' => $this->time($t->created_at, $country)]];
        }, $list['rows'])];
    }

    /** @return array<string, mixed> */
    public function leaving(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $here = $this->shift->here($centre, $me);
        $ids = $here['stays']->pluck('stay.id')->all();
        $names = StaffMember::query()->pluck('name', 'id');
        $reasons = LeaveReason::query()->get()->keyBy('id');
        $holds = LeaveHold::query()->whereIn('stay_id', $ids)->whereNull('ended_at')->orderBy('created_at')->orderBy('id')->get()->toBase()->groupBy('stay_id');
        $rides = LeaveRide::query()->whereIn('stay_id', $ids)->orderBy('id')->get()->toBase()->keyBy('stay_id');
        $papers = app(HomeDesk::class)->on($centre) ? HomePaper::query()->whereIn('stay_id', $ids)->whereNotNull('signed_at')->whereNull('off_at')->pluck('id', 'stay_id') : null;
        $given = $papers === null ? new Collection : HomeTold::query()->whereIn('paper_id', $papers->values())->where('kind', 'given')->pluck('paper_id')->flip()->toBase();
        $lists = app(OrderDesk::class)->on($centre) ? MedicineList::query()->whereIn('stay_id', $ids)->whereNull('off_at')->pluck('stay_id')->flip()->toBase() : null;
        $jobs = $this->desk->openJobs()->with(['lines', 'kind'])->whereIn('stay_id', $ids)->get()->toBase()->groupBy('stay_id');
        $rows = $here['stays']->map(function (array $s) use ($holds, $rides, $papers, $given, $lists, $jobs, $reasons, $names, $country): array {
            $stay = $s['stay'];
            $ride = $rides->get($stay->id);
            $paper = $papers?->get($stay->id);

            return ['id' => $stay->id, 'name' => $stay->patient->name(), 'number' => $stay->patient->file_number, 'place' => $s['place'] ?? '', 'ward' => $s['ward'], 'may' => $stay->ready_at === null ? null : $this->time($stay->ready_at, $country), 'waits' => $stay->ready_at === null ? null : max(0, (int) $stay->ready_at->diffInMinutes(now())), 'likely' => $stay->likely_on,
                // Null: this part is not used here, so nothing is missing.
                'paper' => $papers === null ? null : ($paper === null ? 'none' : ($given->has($paper) ? 'given' : 'signed')), 'medicines' => $lists?->has($stay->id),
                'ride' => $ride === null ? null : ['kind' => $ride->kind, 'words' => $ride->words, 'at' => $ride->at === null ? null : $this->time($ride->at, $country), 'by' => (string) $names->get($ride->made_by)],
                'jobs' => array_values(($jobs->get($stay->id) ?? new Collection)->map(fn (HospitalJob $j): array => ['kind' => $j->kind->name, 'state' => $j->state()])->all()),
                'holds' => array_values(($holds->get($stay->id) ?? new Collection)->map(fn (LeaveHold $h): array => ['id' => $h->id, 'name' => (string) $reasons->get($h->reason_id)?->name, 'who' => (string) $reasons->get($h->reason_id)?->who, 'words' => $h->words, 'by' => (string) $names->get($h->made_by), 'at' => $this->time($h->created_at, $country), 'minutes' => max(0, (int) $h->created_at->diffInMinutes(now()))])->all())];
        });
        $days = array_map(fn (int $n): string => $today->copy()->subDays($this->limits->number('chartDays') - 1 - $n)->toDateString(), range(0, $this->limits->number('chartDays') - 1));
        $gone = Stay::query()->where('state', 'gone')->whereNotNull('ready_at')->whereNotIn('way', ['died', 'mistake'])->where('ended_at', '>=', Carbon::parse($days[0], $country->timezone))->get(['id', 'ready_at', 'ended_at'])->toBase()->filter(fn (Stay $s): bool => $s->ended_at !== null)->groupBy(fn (Stay $s): string => $this->day($s->ended_at ?? now(), $country));
        $wait = fn (Stay $s): int => self::whole($s->ready_at?->diffInMinutes($s->ended_at) ?? 0);
        $since = now()->subDays($this->limits->number('reasonDays'));
        $why = LeaveHold::query()->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $since))->get()->toBase()->groupBy('reason_id')->map(fn (Collection $all, string $id): array => ['name' => (string) $reasons->get($id)?->name, 'people' => $all->pluck('stay_id')->unique()->count(), 'hours' => (int) round($all->sum(fn (LeaveHold $h): float => $h->created_at->max($since)->diffInMinutes($h->ended_at ?? now())) / 60)])->sortByDesc('hours')->take(8)->values();

        return [
            'at' => now($country->timezone)->format('H:i'), 'today' => $today->toDateString(), 'rows' => array_values($rows->all()), 'elsewhere' => $here['elsewhere'], 'reasons' => array_values(array_filter($this->reasons(), fn (array $r): bool => $r['active'])),
            'kinds' => array_values(array_filter($this->kinds(), fn (array $k): bool => $k['group'] === 'carry')), 'can' => ['write' => $me->may(Ability::HelpLeave), 'ask' => $me->may(Ability::AskJobs), 'setup' => $me->may(Ability::SetUpJobs), 'paper' => $papers !== null && $me->may(Ability::SeeHomePages)],
            'gone' => $gone->get($today->toDateString())?->count() ?? 0, 'why' => $why->all(),
            'chart' => ['labels' => array_map(fn (string $d): string => Carbon::parse($d)->format('j M'), $days), 'hours' => array_map(fn (string $d): float => round(($this->middle(($gone->get($d) ?? new Collection)->map($wait)) ?? 0) / 60, 1), $days), 'people' => array_map(fn (string $d): int => $gone->get($d)?->count() ?? 0, $days)],
        ];
    }

    /** @return list<array{id: string, name: string, group: string, person: bool, words: string, minutes: ?int}> */
    private function kinds(): array
    {
        return array_values(JobKind::query()->where('active', true)->orderBy('name')->orderBy('id')->get()->map(fn (JobKind $k): array => ['id' => $k->id, 'name' => $k->name, 'group' => $k->group, 'person' => $k->person, 'words' => $k->words, 'minutes' => $k->minutes])->all());
    }

    /** @return list<array{id: string, name: string, who: string, active: bool}> */
    private function reasons(): array
    {
        return array_values(LeaveReason::query()->where('active', true)->orderBy('name')->orderBy('id')->get()->map(fn (LeaveReason $r): array => ['id' => $r->id, 'name' => $r->name, 'who' => $r->who, 'active' => $r->active])->all());
    }

    /**
     * Mine first, then what cannot wait, then who waits longest.
     *
     * @template T of array<string, mixed>
     *
     * @param  Collection<int, T>  $rows
     * @return list<T>
     */
    private function order(Collection $rows): array
    {
        return array_values($rows->sort(fn (array $a, array $b): int => [! $a['mine'], $a['state'] !== 'open', $a['later'], ! $a['first'], -$a['minutes']] <=> [! $b['mine'], $b['state'] !== 'open', $b['later'], ! $b['first'], -$b['minutes']])->all());
    }

    private static function whole(float $minutes): int
    {
        return max(0, (int) $minutes);
    }

    private function took(HospitalJob $j): int
    {
        return max(0, (int) $j->since()->diffInMinutes($j->lines->last()->created_at ?? now()));
    }

    /** @param  Collection<int, int>  $of */
    private function middle(Collection $of): ?int
    {
        return $of->isEmpty() ? null : (int) $of->median();
    }

    private function day(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->toDateString();
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
