<?php

declare(strict_types=1);

use App\Apps\AppRules;
use App\Booking\BookingWatch;
use App\Centres\Centre;
use App\Centres\OpenCentre;
use App\Centres\StaffMember;
use App\Diary\Visit;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Launch\LaunchRules;
use App\Messages\CentreMessage;
use App\Prices\Service;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const L_BOSS = '0820000001';
const L_SECOND = '0820000002';
const L_HELPER = '0820000003';
const L_OWNER = '0821433001';
const L_MOTHER = '0834455001';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-01-05 07:30', new DateTimeZone('Africa/Johannesburg')));
    hqMember();
    hqMember('hq-super-admin', L_SECOND);
    hqMember('hq-support', L_HELPER);
    // Three short lists. The real one can not be finished before there is a hosting account.
    $this->file = tempnam(sys_get_temp_dir(), 'launch');
    $book = json_decode((string) file_get_contents(base_path('../../packages/domain/launch.json')), true);
    $book['checks'] = array_values(array_filter($book['checks'], fn (array $c): bool => in_array($c['key'], ['lawyer', 'breach', 'cash', 'quiet', 'days', 'phones'], true)));
    file_put_contents($this->file, json_encode($book));
    app()->instance(LaunchRules::class, new LaunchRules($this->file));
    $this->tick = fn (string $key) => at($this, L_BOSS)->post("/hq/launch/checks/{$key}", ['done' => true, 'note' => 'Ms Botha, today'])->assertSessionHas('message.kind', 'done');
    $this->yes = fn (string $door, string $phone) => at($this, $phone)->post("/hq/launch/{$door}/yes", ['sure' => true]);
    $this->door = fn (int $i): array => at($this, L_BOSS)->get('/hq/launch')->viewData('page')['props']['page']['doors'][$i];
    $this->first = fn (): array => at($this, L_BOSS)->get('/hq/launch')->viewData('page')['props']['page']['first'];
    $this->open = fn (string $name, string $phone): Centre => app(OpenCentre::class)->open($name, 'centre', Phone::from($phone), 'Sipho Dlamini', HqMember::query()->firstOrFail());
});

afterEach(fn () => unlink($this->file));

it('opens a door only with a true list and two different people', function (): void {
    ($this->yes)('pilot', L_BOSS)->assertSessionHas('message.kind', 'stopped');
    ($this->tick)('lawyer');
    at($this, L_BOSS)->post('/hq/launch/pilot/yes', [])->assertSessionHasErrors('sure');
    ($this->yes)('pilot', L_BOSS)->assertSessionHas('message.title', 'Your yes is written down');
    ($this->yes)('pilot', L_BOSS)->assertSessionHas('message.kind', 'stopped');
    expect(($this->door)(0))->toMatchArray(['open' => false, 'mine' => true, 'done' => 2, 'of' => 2]);
    ($this->yes)('web', L_SECOND)->assertSessionHas('message.kind', 'stopped');
    ($this->yes)('pilot', L_HELPER)->assertForbidden();
    ($this->yes)('pilot', L_SECOND)->assertSessionHas('message.title', 'The door is open');
    expect(($this->door)(0))->toMatchArray(['open' => true, 'fell' => []]);
    // Something on the list is taken back: the door stays open, and the page says so.
    at($this, L_BOSS)->post('/hq/launch/checks/lawyer', ['done' => false])->assertSessionHas('message.kind', 'done');
    expect(($this->door)(0)['fell'])->toBe(['Health lawyer checked the consent words']);
});

it('lets one person stop, and then asks two people again', function (): void {
    at($this, L_BOSS)->post('/hq/launch/pilot/stop', ['why' => 'Nothing to stop'])->assertSessionHas('message.kind', 'stopped');
    ($this->tick)('lawyer');
    ($this->yes)('pilot', L_BOSS);
    ($this->yes)('pilot', L_SECOND);
    at($this, L_HELPER)->post('/hq/launch/pilot/stop', ['why' => 'I want to'])->assertForbidden();
    at($this, L_SECOND)->post('/hq/launch/pilot/stop', ['why' => ''])->assertSessionHasErrors('why');
    at($this, L_SECOND)->post('/hq/launch/pilot/stop', ['why' => 'SMS do not arrive'])->assertSessionHas('message.title', 'Stopped');
    expect(($this->door)(0))->toMatchArray(['open' => false, 'yes' => []])->and(($this->door)(0)['stopped']['words'])->toBe('SMS do not arrive');
    ($this->yes)('pilot', L_BOSS);
    expect(($this->door)(0)['open'])->toBeFalse();
});

