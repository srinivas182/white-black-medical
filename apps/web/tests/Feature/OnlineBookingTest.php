<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\Booking\VisitForm;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Diary\Visit;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Prices\Service;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

const MATRON = '0821111111';
const MOTHER = '0834444444';
const STRANGER = '0835555555';
const COUNTER = '0836666666';

function inBooking(Centre $centre, Closure $work): mixed
{
    app()->forgetScopedInstances();

    return app(CentreContext::class)->run($centre->id, $work);
}

function relative(string $phone, string $first, string $last, string $born, string $relation): string
{
    return Account::forPhone(Phone::from($phone))->people()->create(['first_name' => $first, 'last_name' => $last, 'birth_date' => $born, 'relation' => $relation])->id;
}

beforeEach(function (): void {
    // A Tuesday morning.
    $this->travelTo(new DateTimeImmutable('2027-01-05 07:30', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => MATRON]);
    $this->centre = Centre::query()->sole();
    [$this->service, $this->doctor, $this->hidden, $this->nomsa] = inBooking($this->centre, fn (): array => [
        Service::query()->where('name', 'Doctor visit')->sole()->id, StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->roles === ['doctor-and-solo-gp'])->id,
        Service::query()->where('name', 'Wound dressing')->sole()->id, Patient::query()->where('file_number', 5)->sole(),
    ]);
    inBooking($this->centre, fn () => app(Team::class)->invite(Phone::from(COUNTER), 'Zodwa Sithole', ['receptionist'], StaffMember::query()->firstOrFail()));
    $this->me = relative(MOTHER, 'Lindiwe', 'Zulu', '1990-05-01', 'self');
    $this->first = ['sex' => 'female', 'id_kind' => 'none', 'payer' => 'cash'];
    $this->wish = fn (array $change = []): array => ['key' => (string) Str::uuid(), 'who' => $this->me, 'service' => $this->service, 'staff' => $this->doctor, 'day' => '2027-01-07', 'time' => '10:00', 'reason' => 'Cough', ...$this->first, ...$change];
    $this->book = fn (array $change = [], string $phone = MOTHER) => at($this, $phone)->post("/me/book/{$this->centre->id}", ($this->wish)($change));
    $this->mine = fn (string $phone = MOTHER): array => at($this, $phone)->get('/me/visits')->viewData('page')['props'];
    $this->file = fn (): Patient => inBooking($this->centre, fn (): Patient => Patient::query()->orderByDesc('file_number')->firstOrFail());
});

it('finds centres by name and town, only when they are open for it', function (): void {
    $find = fn (string $text) => at($this, MOTHER)->get("/me/book?find={$text}")->viewData('page')['props']['places'];
    expect($find('sunr'))->toHaveCount(1)->and($find('soweto sunrise'))->toHaveCount(1)->and($find('Durban'))->toBe([])->and($find('%25'))->toBe([]);
    DB::table('booking_places')->update(['open' => false]);
    expect($find('sunr'))->toBe([]);
    ($this->book)()->assertSessionHas('message.kind', 'stopped');
});

it('lets a patient book, and makes a file that nobody has checked', function (): void {
    ($this->book)(['messages' => 'yes'])->assertSessionHas('message.title', 'Your visit is booked');
    $file = ($this->file)();
    expect($file->messages)->toBe('yes');
    inBooking($this->centre, fn () => expect($file->name())->toBe('Lindiwe Zulu')->and($file->unchecked)->toBeTrue()->and($file->phone)->toBe('+27834444444')->and($file->id_number)->toBeNull());
    $mine = ($this->mine)();
    expect($mine['next'])->toHaveCount(1)->and($mine['next'][0])->toMatchArray(['time' => '10:00', 'day' => '2027-01-07', 'who' => 'Lindiwe', 'centre' => 'Sunrise Medical Centre']);
    at($this, MATRON, $this->centre)->get('/centre/diary?day=2027-01-07')->assertInertia(fn (AssertableInertia $p) => $p->where('visits.0.online', true)->where('visits.0.unchecked', true));
    // Only one visit before the desk knows who it is.
    ($this->book)(['time' => '11:00'])->assertSessionHas('message.kind', 'stopped');
});

