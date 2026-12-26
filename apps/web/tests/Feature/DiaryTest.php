<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Diary\BookingWish;
use App\Diary\DaysAway;
use App\Diary\Diary;
use App\Diary\Room;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Diary\Waiting;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Prices\Service;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

const LEAD = '0821111111';

function inDiary(Centre $centre, Closure $work): mixed
{
    app()->forgetScopedInstances();

    return app(CentreContext::class)->run($centre->id, $work);
}

beforeEach(function (): void {
    // A Tuesday morning.
    $this->travelTo(new DateTimeImmutable('2027-01-05 07:30', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => LEAD]);
    $this->centre = Centre::query()->sole();
    [$this->nomsa, $this->kagiso, $this->service, $this->short, $this->naledi, $this->pieter, $this->room] = inDiary($this->centre, fn (): array => [
        Patient::query()->where('file_number', 5)->sole()->id, Patient::query()->where('file_number', 6)->sole()->id,
        Service::query()->where('name', 'Doctor visit')->sole()->id, Service::query()->where('name', 'Injection')->sole()->id,
        ...StaffMember::query()->get()->filter(fn (StaffMember $m): bool => in_array('doctor-and-solo-gp', $m->roles, true))->sortByDesc(fn (StaffMember $m): int => count($m->roles))->pluck('id')->all(),
        Room::query()->where('name', 'Room 1')->sole()->id,
    ]);
    $this->wish = fn (array $change = []): array => ['key' => (string) Str::uuid(), 'service' => $this->service, 'person' => $this->naledi, 'day' => '2027-01-07', 'time' => '10:00', 'reason' => 'Cough', ...$change];
    $this->book = fn (string $patient, array $change = []) => at($this, LEAD, $this->centre)->post("/centre/patients/{$patient}/visit", ($this->wish)($change));
    $this->last = fn (): Visit => inDiary($this->centre, fn (): Visit => Visit::query()->latest('id')->firstOrFail());
});

it('books a free time and locks the reason', function (): void {
    ($this->book)($this->nomsa)->assertSessionHas('message.title', 'Booked for Thu 7 Jan at 10:00');
    $row = inDiary($this->centre, fn () => DB::table('visits')->latest('id')->first());
    expect($row->reason)->not->toContain('Cough')->and($row->starts_at)->toStartWith('2027-01-07 08:00');
    at($this, LEAD, $this->centre)->get('/centre/diary?day=2027-01-07')->assertInertia(fn (AssertableInertia $p) => $p->has('visits', 1)->where('visits.0.time', '10:00')->where('visits.0.until', '10:15')->where('week.3.count', 1));
});

it('never books the same time twice, for the doctor, the room or the patient', function (): void {
    ($this->book)($this->nomsa, ['room' => $this->room])->assertSessionHas('message.kind', 'done');
    ($this->book)($this->kagiso)->assertSessionHas('message.kind', 'stopped');
    ($this->book)($this->kagiso, ['person' => $this->pieter, 'room' => $this->room])->assertSessionHas('message.text', 'The room is taken at this time. Choose another room or time.');
    ($this->book)($this->nomsa, ['person' => $this->pieter])->assertSessionHas('message.text', 'This patient has another visit at this time.');
    ($this->book)($this->kagiso, ['person' => $this->pieter])->assertSessionHas('message.kind', 'done');
    ($this->book)($this->kagiso, ['time' => '10:15'])->assertSessionHas('message.kind', 'done');
});

it('lets the database refuse an overlap that slipped past the check', function (): void {
    ($this->book)($this->nomsa);
    inDiary($this->centre, function (): void {
        $v = Visit::query()->latest('id')->firstOrFail();
        $copy = $v->replicate(['bill_id']);
        $copy->fill(['patient_id' => $this->kagiso, 'key' => (string) Str::uuid(), 'starts_at' => $v->starts_at->addMinutes(5), 'ends_at' => $v->ends_at->addMinutes(5)])->save();
    });
})->throws(QueryException::class, 'one_visit_per_person');