it('keeps each yes and each stop: the program cannot change them', function (): void {
    ($this->tick)('lawyer');
    ($this->yes)('pilot', L_BOSS);
    expect(fn () => DB::transaction(fn () => DB::table('launch_signs')->delete()))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('launch_signs')->update(['by' => 'Somebody'])))->toThrow(QueryException::class);
});

it('opens no centre on the live system before the doors are open', function (): void {
    config(['platform.launch_gate' => true]);
    expect(fn () => ($this->open)('Early Clinic', L_OWNER))->toThrow(Refusal::class, 'We are not live yet');
    ($this->tick)('lawyer');
    ($this->yes)('pilot', L_BOSS);
    ($this->yes)('pilot', L_SECOND);
    ($this->open)('First Clinic', L_OWNER);
    expect(fn () => ($this->open)('Second Clinic', '0821433002'))->toThrow(Refusal::class, 'Only the first centre');
    ($this->tick)('cash');
    // Three quiet days at the first centre come before.
    ($this->yes)('web', L_BOSS)->assertSessionHas('message.kind', 'stopped');
    $this->travel(3)->days();
    $this->travel(1)->minutes();
    ($this->yes)('web', L_BOSS)->assertSessionHas('message.kind', 'done');
    ($this->yes)('web', L_SECOND);
    ($this->open)('Second Clinic', '0821433002');
    // Stop the first door, and the ones after it are shut too.
    at($this, L_BOSS)->post('/hq/launch/pilot/stop', ['why' => 'A serious fault']);
    expect(fn () => ($this->open)('Third Clinic', '0821433003'))->toThrow(Refusal::class, 'We are not live yet');
});

it('shows the links to the stores only when the apps are out', function (): void {
    DB::table('app_rules')->update(['ios_link' => 'https://apps.apple.com/za/app/x', 'android_link' => 'https://play.google.com/store/apps/details?id=x']);
    $page = fn () => $this->get('/get-the-app')->assertOk()->viewData('page')['props']['apps'];
    expect($page())->toBeNull()->and(app(AppRules::class)->areLinked(['patient', 'care']))->toBeTrue();
    foreach (['lawyer' => 'pilot', 'cash' => 'web'] as $key => $door) {
        ($this->tick)($key);
        $door === 'web' && $this->travel(4)->days();
        ($this->yes)($door, L_BOSS);
        ($this->yes)($door, L_SECOND);
    }
    ($this->tick)('phones');
    ($this->yes)('apps', L_BOSS)->assertSessionHas('message.kind', 'stopped');
    // Some quiet days after the website.
    $this->travel(3)->days();
    $this->travel(1)->minutes();
    ($this->yes)('apps', L_BOSS)->assertSessionHas('message.kind', 'done');
    ($this->yes)('apps', L_SECOND)->assertSessionHas('message.kind', 'done');
    expect($page()['patient']['android'])->toContain('play.google.com');
});

it('shows the page only to people of HQ who open centres', function (): void {
    hqMember('hq-finance', '0820000004');
    at($this, '0820000004')->get('/hq/launch')->assertForbidden();
    at($this, L_BOSS)->post('/hq/launch/checks/breach', ['done' => true, 'note' => 'I say so'])->assertNotFound();
    at($this, L_BOSS)->post('/hq/launch/moon/yes', ['sure' => true])->assertNotFound();
});

