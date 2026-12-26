<?php

declare(strict_types=1);

namespace App\PhoneDesk;

use App\Access\Ability;
use App\Booking\BookingSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Packages\Modules;
use App\Staff\PeopleWorkRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** The list of calls, one call, and how it goes. */
final readonly class PhoneReport
{
    private const array LINES = [
        'began' => 'Call begins', 'missed' => 'Missed call', 'again' => 'Called again', 'proven' => 'Checked who it is', 'not' => 'The check did not fit', 'booked' => 'Visit booked', 'moved' => 'Visit moved', 'cancelled' => 'Visit cancelled',
        'care' => 'Given to the care team', 'given' => 'Given to', 'ended' => 'Finished',
    ];

    public function __construct(private PeopleWorkRules $rules, private PhoneBook $book, private Modules $modules) {}

    /** For the menu: who has to be called today. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        return $this->mine($me)->where('state', 'open')->where('next_on', '<=', Country::of($centre->country)->today()->toDateString())->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $open = $this->mine($me)->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where('state', 'open')->orderByRaw('next_on nulls first')->orderBy('created_at')->limit(300)->get();
        $done = $this->mine($me)->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where('state', 'done')->where('ended_at', '>=', $today->copy()->subDays(6))->orderByDesc('ended_at')->limit(30)->get();
        $names = StaffMember::query()->pluck('name', 'id');
        $first = $today->copy()->subDays(13);
        $all = $this->mine($me)->where('created_at', '>=', $first)->get(['id', 'centre_id', 'way', 'about', 'state', 'ended', 'tries', 'next_on', 'created_at', 'ended_at']);
        $days = array_map(fn (int $i): Carbon => $first->copy()->addDays($i), range(0, 13));
        $on = fn (Carbon $d, bool $in): int => $all->filter(fn (PhoneCall $c): bool => ($c->way === 'in') === $in && $c->created_at->copy()->setTimezone($country->timezone)->isSameDay($d))->count();
        $answered = $all->where('way', 'in')->where('state', 'done');
        $rows = $open->map(fn (PhoneCall $c): array => $this->row($c, $names->all(), $me, $country));

        return [
            'rows' => array_values($rows->sortBy(fn (array $r): string => ($r['next'] === null ? '0' : ($r['late'] ? '1' : '2')).$r['next'].$r['at'])->all()),
            'done' => array_values($done->map(fn (PhoneCall $c): array => $this->row($c, $names->all(), $me, $country))->all()),
            'numbers' => [
                'now' => $rows->where('late', true)->count(), 'open' => $rows->count(), 'today' => $done->filter(fn (PhoneCall $c): bool => $c->ended_at?->gte($today) === true)->count(),
                // Helped in the first call, nobody had to call back.
                'first' => $answered->count() < 5 ? null : (int) round(100 * $answered->whereNull('next_on')->count() / $answered->count()),
            ],
            'days' => ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'in' => array_map(fn (Carbon $d): int => $on($d, true), $days), 'back' => array_map(fn (Carbon $d): int => $on($d, false), $days)],
            'about' => array_values($all->countBy('about')->sortDesc()->map(fn (int $n, string $k): array => ['name' => $this->rules->calls['about'][$k], 'value' => $n])->all()),
            'onlyCalls' => ! $me->may(Ability::SeePatients),
        ];
    }

    /** @return array<string, mixed> */
    public function file(PhoneCall $call, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id')->all();
        $proven = $call->state === 'open' && $this->book->isProven($call, $me);
        $patient = $call->patient_id === null ? null : $call->patient()->withoutGlobalScope('real')->first();
        $here = fn (Carbon $at): string => $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
        $sees = $me->may(Ability::SeePatients);
        $words = [...self::LINES, ...$this->rules->calls['tries']];

        return [
            'call' => [
                ...$this->row($call, $names, $me, $country), 'words' => $call->words ?? '', 'proven' => $proven, 'provenUntil' => $proven ? substr($here(($call->proven_at ?? now())->copy()->addMinutes((int) $this->rules->calls['provenMinutes'])), 11) : null,
                'wrongs' => $call->wrongs, 'shut' => $call->wrongs >= (int) $this->rules->calls['wrongs'], 'known' => $call->patient_id !== null,
            ],
            // The care team may open the file anyway. For everybody else only the name, and only after the check.
            'patient' => $patient === null || ! ($proven || $sees) ? null : ['name' => $patient->name(), 'first' => $patient->first_name, 'fileId' => $sees ? $patient->id : null],
            'visits' => $proven ? $this->visits($call, $names, $country) : [],
            'lines' => array_values($call->lines->reverse()->map(fn (PhoneTry $t): array => ['id' => $t->id, 'words' => $words[$t->what] ?? $t->what, 'note' => $t->note ?? '', 'by' => $t->made_by === null ? 'The phone service' : ($names[$t->made_by] ?? ''), 'at' => $here($t->created_at)])->all()),
            'team' => array_values(StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::GiveCare))->sortBy('name')->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all()),
            'number' => (string) BookingSettings::current()->phone, 'emergency' => $country->emergency, 'today' => $country->today()->toDateString(),
            'last' => $country->today()->addDays((int) $this->rules->calls['aheadDays'])->toDateString(), 'books' => $this->modules->open('diary'), 'guard' => $call->about === 'care' && ! $me->may(Ability::GiveCare),
        ];
    }

    /**
     * Day, time and with whom. Not what for.
     *
     * @param  array<array-key, string>  $names
     * @return list<array{id: string, day: string, time: string, person: string}>
     */
    private function visits(PhoneCall $call, array $names, Country $country): array
    {
        return array_values(Visit::query()->where(['patient_id' => $call->patient_id, 'state' => VisitState::Booked])->where('starts_at', '>', now())->orderBy('starts_at')->limit(20)->get()->map(function (Visit $v) use ($names, $country): array {
            $at = $v->starts_at->copy()->setTimezone($country->timezone);

            return ['id' => $v->id, 'day' => $at->toDateString(), 'time' => $at->format('H:i'), 'person' => $names[$v->staff_member_id] ?? ''];
        })->all());
    }

    /**
     * @param  array<array-key, string>  $names
     * @return array<string, mixed>
     */
    private function row(PhoneCall $c, array $names, StaffMember $me, Country $country): array
    {
        return [
            'id' => $c->id, 'name' => $c->name ?? $c->patient?->name() ?? 'No name yet', 'phone' => $c->phone ?? $c->patient?->phone, 'about' => $c->about, 'way' => $c->way, 'state' => $c->state, 'ended' => $c->ended, 'next' => $c->next_on, 'part' => $c->part,
            'late' => $c->state === 'open' && $c->next_on !== null && $c->next_on <= $country->today()->toDateString(), 'tries' => $c->tries, 'owner' => $c->owner_id === null ? null : ($names[$c->owner_id] ?? null), 'mine' => $c->owner_id === $me->id,
            'at' => ($c->ended_at ?? $c->created_at)->copy()->setTimezone($country->timezone)->format('Y-m-d H:i'),
        ];
    }

    /** @return Builder<PhoneCall> Only what this person may see */
    private function mine(StaffMember $me): Builder
    {
        return PhoneCall::query()->where(fn ($q) => $q->where('owner_id', $me->id)
            ->when($me->may(Ability::AnswerCalls), fn ($a) => $a->orWhere('about', '<>', 'cover'))
            ->when($me->may(Ability::GiveCare), fn ($a) => $a->orWhere('about', 'care')));
    }
}
