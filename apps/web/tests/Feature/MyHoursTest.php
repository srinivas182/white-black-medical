<?php

declare(strict_types=1);

use App\Booking\BookingSettings;
use App\Calls\Call;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Diary\DaysAway;
use App\Diary\OnlineDoctor;
use App\Diary\OnlineHours;
use App\Diary\OnlineTimes;
use App\Diary\Visit;
use App\Diary\WorkHours;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Prices\Service;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Support\Facades\DB;

const NIGHT_DOCTOR = '0821212121';
const HOME_PATIENT = '0834343434';
const OTHER_PATIENT = '0835353535';
const MOVING_HOUSE = ['sex' => 'female', 'id_kind' => 'none', 'payer' => 'cash', 'messages' => 'yes'];

beforeEach(function (): void {
    // A Tuesday.
    $this->travelTo(new DateTimeImmutable('2027-02-09 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => NIGHT_DOCTOR, 'name' => 'Sunrise']);
    $this->centre = Centre::query()->sole();
    $this->inside = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $this->turnOn = fn () => Update::query()->updateOrCreate(['key' => 'my-hours'], ['state' => 'running', 'percent' => 0, 'first' => [$this->centre->id], 'started_at' => now(), 'step_at' => now()]);
    ($this->turnOn)();
    [$this->doctor, $this->video] = ($this->inside)(function (): array {
        $doctor = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner());
        $video = Service::query()->where('kind', 'video')->sole();
        $video->update(['online' => true]);
        BookingSettings::current()->fill(['people' => [$doctor->id], 'open' => true, 'lead_hours' => 0, 'phone' => '0115550000'])->save();
        // No visit of the demo is in the way.
        Visit::query()->update(['state' => 'cancelled']);

        return [$doctor, $video];
    });
    DB::table('booking_places')->update(['open' => true]);
    $this->as = fn (string $phone = NIGHT_DOCTOR) => at($this, $phone, $this->centre);
    ($this->as)()->withSession(['centre_is_new' => true])->get('/centre')->assertOk();
    $this->props = fn ($r): array => $r->assertOk()->viewData('page')['props'];
    $this->save = fn (array $hours, bool $too = true) => ($this->as)()->put('/centre/hours', ['usual_too' => $too, 'hours' => $hours]);
    $this->patient = function (string $phone = HOME_PATIENT, string $name = 'Nomsa'): string {
        $account = Account::forPhone(Phone::from($phone));
        $person = $account->people()->first() ?? $account->people()->create(['first_name' => $name, 'last_name' => 'Dube', 'birth_date' => '1990-05-05', 'relation' => 'self']);
        at($this, $phone);

        return $person->id;
    };
    $this->form = function (string $day = '2027-02-09', ?string $service = null): array {
        ($this->patient)();

        return ($this->props)($this->get("/me/book/{$this->centre->id}?service=".($service ?? $this->video->id)."&day={$day}"));
    };
    $this->times = fn (string $day, ?string $service = null): array => array_column(($this->form)($day, $service)['times'][$day] ?? [], 'time');
    $this->now = fn (int $minutes = 60) => ($this->as)()->post('/centre/hours/now', ['minutes' => $minutes, 'service' => $this->video->id]);
    $this->goIn = function (string $phone = HOME_PATIENT, string $name = 'Nomsa') {
        $who = ($this->patient)($phone, $name);

        return $this->post("/me/book/{$this->centre->id}", ['key' => (string) str()->uuid(), 'who' => $who, 'service' => $this->video->id, 'staff' => $this->doctor->id, 'now' => true, 'reason' => 'Fever', ...MOVING_HOUSE]);
    };
});

it('opens the evening only for online visits', function (): void {
    expect(($this->times)('2027-02-10'))->toContain('16:45')->not->toContain('19:00');
    ($this->save)([['weekday' => 3, 'starts' => '18:30', 'ends' => '19:30'], ['weekday' => 3, 'starts' => '19:00', 'ends' => '20:00']])->assertSessionHas('message.kind', 'done');
    // Two lines that touch are one, so no time stands there twice.
    expect(($this->inside)(fn (): array => OnlineHours::query()->get()->map(fn (OnlineHours $h): string => "{$h->starts} {$h->ends}")->all()))->toBe(['18:30:00 20:00:00']);
    $times = ($this->times)('2027-02-10');
    expect($times)->toContain('09:00', '18:30', '19:45')->and($times)->toBe(array_values(array_unique($times)));
    // Nobody can come into the building in the evening.
    $visit = ($this->inside)(function (): string {
        $s = Service::query()->where('name', 'Doctor visit')->sole();
        $s->update(['online' => true]);

        return $s->id;
    });
    expect(($this->times)('2027-02-10', $visit))->toContain('09:00')->not->toContain('18:30');
});

it('can keep the normal hours free of online visits, and respects days away', function (): void {
    ($this->save)([], false)->assertSessionHas('message.kind', 'stopped');
    ($this->save)([['weekday' => 3, 'starts' => '19:00', 'ends' => '18:00']])->assertSessionHas('message.kind', 'stopped');
    ($this->save)([['weekday' => 9, 'starts' => '18:00', 'ends' => '19:00']])->assertSessionHasErrors();
    ($this->save)([['weekday' => 3, 'starts' => '18:00', 'ends' => '18:30']], false);
    expect(($this->times)('2027-02-10'))->toBe(['18:00', '18:15'])->and(($this->times)('2027-02-11'))->toBe([]);
    ($this->inside)(fn () => DaysAway::create(['staff_member_id' => $this->doctor->id, 'first_day' => '2027-02-10', 'last_day' => '2027-02-10']));
    expect(($this->times)('2027-02-10'))->toBe([]);
});

it('goes back to the normal hours when the update is taken back, and forgets nothing', function (): void {
    ($this->save)([['weekday' => 3, 'starts' => '18:00', 'ends' => '18:30']], false);
    ($this->now)();
    Update::query()->update(['state' => 'back']);
    ($this->as)()->get('/centre/hours')->assertNotFound();
    ($this->as)()->post('/centre/hours/now', ['minutes' => 60, 'service' => $this->video->id])->assertNotFound();
    expect(($this->times)('2027-02-10'))->toContain('09:00')->not->toContain('18:00')->and(($this->form)()['now'])->toBe([]);
    expect(($this->props)(($this->as)()->get('/centre/online'))['now'])->toBeNull();
    ($this->turnOn)();
    expect(($this->times)('2027-02-10'))->toBe(['18:00', '18:15']);
});

it('shows a doctor who is available now, with the price, and lets one patient in', function (): void {
    expect(($this->form)()['now'])->toBe([]);
    ($this->now)()->assertSessionHas('message.title', 'You are available now');
    $form = ($this->form)();
    expect($form['now'])->toHaveCount(1)->and($form['now'][0])->toMatchArray(['id' => $this->doctor->id, 'price' => 42_000]);
    expect(($this->props)($this->get('/me/book?find=Sunrise'))['places'][0]['now'])->toBeTrue();
    ($this->goIn)()->assertRedirectContains('/online');
    $visit = ($this->inside)(fn (): Visit => Visit::query()->where('at_once', true)->sole());
    expect($visit->starts_at->getTimestamp())->toBe(now()->startOfMinute()->getTimestamp())->and(($this->inside)(fn (): int => CentreMessage::query()->where('template', 'online_now')->count()))->toBe(1);
    // One at a time: the second one is asked to choose a time.
    expect(($this->form)()['now'])->toBe([])->and(($this->props)($this->get('/me/book?find=Sunrise'))['places'][0]['now'])->toBeFalse();
    ($this->goIn)(OTHER_PATIENT, 'Lindiwe')->assertSessionHas('message.kind', 'stopped');
    expect(($this->inside)(fn (): int => Visit::query()->where('at_once', true)->count()))->toBe(1);
});

it('is over when the time is over, when nobody works on the screen, and before the next visit', function (): void {
    ($this->now)(30);
    $this->travel(11)->minutes();
    // Silent for eleven minutes: not shown, and coming back does not turn it on again by itself.
    expect(($this->form)()['now'])->toBe([]);
    ($this->as)()->get('/centre/online');
    expect(($this->form)()['now'])->toBe([])->and(($this->props)(($this->as)()->get('/centre/online'))['now']['silent'])->toBeTrue();
    ($this->now)(30);

    foreach (range(1, 5) as $i) {
        $this->travel(5)->minutes();
        ($this->as)()->get('/centre/online')->assertOk();
        expect(($this->form)()['now'])->toHaveCount(1);
    }

    $this->travel(6)->minutes();
    ($this->as)()->get('/centre/online');
    expect(($this->form)()['now'])->toBe([])->and(($this->props)(($this->as)()->get('/centre/online'))['now'])->toBeNull();
    // Somebody is booked in ten minutes, and an online visit takes fifteen.
    ($this->now)();
    ($this->inside)(fn () => Visit::query()->firstOrFail()->update(['state' => 'booked', 'staff_member_id' => $this->doctor->id, 'starts_at' => now()->addMinutes(10), 'ends_at' => now()->addMinutes(25)]));
    expect(($this->form)()['now'])->toBe([]);
    ($this->goIn)()->assertSessionHas('message.kind', 'stopped');
});

it('is not shown while the diary is still taken by a visit that was finished early', function (): void {
    ($this->now)();
    // The database allows one visit at a time, so "free now" would be a promise that nobody can keep.
    ($this->inside)(fn () => Visit::query()->firstOrFail()->update(['state' => 'done', 'walk_in' => false, 'staff_member_id' => $this->doctor->id, 'starts_at' => now()->subMinutes(5), 'ends_at' => now()->addMinutes(3)]));
    expect(($this->form)()['now'])->toBe([]);
    $this->travel(4)->minutes();
    ($this->as)()->get('/centre/online');
    expect(($this->form)()['now'])->toHaveCount(1);
    ($this->goIn)()->assertSessionHas('message.kind', 'done');
});

it('does not leave a patient waiting for a doctor who does not come', function (): void {
    ($this->now)(240);
    ($this->goIn)();
    $this->travel(14)->minutes();
    $this->artisan('online:remind');
    expect(($this->inside)(fn (): string => Visit::query()->where('at_once', true)->sole()->state->value))->toBe('booked');
    $this->travel(2)->minutes();
    $this->artisan('online:remind');
    $this->artisan('online:remind');
    expect(($this->inside)(fn (): string => Visit::query()->where('at_once', true)->sole()->state->value))->toBe('cancelled')
        ->and(($this->inside)(fn (): int => CentreMessage::query()->where('template', 'now_missed')->count()))->toBe(1)
        ->and(($this->inside)(fn () => OnlineDoctor::query()->sole()->now_until))->toBeNull();
});

it('needs a price, and turns off by hand', function (): void {
    ($this->inside)(fn () => DB::table('service_prices')->where('service_id', $this->video->id)->update(['starts_on' => '2028-01-01']));
    ($this->now)()->assertSessionHas('message.kind', 'stopped');
    ($this->inside)(fn () => DB::table('service_prices')->where('service_id', $this->video->id)->update(['starts_on' => '2027-01-01']));
    ($this->now)(45)->assertSessionHasErrors('minutes');
    ($this->now)();
    ($this->now)(0)->assertSessionHas('message.title', 'You are not available now');
    expect(($this->form)()['now'])->toBe([]);
});

it('offers only the ways that the service has', function (): void {
    ($this->as)()->put("/centre/hours/ways/{$this->video->id}", ['ways' => []])->assertSessionHas('message.kind', 'stopped');
    ($this->as)()->put("/centre/hours/ways/{$this->video->id}", ['ways' => ['chat']])->assertSessionHas('message.kind', 'done');
    ($this->now)();
    $room = parse_url((string) ($this->goIn)()->headers->get('Location'), PHP_URL_PATH);
    ($this->patient)();
    expect(($this->props)($this->get($room))['room']['ways'])->toBe(['chat']);
    $yes = fn (string $want): array => ['agree' => true, 'version' => 1, 'want' => $want, 'place' => '12 Vilakazi Street, Soweto', 'reach' => ''];
    $this->postJson("{$room}/agree", $yes('video'))->assertStatus(409);
    $this->postJson("{$room}/agree", $yes('chat'))->assertOk();
    expect(($this->inside)(fn (): string => (string) Call::query()->sole()->want))->toBe('chat');
});

it('is for people who give care, each for themselves', function (): void {
    $page = ($this->props)(($this->as)()->get('/centre/hours'));
    expect($page['services'][0])->toMatchArray(['name' => 'Video visit', 'price' => 42_000, 'ways' => ['video', 'voice', 'chat']])->and($page['numbers']['free'])->toBeGreaterThan(0);
    $desk = ($this->inside)(fn (): string => StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => in_array('receptionist', $m->roles, true))->phone);
    ($this->as)($desk)->withSession(['centre_is_new' => true])->get('/centre/hours')->assertForbidden();
    ($this->as)($desk)->post('/centre/hours/now', ['minutes' => 60, 'service' => $this->video->id])->assertForbidden();
});