it('books once after a second tap, and never a time that is gone', function (): void {
    $wish = ($this->wish)();
    at($this, MOTHER)->post("/me/book/{$this->centre->id}", $wish);
    at($this, MOTHER)->post("/me/book/{$this->centre->id}", $wish)->assertSessionHas('message.kind', 'done');
    expect(($this->mine)()['next'])->toHaveCount(1);
    $other = relative(STRANGER, 'Themba', 'Nkosi', '1980-01-01', 'self');
    ($this->book)(['who' => $other], STRANGER)->assertSessionHas('message.text', 'This time is not free any more. Choose another one.');
    expect(($this->mine)(STRANGER)['next'])->toBe([])->and(CareLink::query()->count())->toBe(1);
});

it('keeps to what the centre allows', function (array $change): void {
    ($this->book)(isset($change['hidden']) ? ['service' => $this->hidden] : $change)->assertSessionHas('message.kind', 'stopped');
})->with([[['hidden' => true]], [['day' => '2027-01-05', 'time' => '09:00']], [['day' => '2027-03-01']], [['staff' => '019b0000-0000-7000-8000-000000000000']]]);

it('asks for the details the first time, and checks the ID number', function (): void {
    ($this->book)(['sex' => null, 'payer' => null, 'id_kind' => null])->assertSessionHas('message.text', 'Tell us a few things about this person first.');
    ($this->book)(['id_kind' => 'za', 'id_number' => '7503305044089'])->assertSessionHasErrors(['id_number' => 'This ID number does not fit the birth date of Lindiwe.']);
    ($this->book)(['payer' => 'medical_aid'])->assertSessionHasErrors(['scheme', 'member']);
});

it('never says that a file exists, whatever a stranger types', function (): void {
    $number = inBooking($this->centre, fn () => $this->nomsa->id_number);
    // Somebody types the name, birth date and ID number of a patient of this centre.
    $fake = relative(STRANGER, 'Nomsa', 'Dlamini', '1984-06-09', 'self');
    ($this->book)(['who' => $fake, 'id_kind' => 'za', 'id_number' => $number], STRANGER)->assertSessionHas('message.title', 'Your visit is booked');
    expect(($this->mine)(STRANGER)['next'])->toHaveCount(1)->and(($this->mine)(STRANGER)['before'])->toBe([]);
    $new = ($this->file)();
    expect($new->id)->not->toBe($this->nomsa->id)->and(inBooking($this->centre, fn () => $new->typed_id))->toBe(['kind' => 'za', 'number' => $number]);
    at($this, MATRON, $this->centre)->get("/centre/patients/{$new->id}")->assertInertia(fn (AssertableInertia $p) => $p->has('check.maybe', 1)->where('check.maybe.0.number', 5)->where('check.maybe.0.sure', true));
});

it('puts both files together after the desk has looked, and still shows only own bookings', function (): void {
    $nomsa = relative(MOTHER, 'Nomsa', 'Dlamini', '1984-06-09', 'other');
    ($this->book)(['who' => $nomsa]);
    $new = ($this->file)();
    at($this, MATRON, $this->centre)->post("/centre/patients/{$new->id}/bill", [])->assertSessionHasErrors();
    at($this, MATRON, $this->centre)->post("/centre/patients/{$new->id}/check", ['same' => $this->nomsa->id, 'id_seen' => true])->assertSessionHas('message.kind', 'done');
    at($this, MATRON, $this->centre)->post("/centre/patients/{$new->id}/check", ['id_seen' => true])->assertNotFound();
    at($this, MATRON, $this->centre)->get("/centre/patients/{$new->id}")->assertNotFound();
    // The desk had booked Nomsa for today and tomorrow. The account does not see that.
    expect(inBooking($this->centre, fn () => Visit::query()->where('patient_id', $this->nomsa->id)->count()))->toBe(3)->and(($this->mine)()['next'])->toHaveCount(1);
});

