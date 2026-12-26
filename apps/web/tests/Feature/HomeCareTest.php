<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\HomeCare\HomeCare;
use App\HomeCare\HomeHelp;
use App\HomeCare\HomeTick;
use App\Http\Middleware\KnowThePerson;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\HqMessage;
use App\Privacy\AccountEvents;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const HOME_PATIENT = '0721252001';
const HOME_HELPER = '0721252002';
const HOME_STRANGER = '0721252003';

beforeEach(function (): void {
    // A Monday.
    $this->travelTo(new DateTimeImmutable('2027-06-07 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', '0821252009');
    $this->turn = function (string $state): void {
        Update::query()->updateOrCreate(['key' => 'home-care'], ['state' => $state, 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        app()->forgetScopedInstances();
    };
    ($this->turn)('done');
    $this->patient = Account::forPhone(Phone::from(HOME_PATIENT));
    $this->me = $this->patient->people()->create(['first_name' => 'Gogo', 'last_name' => 'Dube', 'birth_date' => '1950-01-01', 'relation' => 'self']);
    $this->mother = $this->patient->people()->create(['first_name' => 'Thoko', 'last_name' => 'Dube', 'birth_date' => '1930-01-01', 'relation' => 'parent']);
    CareLink::create(['person_id' => $this->me->id, 'for_centre_id' => $this->centre->id, 'patient_id' => (string) Str::uuid(), 'checked_at' => now()]);
    $this->as = function (string $phone) {
        $account = Account::forPhone(Phone::from($phone));

        return at($this, $phone)->withSession([KnowThePerson::OPEN => $account->id]);
    };
    $this->page = fn (string $phone): array => ($this->as)($phone)->get('/me/home')->assertOk()->viewData('page')['props']['home'];
    $this->list = [['what' => 'White tablet, one', 'medicine' => true, 'times' => ['morning', 'evening']], ['what' => 'Walk to the gate', 'times' => ['noon'], 'days' => [1, 3]]];
    $this->give = fn (array $more = []) => ($this->as)(HOME_PATIENT)->post('/me/home', [...['person' => $this->me->id, 'name' => 'Nomsa', 'phone' => HOME_HELPER, 'call_name' => 'Daughter Zanele', 'call_phone' => '0721252004', 'until' => '2027-07-07', 'tasks' => $this->list], ...$more]);
    $this->help = fn (): HomeHelp => HomeHelp::query()->sole();
    $this->tick = fn (array $more = [], string $phone = HOME_HELPER) => ($this->as)($phone)->post('/me/home/'.($this->help)()->id.'/ticks', [...['task' => ($this->help)()->tasks()->get()->firstOrFail(fn ($t): bool => $t->medicine)->id, 'day' => '2027-06-07', 'time' => 'morning', 'state' => 'done', 'key' => (string) Str::uuid(), 'at' => now()->toIso8601String()], ...$more]);
});

it('gives a list, and shows it only after a yes', function (): void {
    ($this->give)()->assertSessionHas('message.kind', 'done');
    $asked = ($this->page)(HOME_HELPER)['helping'];
    expect($asked)->toHaveCount(1)->and($asked[0])->toMatchArray(['person' => 'Gogo', 'state' => 'asked', 'tasks' => []])->and(($this->page)(HOME_STRANGER)['helping'])->toBe([]);
    expect(json_encode(HqMessage::query()->where('template', 'home_help')->sole()->values))->toContain('Gogo')->not->toContain('tablet')->not->toContain('Dube');
    ($this->tick)()->assertNotFound();
    ($this->as)(HOME_STRANGER)->post('/me/home/'.($this->help)()->id.'/yes')->assertNotFound();
    ($this->as)(HOME_HELPER)->post('/me/home/'.($this->help)()->id.'/yes')->assertSessionHas('message.kind', 'done');
    $list = ($this->page)(HOME_HELPER)['helping'][0];
    // Monday: two times the tablet and the walk, in the order of the day.
    expect(array_column($list['days'][0]['rows'], 'time'))->toBe(['morning', 'noon', 'evening'])->and($list['call'])->toMatchArray(['name' => 'Daughter Zanele'])->and(array_key_exists('phone', $list))->toBeFalse();
    ($this->tick)(['note' => 'With porridge'])->assertRedirect();
    $seen = ($this->page)(HOME_PATIENT)['given'][0];
    expect($seen['days'][0]['rows'][0])->toMatchArray(['state' => 'done', 'note' => 'With porridge', 'at' => '10:00'])->and($seen['looked'])->toBe('2027-06-07');
    expect(array_column(app(AccountEvents::class)->latest($this->patient, 5), 'text'))->toContain('Nomsa looked at the list');
    // Words of the patient stand locked in the database.
    expect(json_encode([DB::table('home_tasks')->get(), DB::table('home_helps')->get(), DB::table('home_ticks')->get()]))->not->toContain('tablet')->not->toContain('Nomsa')->not->toContain('porridge');
});

it('ends at once, by itself, and by either side', function (): void {
    ($this->give)();
    ($this->as)(HOME_HELPER)->post('/me/home/'.($this->help)()->id.'/yes');
    $before = now()->toIso8601String();
    $this->travel(5)->minutes();
    ($this->as)(HOME_PATIENT)->post('/me/home/'.($this->help)()->id.'/stop')->assertSessionHas('message.kind', 'done');
    expect(($this->page)(HOME_HELPER)['helping'])->toBe([]);
    ($this->tick)()->assertSessionHas('message.kind', 'stopped');
    // What was done before the stop, and comes later from a phone without internet, still counts.
    ($this->tick)(['at' => $before])->assertSessionMissing('message.kind');
    expect(HomeTick::query()->count())->toBe(1);
    HomeHelp::query()->delete();
    ($this->give)(['until' => '2027-06-08']);
    ($this->as)(HOME_HELPER)->post('/me/home/'.($this->help)()->id.'/yes');
    $this->travel(2)->days();
    expect(($this->page)(HOME_HELPER)['helping'])->toBe([])->and(($this->page)(HOME_PATIENT)['given'][0]['state'])->toBe('ended');
});

it('counts a step once, however often the phone sends it', function (): void {
    ($this->give)();
    ($this->as)(HOME_HELPER)->post('/me/home/'.($this->help)()->id.'/yes');
    $key = (string) Str::uuid();
    ($this->tick)(['key' => $key]);
    ($this->tick)(['key' => $key]);
    expect(HomeTick::query()->count())->toBe(1);
    // A wrong tap: the newest line counts, the old one stays.
    ($this->tick)(['state' => 'not', 'note' => 'She sleeps']);
    expect(($this->page)(HOME_PATIENT)['given'][0]['days'][0]['rows'][0])->toMatchArray(['state' => 'not', 'note' => 'She sleeps'])->and(HomeTick::query()->count())->toBe(2);
    ($this->tick)(['day' => '2027-06-08'])->assertSessionHas('message.kind', 'stopped');
    ($this->tick)(['time' => 'noon'])->assertSessionHas('message.kind', 'stopped');
    $this->travel(4)->days();
    ($this->tick)()->assertSessionHas('message.kind', 'stopped');
});

it('keeps the ticks when the list changes', function (): void {
    ($this->give)();
    $id = ($this->help)()->id;
    ($this->as)(HOME_HELPER)->post("/me/home/{$id}/yes");
    ($this->tick)();
    $this->travel(1)->days();
    ($this->as)(HOME_PATIENT)->put("/me/home/{$id}", ['until' => '2027-08-01', 'tasks' => [['what' => 'White tablet, two', 'medicine' => true, 'times' => ['morning']]]])->assertSessionHas('message.kind', 'done');
    $days = ($this->page)(HOME_PATIENT)['given'][0]['days'];
    expect(array_column($days[0]['rows'], 'what'))->toBe(['White tablet, two'])->and($days[1]['rows'][0])->toMatchArray(['what' => 'White tablet, one', 'state' => 'done']);
    ($this->as)(HOME_STRANGER)->put("/me/home/{$id}", ['until' => '2027-08-01', 'tasks' => $this->list])->assertNotFound();
    ($this->as)(HOME_HELPER)->put("/me/home/{$id}", ['until' => '2027-08-01', 'tasks' => $this->list])->assertNotFound();
});

it('asks another adult first, and has limits', function (): void {
    ($this->give)(['person' => $this->mother->id])->assertSessionHas('message.kind', 'stopped');
    ($this->give)(['person' => $this->mother->id, 'asked' => true])->assertSessionHas('message.kind', 'done');
    ($this->give)(['phone' => HOME_PATIENT])->assertSessionHas('message.kind', 'stopped');
    ($this->give)(['until' => '2028-01-01'])->assertSessionHas('message.kind', 'stopped');
    ($this->give)(['tasks' => []])->assertSessionHasErrors('tasks');
    ($this->give)(['tasks' => [['what' => 'Walk', 'times' => []]]])->assertSessionHasErrors('tasks.0.times');
    ($this->turn)('back');
    ($this->give)()->assertSessionHas('message.kind', 'stopped');
    // Somebody relies on this list, so it goes on.
    ($this->as)(HOME_HELPER)->post('/me/home/'.($this->help)()->id.'/yes')->assertSessionHas('message.kind', 'done');
});

it('ends when the phone number goes to somebody else', function (): void {
    ($this->give)();
    ($this->as)(HOME_HELPER)->post('/me/home/'.($this->help)()->id.'/yes');
    app(HomeCare::class)->stopAll(Account::forPhone(Phone::from(HOME_HELPER)));
    expect(($this->page)(HOME_HELPER)['helping'])->toBe([]);
});

it('works the same in the app', function (): void {
    ($this->give)();
    $token = Account::forPhone(Phone::from(HOME_HELPER))->createToken('phone');
    $token->accessToken->forceFill(['door_open' => true])->save();
    app('auth')->forgetGuards();
    $id = ($this->help)()->id;
    $this->withToken($token->plainTextToken)->postJson("/api/v1/me/home/{$id}/yes")->assertOk()->assertJsonPath('home.helping.0.state', 'on');
    $task = ($this->help)()->tasks()->firstOrFail();
    $this->withToken($token->plainTextToken)->postJson("/api/v1/me/home/{$id}/ticks", ['task' => $task->id, 'day' => '2027-06-07', 'time' => $task->times[0], 'state' => 'done', 'key' => (string) Str::uuid(), 'at' => now()->toIso8601String()])->assertOk()->assertJsonPath('home.helping.0.days.0.rows.0.state', 'done');
    $this->withToken($token->plainTextToken)->getJson('/api/v1/me/care')->assertOk()->assertJsonPath('plans', []);
});

it('never lets a tick be changed', function (): void {
    ($this->give)();
    ($this->as)(HOME_HELPER)->post('/me/home/'.($this->help)()->id.'/yes');
    ($this->tick)();
    DB::table('home_ticks')->update(['state' => 'not']);
})->throws(QueryException::class);