it('books once, also after a second tap', function (): void {
    $wish = ($this->wish)();
    at($this, LEAD, $this->centre)->post("/centre/patients/{$this->nomsa}/visit", $wish);
    at($this, LEAD, $this->centre)->post("/centre/patients/{$this->nomsa}/visit", $wish)->assertSessionHas('message.kind', 'done');
    expect(inDiary($this->centre, fn () => Visit::query()->where('key', $wish['key'])->count()))->toBe(1);
});

it('refuses times outside working hours, in the break, on days away and in the past', function (array $change): void {
    inDiary($this->centre, fn () => DaysAway::create(['staff_member_id' => $this->pieter, 'first_day' => '2027-01-07', 'last_day' => '2027-01-08']));
    ($this->book)($this->nomsa, isset($change['pieter']) ? ['person' => $this->pieter] : $change)->assertSessionHas('message.kind', 'stopped');
})->with([[['time' => '07:00']], [['time' => '13:15']], [['time' => '16:50']], [['day' => '2027-01-04']], [['day' => '2028-06-01']], [['pieter' => true]]]);

it('shows free times per day, with who is free', function (): void {
    ($this->book)($this->nomsa);
    at($this, LEAD, $this->centre)->get("/centre/patients/{$this->kagiso}/visit?service={$this->service}&day=2027-01-07")->assertInertia(function (AssertableInertia $p): void {
        $times = collect($p->toArray()['props']['times']['2027-01-07'])->keyBy('time');
        expect($times['10:00']['people'])->not->toContain($this->naledi)->toContain($this->pieter)->and($times['10:15']['people'])->toContain($this->naledi)->and($times->has('13:00'))->toBeFalse();
    });
});

it('does not offer a time when the patient is somewhere else, also not with another doctor', function (): void {
    ($this->book)($this->nomsa);
    $times = fn (string $path): array => array_column(at($this, LEAD, $this->centre)->get($path)->viewData('page')['props']['times']['2027-01-07'], 'time');
    expect($times("/centre/patients/{$this->nomsa}/visit?service={$this->service}&day=2027-01-07"))->not->toContain('10:00')->toContain('10:15')
        // Moving this very visit: its own time does not count.
        ->and($times('/centre/visits/'.($this->last)()->id.'/move?day=2027-01-07'))->toContain('10:00');
});

it('moves and cancels with a reason, and frees the old time', function (): void {
    ($this->book)($this->nomsa);
    $id = ($this->last)()->id;
    at($this, LEAD, $this->centre)->put("/centre/visits/{$id}", ($this->wish)(['time' => '11:00']))->assertSessionHasErrors('why');
    at($this, LEAD, $this->centre)->put("/centre/visits/{$id}", ($this->wish)(['time' => '10:00', 'why' => 'Same time is fine']))->assertSessionHas('message.kind', 'done');
    at($this, LEAD, $this->centre)->put("/centre/visits/{$id}", ($this->wish)(['time' => '11:00', 'why' => 'Bus is late']))->assertSessionHas('message.kind', 'done');
    ($this->book)($this->kagiso)->assertSessionHas('message.kind', 'done');
    at($this, LEAD, $this->centre)->post("/centre/visits/{$id}/cancel", ['reason' => ''])->assertSessionHasErrors('reason');
    at($this, LEAD, $this->centre)->post("/centre/visits/{$id}/cancel", ['reason' => 'Feels better'])->assertSessionHas('message.kind', 'done');
    at($this, LEAD, $this->centre)->post("/centre/visits/{$id}/cancel", ['reason' => 'Again'])->assertSessionHas('message.kind', 'stopped');
    ($this->book)($this->kagiso, ['time' => '11:00'])->assertSessionHas('message.kind', 'done');
});

it('follows the patient through the day, one step back when tapped wrong', function (): void {
    ($this->book)($this->nomsa, ['day' => '2027-01-05', 'time' => '15:00']);
    $id = ($this->last)()->id;
    $step = fn (string $to) => at($this, LEAD, $this->centre)->from("/centre/visits/{$id}")->post("/centre/visits/{$id}/step", ['to' => $to]);
    $step('done')->assertSessionHas('message.kind', 'stopped');
    $step('missed')->assertSessionHas('message.text', 'The visit has not started yet. To take it out, use Cancel.');
    $step('arrived')->assertSessionMissing('message');
    $this->travel(12)->minutes();
    $step('inside');
    $step('done');
    $step('inside');
    $step('done');
    $visit = ($this->last)();
    expect($visit->state)->toBe(VisitState::Done)->and((int) $visit->arrived_at->diffInMinutes($visit->inside_at))->toBe(12);
    at($this, LEAD, $this->centre)->post("/centre/visits/{$id}/cancel", ['reason' => 'Too late'])->assertSessionHas('message.kind', 'stopped');
});