it('says so when both files have a visit at the same time', function (): void {
    $nomsa = relative(MOTHER, 'Nomsa', 'Dlamini', '1984-06-09', 'other');
    $old = inBooking($this->centre, fn () => Visit::query()->where('patient_id', $this->nomsa->id)->where('state', 'booked')->latest('starts_at')->firstOrFail());
    $time = $old->starts_at->setTimezone('Africa/Johannesburg');
    $free = $old->staff_member_id === $this->doctor ? inBooking($this->centre, fn () => StaffMember::query()->oldest()->firstOrFail()->id) : $this->doctor;
    ($this->book)(['who' => $nomsa, 'day' => $time->toDateString(), 'time' => $time->format('H:i'), 'staff' => $free])->assertSessionHas('message.kind', 'done');
    at($this, MATRON, $this->centre)->post('/centre/patients/'.($this->file)()->id.'/check', ['same' => $this->nomsa->id, 'id_seen' => true])->assertSessionHas('message.kind', 'stopped');
    expect(($this->file)()->unchecked)->toBeTrue();
});

it('checks a new person, and then allows more visits', function (): void {
    ($this->book)();
    $file = ($this->file)();
    at($this, COUNTER, $this->centre)->post("/centre/patients/{$file->id}/check", ['id_seen' => true])->assertSessionHas('message.title', 'Lindiwe Zulu is checked');
    at($this, COUNTER, $this->centre)->post("/centre/patients/{$file->id}/check", ['id_seen' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->book)(['time' => '11:00', 'sex' => null, 'payer' => null, 'id_kind' => null])->assertSessionHas('message.kind', 'done');
    expect(($this->mine)()['next'])->toHaveCount(2);
});

it('makes no bill before somebody has checked the person', function (): void {
    ($this->book)();
    at($this, MATRON, $this->centre)->post('/centre/patients/'.($this->file)()->id.'/bill', ['key' => (string) Str::uuid(), 'payer' => 'cash', 'doctor' => $this->doctor, 'lines' => [['service' => $this->service, 'quantity' => 1]], 'expected' => 52000])
        ->assertSessionHas('message.text', 'First check who this is: open the file of the patient. A bill stays with its file for ever.');
});

it('moves and cancels in time, and says whom to call when it is late', function (): void {
    ($this->book)();
    $v = ($this->mine)()['next'][0];
    $here = "/me/visits/{$v['link']}/{$v['id']}";
    at($this, MOTHER)->put($here, ['staff' => $this->doctor, 'day' => '2027-01-07', 'time' => '11:00'])->assertSessionHas('message.title', 'Your visit is moved');
    expect(($this->mine)()['next'][0]['time'])->toBe('11:00')->and(inBooking($this->centre, fn () => Visit::query()->findOrFail($v['id'])->reason))->toBe('Cough');
    $this->travelTo(new DateTimeImmutable('2027-01-07 07:30', new DateTimeZone('Africa/Johannesburg')));
    at($this, MOTHER)->post("{$here}/cancel")->assertSessionHas('message.text', 'It is too late to change this here. Please call Sunrise Medical Centre: 011 555 0100');
    $this->travelTo(new DateTimeImmutable('2027-01-07 06:30', new DateTimeZone('Africa/Johannesburg')));
    at($this, MOTHER)->post("{$here}/cancel", ['why' => 'Better now'])->assertSessionHas('message.title', 'Your visit is cancelled');
    expect(($this->mine)()['next'])->toBe([])->and(inBooking($this->centre, fn () => Visit::query()->findOrFail($v['id'])->cancelled_because))->toBe('Patient: Better now');
});

it('never opens a visit of somebody else', function (): void {
    ($this->book)();
    $v = ($this->mine)()['next'][0];
    $theirs = relative(STRANGER, 'Themba', 'Nkosi', '1980-01-01', 'self');
    $here = "/me/visits/{$v['link']}/{$v['id']}";
    at($this, STRANGER)->get($here)->assertNotFound();
    at($this, STRANGER)->put($here, ['staff' => $this->doctor, 'day' => '2027-01-07', 'time' => '11:00'])->assertNotFound();
    at($this, STRANGER)->post("{$here}/cancel")->assertNotFound();
    at($this, STRANGER)->put("{$here}/form", ['allergies' => 'x'])->assertNotFound();
    ($this->book)(['who' => $this->me, 'time' => '12:00'], STRANGER)->assertNotFound();
    // Not even with an own link in front of the visit of somebody else.
    ($this->book)(['who' => $theirs, 'time' => '12:00'], STRANGER);
    $own = ($this->mine)(STRANGER)['next'][0]['link'];
    at($this, STRANGER)->get("/me/visits/{$own}/{$v['id']}")->assertNotFound();
    at($this, STRANGER)->get("/me/book/{$this->centre->id}?service={$this->service}")->assertOk();
    $this->getJson("/me/visits/{$own}/{$v['id']}/move")->assertNotFound();
});

it('gives the words before the visit to the care team, not to the desk', function (): void {
    ($this->book)();
    $v = ($this->mine)()['next'][0];
    at($this, MOTHER)->put("/me/visits/{$v['link']}/{$v['id']}/form", ['medicines' => 'Panado', 'allergies' => 'Penicillin', 'more' => ''])->assertSessionHas('message.kind', 'done');
    expect(json_encode(inBooking($this->centre, fn () => DB::table('visit_forms')->sole())))->not->toContain('Penicillin');
    at($this, COUNTER, $this->centre)->get("/centre/visits/{$v['id']}")->assertInertia(fn (AssertableInertia $p) => $p->where('form.filled', true)->where('form.health', null));
    at($this, MATRON, $this->centre)->get("/centre/visits/{$v['id']}")->assertInertia(fn (AssertableInertia $p) => $p->where('form.health.allergies', 'Penicillin'));
    expect(inBooking($this->centre, fn () => DB::table('activities')->where('action', 'patient.form_read')->count()))->toBe(1);
    inBooking($this->centre, fn () => Visit::query()->findOrFail($v['id'])->update(['state' => 'inside']));
    at($this, MOTHER)->put("/me/visits/{$v['link']}/{$v['id']}/form", ['allergies' => 'None'])->assertSessionHas('message.kind', 'stopped');
    expect(inBooking($this->centre, fn () => VisitForm::query()->sole()->health['allergies']))->toBe('Penicillin');
});

it('opens a file only with a code from the desk and the right birth date', function (): void {
    $nomsa = relative(STRANGER, 'Nomsa', 'Dlamini', '1984-06-09', 'self');
    $wrong = relative(MOTHER, 'Somebody', 'Else', '1984-06-10', 'other');
    at($this, COUNTER, $this->centre)->post("/centre/patients/{$this->nomsa->id}/code")->assertSessionHas('code');
    $code = session('code');
    expect($code)->toMatch('/^\d{8}$/')->and(DB::table('connect_codes')->sole()->fingerprint)->not->toContain($code);
    at($this, MOTHER)->post('/me/connect', ['who' => $wrong, 'code' => $code])->assertSessionHas('message.kind', 'stopped');
    at($this, STRANGER)->post('/me/connect', ['who' => $nomsa, 'code' => '00000000'])->assertSessionHas('message.kind', 'stopped');
    at($this, STRANGER)->post('/me/connect', ['who' => $nomsa, 'code' => substr($code, 0, 4).' '.substr($code, 4)])->assertSessionHas('message.kind', 'done');
    expect(count(($this->mine)(STRANGER)['next']) + count(($this->mine)(STRANGER)['before']))->toBe(2);
    // A code works once.
    $again = relative(MOTHER, 'Nomsa', 'Dlamini', '1984-06-09', 'other');
    at($this, MOTHER)->post('/me/connect', ['who' => $again, 'code' => $code])->assertSessionHas('message.kind', 'stopped');
    // What the desk booked is not changed by the patient.
    $v = ($this->mine)(STRANGER)['next'][0];
    at($this, STRANGER)->post("/me/visits/{$v['link']}/{$v['id']}/cancel")->assertNotFound();
    at($this, COUNTER, $this->centre)->delete("/centre/patients/{$this->nomsa->id}/app");
    expect(($this->mine)(STRANGER)['next'])->toBe([]);
});

it('forgets a code after 15 minutes and stops guessing', function (): void {
    $nomsa = relative(STRANGER, 'Nomsa', 'Dlamini', '1984-06-09', 'self');
    at($this, COUNTER, $this->centre)->post("/centre/patients/{$this->nomsa->id}/code");
    $code = session('code');
    $this->travel(16)->minutes();
    at($this, STRANGER)->post('/me/connect', ['who' => $nomsa, 'code' => $code])->assertSessionHas('message.kind', 'stopped');
    for ($i = 0; $i < 9; $i++) {
        at($this, STRANGER)->post('/me/connect', ['who' => $nomsa, 'code' => '1234567'.$i]);
    }
    at($this, STRANGER)->post('/me/connect', ['who' => $nomsa, 'code' => '12345678'])->assertTooManyRequests();
});

it('shows another adult only what was booked here, also with a code', function (): void {
    $nomsa = relative(MOTHER, 'Nomsa', 'Dlamini', '1984-06-09', 'parent');
    at($this, COUNTER, $this->centre)->post("/centre/patients/{$this->nomsa->id}/code");
    at($this, MOTHER)->post('/me/connect', ['who' => $nomsa, 'code' => session('code')])->assertSessionHas('message.kind', 'done');
    expect(($this->mine)()['next'])->toBe([]);
    // Turning the parent into a child afterwards opens nothing.
    at($this, MOTHER)->put("/me/people/{$nomsa}", ['first_name' => 'Nomsa', 'last_name' => 'Dlamini', 'birth_date' => '2020-06-09', 'relation' => 'child']);
    expect(($this->mine)()['next'])->toBe([]);
});

it('lets only the owner and practice manager set it, and says what is missing', function (): void {
    $data = ['open' => true, 'phone' => '011 555 0100', 'town' => 'Soweto', 'lead_hours' => 2, 'days_ahead' => 30, 'change_hours' => 24, 'people' => [$this->doctor], 'services' => [$this->service]];
    at($this, COUNTER, $this->centre)->put('/centre/diary/online', $data)->assertForbidden();
    at($this, MATRON, $this->centre)->put('/centre/diary/online', [...$data, 'people' => []])->assertSessionHas('message.text', 'Choose at least one person whom patients may book.');
    at($this, MATRON, $this->centre)->put('/centre/diary/online', [...$data, 'services' => []])->assertSessionHas('message.kind', 'stopped');
    at($this, MATRON, $this->centre)->put('/centre/diary/online', [...$data, 'phone' => '12'])->assertSessionHasErrors('phone');
    at($this, MATRON, $this->centre)->put('/centre/diary/online', $data)->assertSessionHas('message.kind', 'done');
    ($this->book)();
    at($this, MATRON, $this->centre)->get('/centre/diary/online')->assertInertia(fn (AssertableInertia $p) => $p->where('numbers.online', 1)->where('numbers.unchecked', 1)->where('numbers.coming', 1)->where('days.values.13', 1)->where('settings.people', [$this->doctor]));
});

it('works the same in the patient app', function (): void {
    $phone = Account::forPhone(Phone::from(MOTHER))->createToken('Test phone');
    $phone->accessToken->forceFill(['door_open' => true])->save();
    $token = $phone->plainTextToken;
    $call = function (string $method, string $path, array $data = []) use ($token) {
        app()->forgetScopedInstances();

        return $this->withToken($token)->json($method, "/api/v1{$path}", $data);
    };
    $call('GET', '/me/book?find=sunrise')->assertOk()->assertJsonCount(1, 'places');
    $times = $call('GET', "/me/book/{$this->centre->id}?service={$this->service}&day=2027-01-07")->assertOk()->json('times.2027-01-07');
    expect($times[0]['time'])->toBe('08:00');
    $made = $call('POST', "/me/book/{$this->centre->id}", ($this->wish)())->assertCreated()->json();
    $call('PUT', "/me/visits/{$made['link']}/{$made['id']}/form", ['allergies' => 'Nuts'])->assertOk()->assertJsonPath('visit.health.allergies', 'Nuts');
    $call('PUT', "/me/visits/{$made['link']}/{$made['id']}", ['staff' => $this->doctor, 'day' => '2027-01-08', 'time' => '09:00'])->assertOk()->assertJsonPath('visit.day', '2027-01-08');
    $call('POST', "/me/visits/{$made['link']}/{$made['id']}/cancel")->assertOk()->assertJsonPath('visit.state', 'cancelled');
    $call('GET', '/me/visits')->assertJsonCount(0, 'next')->assertJsonCount(1, 'before');
});

it('puts visits and own words into the download', function (): void {
    ($this->book)();
    $v = ($this->mine)()['next'][0];
    at($this, MOTHER)->put("/me/visits/{$v['link']}/{$v['id']}/form", ['allergies' => 'Penicillin']);
    at($this, MOTHER)->withSession(['signed_in_at' => now()->getTimestamp()])->get('/me/privacy/my-data.json')->assertOk()->assertSee('Penicillin')->assertSee('Sunrise Medical Centre');
});
