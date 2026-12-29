<?php

declare(strict_types=1);

namespace App\Wards;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\FollowUps\FollowDesk;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Days that a medical aid gave, asking for more, and what a stay costs.
 * The program sends nothing to a medical aid and knows no rule of one. A no never ends a stay: that is a matter for the people who treat.
 */
final readonly class CaseDesk
{
    public const string UPDATE = 'stay-cases';

    public function __construct(private WardBook $book, private AdmissionDesk $admissions, private EstimateDesk $estimates, private PriceDesk $prices, private FollowDesk $follow, private Updates $updates, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->admissions->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /** @param  array{way: string, until: string, who: ?string, number: ?string, words: string, key: string}  $said */
    public function ask(string $id, array $said, Country $country, StaffMember $me): CaseAsk
    {
        return $this->book->alone(function () use ($id, $said, $country, $me): CaseAsk {
            $known = CaseAsk::query()->where('key', $said['key'])->first();

            if ($known !== null) {
                return $known;
            }

            $stay = self::open($id);
            $patient = $this->patient($stay);
            $patient->payer === 'medical_aid' || throw new Refusal('This patient pays without a medical aid. Change that in the file first, if it is wrong.');
            self::openAsk($stay->id) === null || throw new Refusal('There is an open question already. Write down its answer first, or take it back.');
            $said['until'] >= $country->today()->toDateString() || throw ValidationException::withMessages(['until' => 'Choose today or a later day.']);
            $last = CaseAsk::query()->where('stay_id', $stay->id)->whereNotNull('answered_at')->orderByDesc('answered_at')->orderByDesc('id')->first();
            $again = $last !== null && StayPermission::query()->whereKey($last->permission_id)->value('state') === 'no';
            $ask = CaseAsk::create(['stay_id' => $stay->id, 'kind' => $again ? 'again' : 'more', 'way' => $said['way'], 'until_day' => $said['until'], 'with_whom' => $said['who'], 'number' => $said['number'], 'words' => $said['words'], 'made_by' => $me->id, 'key' => $said['key']]);
            $this->say('case.asked', $patient, $me);

            return $ask;
        });
    }

    /** @param  array{state: string, until: ?string, days: ?int, number: ?string, who: ?string, words: ?string, place: ?string, next: ?string, nextDay: ?string, key: string}  $said */
    public function answer(string $stay, string $id, array $said, StaffMember $me): void
    {
        $this->book->alone(function () use ($stay, $id, $said, $me): void {
            $ask = CaseAsk::query()->where('stay_id', $stay)->findOrFail($id);

            if (StayPermission::query()->where('key', $said['key'])->exists()) {
                return;
            }

            $ask->answered_at === null && $ask->off_at === null || throw new Refusal('This question has its answer already.');
            $yes = $said['state'] !== 'no';
            $yes && $said['until'] === null && $said['days'] === null && throw ValidationException::withMessages(['until' => 'Write until which day, or how many days in all.']);
            $yes || $said['next'] !== null || throw ValidationException::withMessages(['next' => 'Write what happens now: ask again, a talk between two doctors, or tell the patient.']);
            $this->admissions->permission($this->admissions->open(null, $ask->stay_id)->id, ['state' => $said['state'], 'number' => $said['number'], 'until' => $said['until'], 'days' => $said['days'], 'who' => $said['who'], 'words' => $said['words'], 'place' => $said['place']], $said['key'], $me);
            $ask->update(['permission_id' => StayPermission::query()->where('key', $said['key'])->sole()->id, 'answered_at' => now(), 'next_words' => $yes ? null : $said['next'], 'next_day' => $yes ? null : $said['nextDay']]);
        });
    }

    public function off(string $stay, string $id, string $why, StaffMember $me): void
    {
        $this->book->alone(function () use ($stay, $id, $why, $me): void {
            $ask = CaseAsk::query()->where('stay_id', $stay)->findOrFail($id);
            $ask->answered_at === null && $ask->off_at === null || throw new Refusal('This question has its answer already.');
            $ask->update(['off_at' => now(), 'off_words' => $why]);
            $this->say('case.ask_off', $this->patient(Stay::query()->findOrFail($stay)), $me);
        });
    }

    /** A doctor by name, with a day. The answer comes back here. */
    public function need(string $id, string $doctor, string $words, string $due, string $key, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $doctor, $words, $due, $key, $centre, $me): void {
            if (CaseTask::query()->where('key', $key)->exists()) {
                return;
            }

            $this->follow->on($centre) || throw new Refusal('Follow-up is not turned on here, so nobody would see it. Please call the doctor.');
            $stay = self::open($id);
            $person = StaffMember::query()->where('status', 'active')->find($doctor);
            $person !== null && $person->may(Ability::RoundWards) || throw ValidationException::withMessages(['doctor' => 'Choose a doctor.']);
            $follow = $this->follow->give($this->patient($stay), "For the medical aid: {$words}", $person->id, $due, $key, $centre, $me);
            CaseTask::create(['stay_id' => $stay->id, 'follow_id' => $follow->id, 'words' => $words, 'made_by' => $me->id, 'key' => $key]);
        });
    }

    /** @param  list<array{label: string, text: string}>  $lines */
    public function paper(string $id, array $lines, string $key, StaffMember $me): CasePaper
    {
        return $this->book->alone(function () use ($id, $lines, $key, $me): CasePaper {
            $known = CasePaper::query()->where('key', $key)->first();

            if ($known !== null) {
                return $known;
            }

            $stay = Stay::query()->findOrFail($id);
            $made = CasePaper::create(['stay_id' => $stay->id, 'lines' => $lines, 'made_by' => $me->id, 'key' => $key]);
            $this->say('case.paper', $this->patient($stay), $me, ['many' => (string) count($lines)]);

            return $made;
        });
    }

    /**
     * What the stay costs until now, and most likely until its end. The patient sees it from this moment.
     *
     * @param  array{list: string, end: ?string, now: array<string, int>, then: array<string, int>, least: int, most: int, words: ?string, key: string}  $said
     */
    public function count(string $id, array $said, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $said, $centre, $me): void {
            if (CaseCount::query()->where('key', $said['key'])->exists()) {
                return;
            }

            $this->prices->on($centre) || throw new Refusal('Your hospital does not write prices of a stay here.');
            $country = Country::of($centre->country);
            $stay = self::open($id);
            $stay->in_at !== null || throw new Refusal('This person has no bed yet.');
            $today = $country->today()->toDateString();
            $said['end'] === null || $said['end'] >= $today || throw ValidationException::withMessages(['end' => 'Choose today or a later day.']);
            $list = $this->lists($stay->in_at, $country)->first(fn (StayList $l): bool => $l->id === $said['list']) ?? throw new Refusal('This list does not count for this stay. Open the page again.');
            $now = $this->estimates->lines($list, $said['now']);
            $then = $said['end'] === null ? null : $this->estimates->lines($list, $said['then']);
            $sum = fn (array $lines): int => array_sum(array_map(fn (array $l): int => $l['count'] * $l['cents'], $lines));

            foreach ($said['end'] === null ? [] : $said['now'] as $item => $n) {
                ($said['then'][$item] ?? 0) >= $n || throw ValidationException::withMessages(['then' => 'Until the end it cannot be less than until now. Look at the numbers again.']);
            }

            $whole = $sum($then ?? $now);
            $said['least'] <= $said['most'] && $said['most'] <= $whole || throw ValidationException::withMessages(['most' => 'The patient cannot pay more than the whole stay, and the first number is the smaller one.']);
            CaseCount::create(['stay_id' => $stay->id, 'list_id' => $list->id, 'day' => $today, 'end_day' => $said['end'], 'now_lines' => $now, 'end_lines' => $then, 'now_cents' => $sum($now), 'end_cents' => $then === null ? null : $sum($then), 'least_cents' => $said['least'], 'most_cents' => $said['most'], 'words' => $said['words'], 'made_by' => $me->id, 'key' => $said['key']]);
            $this->say('case.counted', $this->patient($stay), $me);
        });
    }

    /**
     * The lists of the day when the stay began, as for the estimate before it. Where there was none yet: the ones of today.
     *
     * @return Collection<string, StayList> By group
     */
    public function lists(Carbon $in, Country $country): Collection
    {
        return $this->prices->onDay($country->today()->toDateString())->merge($this->prices->onDay(self::day($in, $country)));
    }

    public function talk(string $id, string $who, string $words, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $who, $words, $key, $me): void {
            if (CaseTalk::query()->where('key', $key)->exists()) {
                return;
            }

            $stay = Stay::query()->findOrFail($id);
            CaseTalk::create(['stay_id' => $stay->id, 'count_id' => CaseCount::query()->where('stay_id', $stay->id)->orderByDesc('created_at')->orderByDesc('id')->value('id'), 'with_whom' => $who, 'words' => $words, 'made_by' => $me->id, 'key' => $key]);
            $this->say('case.talked', $this->patient($stay), $me);
        });
    }

    /** @return ?CaseAsk Without an answer */
    public static function openAsk(string $stay): ?CaseAsk
    {
        return CaseAsk::query()->where('stay_id', $stay)->whereNull('answered_at')->whereNull('off_at')->first();
    }

    /**
     * What a medical aid has given for this stay. The newest yes counts, never a sum: "days" are all days from the first one on.
     * A no to more days leaves the days before it as they are. A no from the page for taking in is about the whole stay.
     *
     * @param  Collection<int, StayPermission>  $says  The oldest first
     * @param  list<int>  $more  Answers to a question for more days
     * @return array{state: 'none'|'no'|'open'|'over'|'today'|'tomorrow'|'ok', until: ?string, left: ?int, all: ?int, number: ?string, place: ?string}
     */
    public static function given(Collection $says, array $more, Stay $stay, Country $country): array
    {
        $none = ['state' => 'none', 'until' => null, 'left' => null, 'all' => null, 'number' => null, 'place' => null];
        $counts = $says->filter(fn (StayPermission $p): bool => $p->state !== 'asked' && ! ($p->state === 'no' && in_array($p->id, $more, true)))->last();

        if ($counts === null || $counts->state === 'no') {
            return ['state' => $counts === null ? 'none' : 'no'] + $none;
        }

        $in = $stay->in_at === null ? null : Carbon::parse(self::day($stay->in_at, $country));
        $ends = array_filter([$counts->until_day, $in === null || $counts->days === null ? null : $in->copy()->addDays($counts->days - 1)->toDateString()]);
        $until = $ends === [] ? null : min($ends);
        $left = $until === null ? null : (int) Carbon::parse($country->today()->toDateString())->diffInDays(Carbon::parse($until), false);

        return [
            'state' => match (true) {
                $left === null => 'open', $left < 0 => 'over', $left === 0 => 'today', $left === 1 => 'tomorrow', default => 'ok'
            },
            'until' => $until, 'left' => $left, 'all' => $until === null || $in === null ? null : (int) $in->diffInDays(Carbon::parse($until), false) + 1, 'number' => $counts->number, 'place' => $counts->place,
        ];
    }

    /**
     * Nights and days by ward, as the bed board wrote them. A night belongs to the ward where somebody lies at midnight.
     *
     * @return array{nights: array<string, int>, days: array<string, int>}
     */
    public static function spent(Stay $stay, Country $country): array
    {
        $times = BedTime::query()->where('stay_id', $stay->id)->orderBy('from_at')->orderBy('id')->get();
        $wards = Bed::query()->whereKey($times->pluck('bed_id'))->pluck('ward_id', 'id');
        $end = $stay->ended_at ?? now();
        $at = fn (Carbon $when): ?string => ($t = $times->last(fn (BedTime $t): bool => $t->from_at <= $when && ($t->until_at === null || $t->until_at >= $when))) === null ? null : (string) $wards[$t->bed_id];
        $found = ['nights' => [], 'days' => []];

        if ($stay->in_at === null) {
            return $found;
        }

        for ($day = Carbon::parse(self::day($stay->in_at, $country), $country->timezone); $day <= $end; $day->addDay()) {
            $midnight = $day->copy()->addDay();
            $night = $midnight <= $end ? $at($midnight) : null;
            $last = $at(min($midnight, $end));
            $night === null || $found['nights'][$night] = ($found['nights'][$night] ?? 0) + 1;
            $last === null || $found['days'][$last] = ($found['days'][$last] ?? 0) + 1;
        }

        return $found;
    }

    private static function open(string $id): Stay
    {
        $stay = Stay::query()->findOrFail($id);

        return in_array($stay->state, ['asked', 'in'], true) ? $stay : throw new Refusal('This stay is over.');
    }

    public static function day(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->toDateString();
    }

    private function patient(Stay $stay): Patient
    {
        return Patient::query()->withoutGlobalScope('real')->findOrFail($stay->patient_id);
    }

    /** @param  array<string, string>  $more */
    private function say(string $action, Patient $patient, StaffMember $me, array $more = []): void
    {
        $this->log->centre($me, $action, ['person' => $patient->name(), ...$more], patientId: $patient->id);
    }
}