it('works in both apps', function (): void {
    $token = function (string $phone): string {
        $t = Account::forPhone(Phone::from($phone))->createToken('phone');
        $t->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();

        return $t->plainTextToken;
    };
    $this->withToken($token(NIGHT_DOCTOR))->postJson("/api/v1/centres/{$this->centre->id}/online/now", ['minutes' => 60, 'service' => $this->video->id])->assertOk()->assertJsonPath('now.silent', false);
    $who = ($this->patient)();
    $this->withToken($token(HOME_PATIENT))->getJson("/api/v1/me/book/{$this->centre->id}")->assertOk()->assertJsonPath('now.0.price', 42_000);
    app()->forgetScopedInstances();
    $this->postJson("/api/v1/me/book/{$this->centre->id}", ['key' => (string) str()->uuid(), 'who' => $who, 'service' => $this->video->id, 'staff' => $this->doctor->id, 'now' => true, ...MOVING_HOUSE])->assertCreated();
});

it('puts stretches together', function (array $in, array $out): void {
    expect(OnlineTimes::merge($in))->toBe($out);
})->with([
    [[], []], [[['18:00', '19:00'], ['08:00', '12:00']], [['08:00', '12:00'], ['18:00', '19:00']]], [[['08:00', '12:00'], ['12:00', '13:00']], [['08:00', '13:00']]], [[['08:00', '17:00'], ['09:00', '10:00']], [['08:00', '17:00']]],
]);

it('leaves the working hours alone', function (): void {
    $before = ($this->inside)(fn (): int => WorkHours::query()->count());
    ($this->save)([['weekday' => 3, 'starts' => '18:00', 'ends' => '19:00']], false);
    expect(($this->inside)(fn (): int => WorkHours::query()->count()))->toBe($before);
});
