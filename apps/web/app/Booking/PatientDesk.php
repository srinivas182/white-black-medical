<?php

declare(strict_types=1);

namespace App\Booking;

use App\Calls\CallRoom;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\AvailableNow;
use App\Diary\BookingWish;
use App\Diary\Diary;
use App\Diary\FreeTimes;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Identity\Account;
use App\Identity\Person;
use App\Look\Looks;
use App\OwnPart\LikelyCost;
use App\OwnPart\OwnMoney;
use App\Passport\OwnRecords;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\PriceList;
use App\Prices\Service;
use App\Privacy\AccountEvents;
use App\Privacy\ConsentBook;
use App\Queue\PatientQueue;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Booking by the patient, for website and app. Each step runs inside one centre and sees only the files of this account. */
final readonly class PatientDesk
{
    /** Until the desk has seen who it is, one visit is enough. It keeps the diary free of made-up names. */
    private const int MOST_UNCHECKED = 1;

    private const int MOST = 4;

    public function __construct(private CentreContext $context, private Diary $diary, private FreeTimes $times, private PatientBook $patients, private ConsentBook $consents, private AccountEvents $events, private BookingPlaces $places, private PatientQueue $queue, private Looks $looks, private LinkedFiles $files, private OwnRecords $own, private CallRoom $calls, private AvailableNow $now, private BookingWatch $watch, private OwnMoney $money, private LikelyCost $cost) {}

    /**
     * What can be booked at a centre, and the free times of seven days.
     *
     * @return array<string, mixed>
     */
    public function form(Account $account, string $centreId, ?string $serviceId, ?string $staffId, ?string $day, ?string $visitId = null): array
    {
        $centre = $this->places->open($centreId);
        $links = CareLink::query()->with('person')->where('for_centre_id', $centre->id)->whereIn('person_id', $account->people()->select('id'))->get();
        $known = $links->pluck('person_id')->all();

        return $this->context->run($centre->id, function () use ($account, $centre, $links, $known, $serviceId, $staffId, $day, $visitId): array {
            // Only the time of an own visit counts as free while it is moved.
            $visitId = $visitId === null ? null : Visit::query()->whereIn('link_id', $links->modelKeys())->findOrFail($visitId)->id;
            $settings = BookingSettings::current();
            $country = Country::of($centre->country);
            $people = $this->bookable($settings);
            $services = Service::query()->where(['offered' => true, 'online' => true])->orderBy('name')->get();
            $service = $services->firstWhere('id', $serviceId);
            $staff = $people->firstWhere('id', $staffId);
            $ids = array_values(($staff !== null ? $people->where('id', $staffId) : $people)->pluck('id')->all());
            $today = $country->today();
            $last = $today->copy()->addDays($settings->days_ahead)->toDateString();
            $first = $day === null || $day < $today->toDateString() ? $today->toDateString() : min($day, $last);
            $days = [];
            $times = [];

            for ($i = 0; $service !== null && $i < 7; $i++) {
                $d = Carbon::parse($first)->addDays($i);

                if ($d->toDateString() > $last) {
                    break;
                }

                $free = $this->free($d->toDateString(), $ids, $service, $settings, $country, $visitId);
                $times[$d->toDateString()] = $free;
                $days[] = ['day' => $d->toDateString(), 'name' => $d->format('D'), 'number' => $d->format('j M'), 'free' => count($free)];
            }

            if ($visitId === null) {
                $this->watch->seen($account, $centre, 'opened');
                $service === null || $this->watch->seen($account, $centre, array_sum(array_column($days, 'free')) > 0 ? 'times' : 'none');
            }

            return [
                'centre' => ['id' => $centre->id, 'name' => ($look = $this->looks->of($centre))->name(), 'look' => $look->front(), 'town' => $this->places->town($centre), 'phone' => $settings->phone],
                'family' => array_values($account->people()->oldest()->orderBy('id')->get()->map(fn (Person $p): array => ['id' => $p->id, 'name' => "{$p->first_name} {$p->last_name}", 'first' => ! in_array($p->id, $known, true)])->all()),
                'services' => array_values($services->map(fn (Service $s): array => ['id' => $s->id, 'name' => $s->name, 'minutes' => $s->minutes])->all()),
                'people' => $people->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all(),
                'service' => $service?->id, 'staff' => $staff?->id, 'days' => $days, 'holidays' => (object) array_filter(array_combine(array_column($days, 'day'), array_map(Country::of($centre->country)->holiday(...), array_column($days, 'day')))), 'times' => $times, 'last' => $last,
                'now' => $visitId === null ? array_values(array_filter($this->now->who($centre), fn (array $w): bool => in_array($w['id'], $settings->people, true))) : [],
                'costs' => $service === null || ! $this->money->on($centre) ? null : $this->costs($links, $people, $service, array_column($days, 'day'), $country),
                'medicalAids' => $country->medicalAids, 'emergency' => $country->emergency, 'changeHours' => $settings->change_hours,
            ];
        });
    }

    /**
     * @param  ?PatientDetails  $details  Needed the first time at this centre.
     * @return array{link: string, id: string}
     */
    public function book(Account $account, string $centreId, string $personId, BookingWish $wish, ?PatientDetails $details, string $key, bool $atOnce = false): array
    {
        $centre = $this->places->open($centreId);
        $person = $account->people()->findOrFail($personId);

        try {
            [$made, $new] = $this->write($account, $centre, $person, $wish, $details, $key, $atOnce);
        } catch (Throwable $e) {
            // Counted outside the work that was undone, so the number stays.
            $e instanceof Refusal && $this->watch->count($centre, 'refused');
            $e instanceof Refusal || $e instanceof ValidationException || $e instanceof HttpExceptionInterface || $e instanceof ModelNotFoundException || $this->watch->count($centre, 'failed');

            throw $e;
        }

        $new && $this->watch->count($centre, 'booked');

        return $made;
    }

    /** @return array{array{link: string, id: string}, bool} The address, and if it is a new visit */
    private function write(Account $account, Centre $centre, Person $person, BookingWish $wish, ?PatientDetails $details, string $key, bool $atOnce): array
    {
        return $this->context->run($centre->id, function () use ($account, $centre, $person, $wish, $details, $key, $atOnce): array {
            // Two taps, or two phones of one family, come after each other.
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["booking:{$centre->id}:{$person->id}"]);
            $link = CareLink::query()->where(['person_id' => $person->id, 'for_centre_id' => $centre->id])->first();

            if ($link !== null && Visit::query()->where(['key' => $key, 'link_id' => $link->id])->exists()) {
                return [$this->address($link, $key), false];
            }

            if ($link === null) {
                $details ?? throw new Refusal('Tell us a few things about this person first.');
                $answer = $details->messages ?? ($this->consents->allows($person, 'reminders') ? 'yes' : null);
                $patient = $this->patients->registerSelf($details, $answer);
                $link = CareLink::create(['person_id' => $person->id, 'for_centre_id' => $centre->id, 'patient_id' => $patient->id]);
            }

            $ahead = Visit::query()->where(['link_id' => $link->id, 'state' => VisitState::Booked])->where('starts_at', '>', now())->count();
            $most = $link->checked_at === null ? self::MOST_UNCHECKED : self::MOST;

            if ($ahead >= $most) {
                throw new Refusal($link->checked_at === null ? "{$person->first_name} has a visit here already. After the first visit you can book more." : "{$person->first_name} has {$ahead} visits here already. Please call the centre for more.");
            }

            if ($atOnce) {
                in_array($wish->person, BookingSettings::current()->people, true) || throw new Refusal('This person cannot be booked online. Choose another one.');
                $this->now->take($wish->person, $link->patient_id, $wish->reason, $key, $centre, $link->id);
            } else {
                $this->check($wish, $centre, null);
                $this->diary->book($wish, $link->patient_id, $key, $centre, null, $link->id);
            }

            // An online visit at once shows its price in another way.
            $atOnce || ! $this->money->on($centre) || $this->told($link, $key, $centre);
            $this->events->add($account, 'visit_booked', ['person' => $person->first_name, 'centre' => $this->looks->of($centre)->name()]);

            return [$this->address($link, $key), true];
        });
    }

    public function move(Account $account, string $linkId, string $visitId, BookingWish $wish): void
    {
        $this->change($account, $linkId, $visitId, function (Visit $visit, Centre $centre, CareLink $link) use ($account, $wish): void {
            // Only the time and the person change. The desk chooses a room again.
            $new = new BookingWish($visit->service_id, $wish->person, $wish->day, $wish->time, null, (string) $visit->reason);
            $this->check($new, $centre, $visit->id);
            $this->diary->move($visit, $new, 'Moved by the patient', $centre, null);
            ! $this->money->on($centre) || $this->told($link, $visit->key, $centre);
            $this->events->add($account, 'visit_moved', ['person' => $link->person->first_name, 'centre' => $this->looks->of($centre)->name()]);
        });
    }

    public function cancel(Account $account, string $linkId, string $visitId, string $why): void
    {
        $this->change($account, $linkId, $visitId, function (Visit $visit, Centre $centre, CareLink $link) use ($account, $why): void {
            $this->diary->cancel($visit, $why === '' ? 'Cancelled by the patient' : "Patient: {$why}", $centre, null);
            $this->events->add($account, 'visit_cancelled', ['person' => $link->person->first_name, 'centre' => $this->looks->of($centre)->name()]);
        });
    }

    /** The patient is in the waiting room and types the number of today. */
    public function arrive(Account $account, string $linkId, string $visitId, string $code): void
    {
        $this->files->inside(CareLink::mine($account, $linkId), function (Centre $centre, CareLink $link) use ($visitId, $code): void {
            $this->queue->arrive($this->files->seen($link)->findOrFail($visitId), $code, $centre);
        });
    }

    /** @param  array{medicines: string, allergies: string, more: string}  $health */
    public function fill(Account $account, string $linkId, string $visitId, array $health): void
    {
        $this->files->inside(CareLink::mine($account, $linkId), function (Centre $centre, CareLink $link) use ($visitId, $health): void {
            $visit = $this->files->seen($link)->findOrFail($visitId);

            if (! in_array($visit->state, [VisitState::Booked, VisitState::Arrived], true)) {
                throw new Refusal('The visit has started. Tell the doctor or nurse.');
            }

            VisitForm::query()->updateOrCreate(['visit_id' => $visit->id], ['health' => $health]);
        });
    }

    /**
     * All visits this account may see, at all centres.
     *
     * @return array{next: list<array<string, mixed>>, before: list<array<string, mixed>>, links: list<array<string, mixed>>}
     */
    public function visits(Account $account): array
    {
        $all = collect();
        $links = [];

        foreach (CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->get() as $link) {
            $lines = $this->files->inside($link, function (Centre $centre, CareLink $link) use (&$links): array {
                $links[] = ['id' => $link->id, 'centre' => $this->looks->of($centre)->name(), 'person' => $link->person->first_name, 'checked' => $link->checked_at !== null];

                return $this->files->seen($link)->with(['person', 'service'])->orderByDesc('starts_at')->limit(50)->get()->map(fn (Visit $v): array => $this->line($v, $centre, $link))->all();
            });
            $all = $all->concat($lines ?? []);
        }

        [$next, $before] = $all->partition(fn (array $v): bool => $v['ahead']);

        return ['next' => array_values($next->sortBy('at')->all()), 'before' => array_values($before->sortByDesc('at')->take(50)->all()), 'links' => $links];
    }

    /**
     * Centres where the family has been, to book again with one tap.
     *
     * @return list<array{id: string, name: string, town: string}>
     */
    public function centres(Account $account): array
    {
        $ids = array_values(CareLink::query()->whereIn('person_id', $account->people()->select('id'))->get()->map(fn (CareLink $l): string => $l->for_centre_id)->unique()->all());

        return $ids === [] ? [] : $this->places->among($ids);
    }

    /**
     * For the download of everything we keep, with the words the patient wrote before a visit.
     *
     * @return list<array{person: string, centre: string, when: string, service: string, state: string, health: ?array<string, string>, chat: ?list<string>}>
     */
    public function export(Account $account): array
    {
        $all = [];

        foreach (CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->get() as $link) {
            array_push($all, ...$this->files->inside($link, function (Centre $centre, CareLink $link): array {
                $visits = $this->files->seen($link)->with(['person', 'service'])->orderBy('starts_at')->get();
                $forms = VisitForm::query()->whereIn('visit_id', $visits->modelKeys())->get()->keyBy('visit_id');

                return array_values($visits->map(function (Visit $v) use ($centre, $link, $forms): array {
                    $line = $this->line($v, $centre, $link);

                    return ['chat' => $line['video'] ? array_map(fn (array $l): string => "{$l['time']} {$l['by']}: ".($l['words'] ?? '').($l['picture'] ? ' (photo)' : ''), $this->calls->lines($this->calls->find($v), false, Country::of($centre->country))) : null, 'person' => $line['who'], 'centre' => $this->looks->of($centre)->name(), 'when' => "{$line['day']} {$line['time']}", 'service' => $line['service'], 'state' => $line['state'], 'health' => $forms->get($v->id)?->health];
                })->all());
            }) ?? []);
        }

        return $all;
    }

    /** @return array<string, mixed> */
    public function visit(Account $account, string $linkId, string $visitId): array
    {
        return $this->files->inside(CareLink::mine($account, $linkId), function (Centre $centre, CareLink $link) use ($visitId): array {
            $visit = $this->files->seen($link)->with(['person', 'service'])->findOrFail($visitId);
            $settings = BookingSettings::current();
            $form = VisitForm::query()->where('visit_id', $visit->id)->first();

            return [
                ...$this->line($visit, $centre, $link), 'staffId' => $visit->staff_member_id, 'serviceId' => $visit->service_id, 'phone' => $settings->phone, 'town' => $this->places->town($centre), 'checked' => $link->checked_at !== null,
                'mayChange' => $visit->state === VisitState::Booked && $visit->link_id === $link->id && $this->inTime($visit, $settings), 'changeHours' => $settings->change_hours,
                'cost' => $this->money->on($centre) && in_array($visit->state, [VisitState::Booked, VisitState::Arrived], true) ? $this->costOf($visit, $link, $centre) : null,
                'bill' => $visit->bill_id !== null && $link->seesAll() && $this->money->on($centre) ? $visit->bill_id : null,
                'checkIn' => $this->queue->checkIn($visit, $centre), 'queue' => $this->queue->place($visit, $centre),
                'mayFill' => in_array($visit->state, [VisitState::Booked, VisitState::Arrived], true), 'health' => $form?->health, 'own' => $form === null ? $this->own->forForm($link->person_id) : null, 'emergency' => Country::of($centre->country)->emergency,
            ];
        }) ?? abort(404);
    }

    /**
     * With the code that the desk gives after looking at the ID. The birth date must fit too.
     *
     * @return array{centre: string, all: bool} All: what the centre writes shows too, not only own bookings
     */
    public function connect(Account $account, string $personId, string $code): array
    {
        $person = $account->people()->findOrFail($personId);
        $found = DB::table('connect_codes')->where('fingerprint', IdentityCheck::fingerprint($code))->where('ends_at', '>', now())->first();
        $wrong = new Refusal('This code does not fit. Check the code and the person, or ask the desk for a new one.');

        if ($found === null) {
            throw $wrong;
        }

        $centre = Centre::query()->findOrFail((string) $found->for_centre_id);
        $this->context->run($centre->id, function () use ($found, $person, $centre, $wrong): void {
            $this->patients->hasBirthDate($found->patient_id, $person->birth_date) || throw $wrong;
            $old = CareLink::query()->where(['person_id' => $person->id, 'for_centre_id' => $centre->id])->first();

            if ($old !== null && $old->patient_id !== $found->patient_id) {
                throw new Refusal('You have booked here before. Ask the desk to put both files together.');
            }

            CareLink::query()->updateOrCreate(['person_id' => $person->id, 'for_centre_id' => $centre->id], ['patient_id' => $found->patient_id, 'checked_at' => now(), 'sees_all' => ! $person->keepsSecrets()]);
            DB::table('connect_codes')->where('fingerprint', $found->fingerprint)->delete();
        });
        $this->events->add($account, 'file_connected', ['person' => $person->first_name, 'centre' => $this->looks->of($centre)->name()]);

        return ['centre' => $this->looks->of($centre)->name(), 'all' => ! $person->keepsSecrets()];
    }

    /**
     * For each person and each doctor. A day stands in it only when its prices differ from the first day.
     *
     * @param  Collection<int, CareLink>  $links
     * @param  Collection<int, StaffMember>  $people
     * @param  list<string>  $days
     * @return array<string, array<string, array<string, ?array<string, mixed>>>> Day, person or "cash" and "medical_aid" for somebody new, doctor
     */
    private function costs(Collection $links, Collection $people, Service $service, array $days, Country $country): array
    {
        $prices = PriceList::load();
        $files = Patient::query()->whereKey($links->pluck('patient_id')->all())->get()->keyBy('id');
        $who = ['cash' => ['cash', null], 'medical_aid' => ['medical_aid', null]];

        foreach ($links as $link) {
            $file = $files->get($link->patient_id);
            // What a medical aid said is shown only to whom the file is open.
            $file === null || $who[$link->person_id] = [$file->payer, $link->seesAll() ? $this->cost->answer($file, $country) : null];
        }

        $out = [];

        foreach ($days as $day) {
            $of = array_map(fn (array $w): array => $people->mapWithKeys(fn (StaffMember $m): array => [$m->id => $this->cost->of($prices, $day, $service->id, $m->id, $w[0], $w[1])])->all(), $who);
            $out === [] || $of !== reset($out) ? $out[$day] = $of : null;
        }

        return $out;
    }

    private function told(CareLink $link, string $key, Centre $centre): void
    {
        $visit = Visit::query()->where(['key' => $key, 'link_id' => $link->id])->sole();
        $this->cost->keep($visit, Patient::query()->findOrFail($visit->patient_id), Country::of($centre->country), $link->seesAll());
    }

    /** @return array{now: ?array<string, mixed>, told: ?array<string, mixed>} */
    private function costOf(Visit $visit, CareLink $link, Centre $centre): array
    {
        $country = Country::of($centre->country);

        return ['now' => $this->cost->visit($visit, Patient::query()->findOrFail($visit->patient_id), $country, $link->seesAll()), 'told' => $this->cost->told($visit, $country)];
    }

    /** @return array{link: string, id: string} */
    private function address(CareLink $link, string $key): array
    {
        return ['link' => $link->id, 'id' => Visit::query()->where('key', $key)->sole()->id];
    }

    /** @param  callable(Visit, Centre, CareLink): void  $work */
    private function change(Account $account, string $linkId, string $visitId, callable $work): void
    {
        $this->files->inside(CareLink::mine($account, $linkId), function (Centre $centre, CareLink $link) use ($visitId, $work): void {
            // What the desk has booked is changed by the desk.
            $visit = Visit::query()->where('link_id', $link->id)->lockForUpdate()->findOrFail($visitId);
            $settings = BookingSettings::current();

            if ($visit->state === VisitState::Booked && ! $this->inTime($visit, $settings)) {
                throw new Refusal("It is too late to change this here. Please call {$this->looks->of($centre)->name()}: {$settings->phone}");
            }

            $work($visit, $centre, $link);
        });
    }

    /** @return array<string, mixed> */
    private function line(Visit $v, Centre $centre, CareLink $link): array
    {
        $here = $v->starts_at->copy()->setTimezone(Country::of($centre->country)->timezone);

        return [
            'id' => $v->id, 'link' => $link->id, 'centre' => $this->looks->of($centre)->name(), 'centreId' => $centre->id, 'who' => $link->person->first_name, 'whoId' => $link->person_id, 'staff' => $v->person->name, 'service' => $v->service->name,
            'day' => $here->toDateString(), 'time' => $here->format('H:i'), 'minutes' => (int) $v->starts_at->diffInMinutes($v->ends_at), 'state' => $v->state->value, 'at' => $v->starts_at->getTimestamp(),
            'video' => $v->service->kind === 'video', 'ahead' => in_array($v->state, [VisitState::Booked, VisitState::Arrived, VisitState::Inside], true) && $v->ends_at->gt(now()->subHours(2)),
        ];
    }

    private function inTime(Visit $visit, BookingSettings $settings): bool
    {
        return $visit->starts_at->gt(now()->addHours($settings->change_hours));
    }

    private function check(BookingWish $wish, Centre $centre, ?string $moving): void
    {
        $settings = BookingSettings::current();
        $country = Country::of($centre->country);
        $service = Service::query()->where(['offered' => true, 'online' => true])->find($wish->service) ?? throw new Refusal('This cannot be booked online. Please call the centre.');

        if (! $this->bookable($settings)->contains(fn (StaffMember $m): bool => $m->id === $wish->person)) {
            throw new Refusal('This person cannot be booked online. Choose another one.');
        }

        if ($wish->day > $country->today()->addDays($settings->days_ahead)->toDateString() || ! in_array($wish->time, array_column($this->free($wish->day, [$wish->person], $service, $settings, $country, $moving), 'time'), true)) {
            throw new Refusal('This time is not free any more. Choose another one.');
        }
    }

    /** @return Collection<int, StaffMember> */
    private function bookable(BookingSettings $settings): Collection
    {
        return $this->diary->people()->filter(fn (StaffMember $m): bool => in_array($m->id, $settings->people, true))->values();
    }

    /**
     * @param  list<string>  $people
     * @return list<array{time: string, people: list<string>}>
     */
    private function free(string $day, array $people, Service $service, BookingSettings $settings, Country $country, ?string $moving): array
    {
        $earliest = now()->addHours($settings->lead_hours);
        $found = [];

        foreach ($this->times->on($day, $people, $service->minutes, $country->timezone, $moving, $service->kind === 'video') as $person => $times) {
            foreach ($times as $time) {
                Carbon::parse("{$day} {$time}", $country->timezone)->gte($earliest) && $found[$time][] = (string) $person;
            }
        }

        ksort($found);

        return array_map(fn (string $time, array $who): array => ['time' => $time, 'people' => $who], array_keys($found), array_values($found));
    }
}