it('refuses "arrived" on another day', function (): void {
    ($this->book)($this->nomsa);
    $id = ($this->last)()->id;
    at($this, LEAD, $this->centre)->get("/centre/visits/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('visit.next', []));
    at($this, LEAD, $this->centre)->post("/centre/visits/{$id}/step", ['to' => 'arrived'])->assertSessionHas('message.kind', 'stopped');
});

it('does not bring back a missed visit when the time is given away', function (): void {
    ($this->book)($this->nomsa, ['day' => '2027-01-05', 'time' => '15:00']);
    $id = ($this->last)()->id;
    $this->travelTo(new DateTimeImmutable('2027-01-05 14:55', new DateTimeZone('Africa/Johannesburg')));
    inDiary($this->centre, fn () => Visit::query()->whereKey($id)->update(['state' => 'missed']));
    ($this->book)($this->kagiso, ['day' => '2027-01-05', 'time' => '15:00'])->assertSessionHas('message.kind', 'done');
    at($this, LEAD, $this->centre)->post("/centre/visits/{$id}/step", ['to' => 'booked'])->assertSessionHas('message.text', 'Somebody just took this time. Choose another one.');
});

it('offers a freed time to who waits longest and fits', function (): void {
    ($this->book)($this->nomsa, ['time' => '14:00']);
    $id = ($this->last)()->id;
    $wait = fn (string $patient, array $change = []) => at($this, LEAD, $this->centre)->post("/centre/patients/{$patient}/wait", ['service' => $this->service, 'person' => null, 'until' => '2027-01-20', 'part' => 'any', ...$change])->assertSessionHas('message.kind', 'done');
    $wait($this->kagiso, ['part' => 'morning']);
    $wait($this->kagiso, ['service' => $this->short, 'part' => 'afternoon']);
    at($this, LEAD, $this->centre)->post("/centre/visits/{$id}/cancel", ['reason' => 'Feels better']);
    $waiting = null;
    at($this, LEAD, $this->centre)->get("/centre/visits/{$id}")->assertInertia(function (AssertableInertia $p) use (&$waiting): void {
        $list = $p->toArray()['props']['visit']['couldTake'];
        expect($list)->toHaveCount(1)->and($list[0]['service'])->toBe('Injection')->and($list[0]['mayMessage'])->toBeFalse();
        $waiting = $list[0]['id'];
    });
    at($this, LEAD, $this->centre)->post("/centre/visits/{$id}/offer/{$waiting}")->assertSessionHas('message.kind', 'stopped');
    inDiary($this->centre, fn () => Patient::query()->whereKey($this->kagiso)->update(['messages' => 'yes']));
    at($this, LEAD, $this->centre)->post("/centre/visits/{$id}/offer/{$waiting}")->assertSessionHas('message.kind', 'done');
    // Booking takes the patient off the list.
    ($this->book)($this->kagiso, ['service' => $this->short, 'time' => '14:00']);
    expect(inDiary($this->centre, fn () => Waiting::query()->where('service_id', $this->short)->count()))->toBe(0);
});

it('reminds once, the day before, and only with a yes', function (): void {
    inDiary($this->centre, fn () => [Visit::query()->update(['reminded_at' => now()]), Patient::query()->whereKey($this->nomsa)->update(['messages' => 'yes'])]);
    ($this->book)($this->nomsa)->assertSessionHas('message.text', 'The patient gets a message.');
    ($this->book)($this->kagiso, ['time' => '10:30'])->assertSessionHas('message.kind', 'done');
    $count = fn () => inDiary($this->centre, fn () => CentreMessage::query()->where('template', 'visit_reminder')->count());
    app()->forgetScopedInstances();
    $this->artisan('visits:remind')->assertSuccessful();
    expect($count())->toBe(0);
    $this->travelTo(new DateTimeImmutable('2027-01-06 10:00', new DateTimeZone('Africa/Johannesburg')));
    app()->forgetScopedInstances();
    $this->artisan('visits:remind');
    app()->forgetScopedInstances();
    $this->artisan('visits:remind');
    expect($count())->toBe(1);
    $texts = inDiary($this->centre, fn () => CentreMessage::query()->where('template', 'visit_reminder')->sole()->values);
    expect($texts)->toBe(['centre' => 'Sunrise Medical Centre', 'day' => 'Thu 7 Jan', 'time' => '10:00']);
});

it('makes the bill from the visit', function (): void {
    ($this->book)($this->nomsa, ['day' => '2027-01-05', 'time' => '15:00']);
    $id = ($this->last)()->id;
    at($this, LEAD, $this->centre)->get("/centre/patients/{$this->nomsa}/bill?visit={$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('visit.service', $this->service)->where('visit.person', $this->naledi));
    at($this, LEAD, $this->centre)->post("/centre/patients/{$this->nomsa}/bill", ['key' => (string) Str::uuid(), 'payer' => 'cash', 'visit' => $id, 'lines' => [['service' => $this->service, 'quantity' => 1]], 'expected' => 52000])->assertSessionHas('message.kind', 'done');
    expect(($this->last)()->bill_id)->toBe(inDiary($this->centre, fn () => Bill::query()->latest('number')->firstOrFail()->id));
});

it('plans hours, days away and rooms, for managers only', function (): void {
    $put = fn (array $days) => at($this, LEAD, $this->centre)->put("/centre/diary/plan/{$this->naledi}", ['days' => $days]);
    $put([['weekday' => 1, 'starts' => '09:00', 'ends' => '08:00']])->assertSessionHas('message.text', 'Check Monday: the times must go from early to late.');
    $put([['weekday' => 4, 'starts' => '09:00', 'ends' => '12:00', 'break_from' => '10:00', 'break_to' => '10:30']])->assertSessionHas('message.kind', 'done');
    ($this->book)($this->nomsa)->assertSessionHas('message.kind', 'stopped');
    ($this->book)($this->nomsa, ['time' => '09:30'])->assertSessionHas('message.kind', 'done');
    at($this, LEAD, $this->centre)->post("/centre/diary/plan/{$this->naledi}/away", ['first' => '2027-01-07', 'last' => '2027-01-07'])->assertSessionHas('message.title', '1 visit is booked on these days');
    at($this, LEAD, $this->centre)->post('/centre/diary/rooms', ['name' => 'room 1'])->assertSessionHas('message.kind', 'stopped');
    at($this, LEAD, $this->centre)->delete("/centre/diary/rooms/{$this->room}")->assertSessionHas('message.kind', 'done');
    at($this, LEAD, $this->centre)->post('/centre/diary/rooms', ['name' => 'Room 1'])->assertSessionHas('message.kind', 'done');
});

it('keeps diaries of two centres apart, and hides them from roles without a need', function (): void {
    ($this->book)($this->nomsa);
    $id = ($this->last)()->id;
    $other = openCentre('Hillside', '0822222222');
    at($this, '0822222222', $other)->get("/centre/visits/{$id}")->assertNotFound();
    at($this, '0822222222', $other)->post("/centre/visits/{$id}/cancel", ['reason' => 'x'])->assertNotFound();
    at($this, '0822222222', $other)->get('/centre/diary?day=2027-01-07')->assertInertia(fn (AssertableInertia $p) => $p->has('visits', 0));
    at($this, LEAD, $this->centre)->post('/centre/team', ['name' => 'Finance', 'phone' => '0824444444', 'roles' => ['centre-finance']]);
    at($this, '0824444444', $this->centre)->get('/centre/diary')->assertForbidden();
});

it('refuses a person or room of another centre', function (): void {
    $other = openCentre('Hillside', '0822222222');
    $stranger = inDiary($other, fn () => StaffMember::query()->sole()->id);
    expect(fn () => inDiary($this->centre, fn () => app(Diary::class)->book(new BookingWish($this->service, $stranger, '2027-01-07', '10:00', null, ''), $this->nomsa, (string) Str::uuid(), $this->centre, StaffMember::query()->firstOrFail())))->toThrow(Refusal::class);
});