describe('first bookings', function (): void {
    beforeEach(function (): void {
        $this->artisan('demo:centre', ['phone' => L_OWNER]);
        $this->centre = Centre::query()->where('name', 'Sunrise Medical Centre')->sole();
        $this->in = function (Closure $work): mixed {
            app()->forgetScopedInstances();

            return app(CentreContext::class)->run($this->centre->id, $work);
        };
        [$this->service, $this->doctor] = ($this->in)(fn (): array => [Service::query()->where('name', 'Doctor visit')->sole()->id, StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->roles === ['doctor-and-solo-gp'])->id]);
        $this->me = Account::forPhone(Phone::from(L_MOTHER))->people()->create(['first_name' => 'Lindiwe', 'last_name' => 'Zulu', 'birth_date' => '1990-05-01', 'relation' => 'self'])->id;
        $this->book = fn (array $change = []) => at($this, L_MOTHER)->post("/me/book/{$this->centre->id}", ['key' => (string) Str::uuid(), 'who' => $this->me, 'service' => $this->service, 'staff' => $this->doctor, 'day' => '2027-01-07', 'time' => '10:00', 'reason' => 'Cough', 'sex' => 'female', 'id_kind' => 'none', 'payer' => 'cash', ...$change]);
        $this->n = fn (string $step): int => (int) DB::table('booking_counts')->where(['for_centre_id' => $this->centre->id, 'step' => $step])->sum('n');
    });

    it('counts one person once a day for each step, and never who', function (): void {
        foreach ([1, 2] as $_) {
            at($this, L_MOTHER)->get("/me/book/{$this->centre->id}")->assertOk();
            at($this, L_MOTHER)->get("/me/book/{$this->centre->id}?service={$this->service}")->assertOk();
        }
        expect(($this->n)('opened'))->toBe(1)->and(($this->n)('times') + ($this->n)('none'))->toBe(1);
        $this->travel(1)->days();
        at($this, L_MOTHER)->get("/me/book/{$this->centre->id}")->assertOk();
        expect(($this->n)('opened'))->toBe(2)
            ->and(DB::getSchemaBuilder()->getColumnListing('booking_counts'))->toBe(['for_centre_id', 'day', 'step', 'n']);
    });

    it('counts a booking once, a refusal and a fault each as what it is', function (): void {
        $key = (string) Str::uuid();
        ($this->book)(['key' => $key])->assertSessionHas('message.kind', 'done');
        ($this->book)(['key' => $key]);
        expect(($this->n)('booked'))->toBe(1);
        ($this->book)(['time' => '03:00']);
        expect(($this->n)('refused'))->toBe(1)->and(($this->n)('failed'))->toBe(0);
        // Something of ours breaks in the middle of a booking.
        Visit::creating(fn () => throw new LogicException('Broken'));
        ($this->book)(['time' => '11:00', 'day' => '2027-01-08']);
        Visit::flushEventListeners();
        expect(($this->n)('failed') + ($this->n)('refused'))->toBe(2);
    });

    it('sees each hour who came, who missed it and what did not arrive', function (): void {
        ($this->book)()->assertSessionHas('message.kind', 'done');
        ($this->in)(function (): void {
            Visit::query()->whereNotNull('link_id')->update(['state' => 'missed']);
            CentreMessage::query()->firstOrFail()->forceFill(['state' => 'failed'])->save();
        });
        $this->travelTo(new DateTimeImmutable('2027-01-08 07:30', new DateTimeZone('Africa/Johannesburg')));
        $this->artisan('starts:watch')->assertSuccessful();
        $this->artisan('starts:watch')->assertSuccessful();
        expect(($this->n)('missed'))->toBe(1)->and(($this->n)('unsent'))->toBe(1);
        ($this->in)(fn () => Visit::query()->whereNotNull('link_id')->update(['state' => 'done']));
        $this->artisan('starts:watch');
        expect(($this->n)('missed'))->toBe(0)->and(($this->n)('came'))->toBe(1);
    });

    it('says which centre needs a call, and why', function (): void {
        $row = fn (): array => ($this->first)()['rows'][0];
        expect($row()['troubles'])->toBe([]);
        $this->travel(4)->days();
        expect($row()['troubles'])->toBe(['quiet']);
        $watch = app(BookingWatch::class);
        foreach (range(1, 4) as $_) {
            $watch->count($this->centre, 'opened');
            $watch->count($this->centre, 'none');
        }
        expect($row()['troubles'])->toBe(['none', 'quiet']);
        $watch->count($this->centre, 'failed');
        expect($row()['troubles'][0])->toBe('failed')->and(at($this, L_BOSS)->get('/hq')->viewData('page')['props']['openLaunch'])->toBe(1);
        DB::table('booking_places')->update(['open' => false]);
        expect($row()['troubles'])->toBe(['failed', 'closed']);
        // After half a year it is no new centre any more.
        $this->travel(200)->days();
        expect(($this->first)()['numbers']['centres'])->toBe(0);
    });

    it('fills the page on a test system only', function (): void {
        $this->artisan('demo:launch', ['phone' => L_OWNER, '--trouble' => true, '--open' => true])->assertSuccessful();
        expect(($this->first)()['numbers']['troubles'])->toBe(1)->and(($this->door)(0)['open'])->toBeTrue();
        config(['platform.demo' => false]);
        $this->artisan('demo:launch', ['phone' => L_OWNER])->assertFailed();
    });
});
