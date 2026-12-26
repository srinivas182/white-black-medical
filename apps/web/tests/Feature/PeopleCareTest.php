<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Births\Birth;
use App\Births\BirthBaby;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Connections\CentreConnection;
use App\Counsel\CounselNote;
use App\Counsel\CounselRoom;
use App\Counsel\CounselSafety;
use App\Counsel\ExtraLock;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Programmes\CarePlan;
use App\Rounds\Round;
use App\Rounds\RoundLine;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

const PC_OWNER = '0821321001';
const PC_COUNSEL = '0821321002';
const PC_DOCTOR = '0821321003';
const PC_MIDWIFE = '0821321004';
const PC_WALKER = '0821321005';
const PC_DESK = '0821321006';
const PC_COUNSEL2 = '0821321007';
const PC_OTHER = '0821321008';

beforeEach(function (): void {
    // A Monday.
    $this->travelTo(new DateTimeImmutable('2027-07-05 10:00', new DateTimeZone('Africa/Johannesburg')));
    config(['queue.default' => 'sync']);
    $this->centre = openCentre('Sunrise', PC_OWNER);
    $this->turn = function (array $keys = ['counsel', 'births', 'rounds', 'programmes']): void {
        Update::query()->delete();
        array_map(fn (string $k) => Update::query()->create(['key' => $k, 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]), $keys);
        app()->forgetScopedInstances();
    };
    ($this->turn)();
    $this->in = function (Closure $work, ?Centre $c = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($c ?? $this->centre)->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->oldest()->firstOrFail();
        CentreConnection::create(['kind' => 'sms', 'service' => 'test', 'keys' => ['word' => 'yes'], 'test_ok' => true, 'tested_at' => now()]);

        foreach ([[PC_COUNSEL, 'counsellor-psychologist-or-social-worker'], [PC_COUNSEL2, 'counsellor-psychologist-or-social-worker'], [PC_DOCTOR, 'doctor-and-solo-gp'], [PC_MIDWIFE, 'midwife'], [PC_WALKER, 'community-health-worker'], [PC_DESK, 'receptionist']] as [$phone, $role]) {
            app(Team::class)->invite(Phone::from($phone), "P {$phone}", [$role], $owner);
        }

        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
        $this->ids = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [str_replace('P ', '', $m->name) => $m->id])->put(PC_OWNER, $owner->id)->all();
        $new = fn (string $first, string $born, string $sex): string => app(PatientBook::class)->register(new PatientDetails($first, 'Dube', $born, $sex, 'none', null, '+27721321099', 'cash', null, 'yes'), [], 1, $owner)->id;
        $this->zanele = $new('Zanele', '1991-04-17', 'female');
        $this->sipho = $new('Sipho', '1975-03-30', 'male');
    });
    $this->as = fn (string $phone): object => at($this, $phone, $this->centre);
    $this->props = fn (TestResponse $r): array => $r->assertOk()->viewData('page')['props'];
    $this->key = fn (): string => (string) str()->uuid();
    /** Signs in and opens the extra lock, as after the code. */
    $this->unlocked = function (string $phone): object {
        $test = ($this->as)($phone);

        return $test->withSession(['counsel_open' => ['who' => $this->ids[$phone], 'at' => now()->getTimestamp()]]);
    };
    $this->room = function (): string {
        ($this->as)(PC_COUNSEL)->post("/centre/counsel/new/{$this->zanele}", ['key' => ($this->key)(), 'by' => 'patient', 'limits' => true])->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn (): string => CounselRoom::query()->sole()->id);
    };
    $this->talk = fn (string $room, array $more = []) => ($this->unlocked)(PC_COUNSEL)->post("/centre/counsel/{$room}/talk", ['key' => ($this->key)(), 'day' => '2027-07-05', 'told' => 'SECRET-WORDS at home', ...$more]);
    /** What this person could read straight from the database. */
    $this->raw = fn (?string $phone): int => ($this->in)(fn (): int => $phone === null ? CounselNote::query()->count() : ExtraLock::inside(StaffMember::query()->findOrFail($this->ids[$phone]), fn (): int => CounselNote::query()->count()));
    $this->baby = fn (array $more = []): array => ['name' => 'Amo', 'sex' => 'female', 'weight' => '3200', 'length' => '50', 'head' => '35', 'apgar' => ['8', '9', '10'], 'words' => '', 'died' => false, ...$more];
    $this->birth = function (array $more = [], ?string $mother = null) {
        return ($this->as)(PC_MIDWIFE)->post('/centre/births/new/'.($mother ?? $this->zanele), ['key' => ($this->key)(), 'day' => '2027-07-05', 'time' => '04:20', 'place' => 'here', 'way' => 'vaginal', 'weeks' => '39', 'loss' => '', 'words' => '', 'babies' => [($this->baby)()], ...$more]);
    };
    $this->fine = fn (bool $baby = false): array => array_map(fn (): string => 'fine', json_decode((string) file_get_contents(base_path('../../packages/domain/people-care.json')), true)['births'][$baby ? 'baby' : 'mother']['items']);
    $this->plan = fn (array $more = [], ?string $who = null) => ($this->as)(PC_MIDWIFE)->post('/centre/rounds/new/'.($who ?? $this->sipho), ['key' => ($this->key)(), 'who' => $this->ids[PC_WALKER], 'day' => '2027-07-05', 'address' => '12 Vilakazi Street', 'why' => 'See how he is', 'tasks' => ['talk', 'medicine'], 'asked' => true, ...$more]);
    $this->phone = function (string $phone): string {
        $token = Account::forPhone(Phone::from($phone))->createToken('an Android phone', ['app'], now()->addDays(90));
        $token->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();

        return $token->plainTextToken;
    };
    $this->api = function (string $method, string $path, string $phone, array $data = []): TestResponse {
        $token = ($this->phone)($phone);
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();

        return test()->json($method, "/api/v1/centres/{$this->centre->id}{$path}", $data, ['Authorization' => "Bearer {$token}"]);
    };
    $this->say = fn (string $round, array $more = []): array => ['key' => ($this->key)(), 'at' => now()->toIso8601String(), 'state' => 'done', 'tasks' => ['talk' => 'done', 'medicine' => 'not'], 'words' => '', 'need' => 'none', ...$more];
});

/* ---------- Counsellor ---------- */

it('opens the notes only behind the extra lock, with a new code', function (): void {
    $room = ($this->room)();
    ($this->as)(PC_COUNSEL)->get("/centre/counsel/{$room}")->assertRedirect("/centre/counsel/{$room}/lock");
    $secret = (new Google2FA)->generateSecretKey(32);
    Account::forPhone(Phone::from(PC_COUNSEL))->forceFill(['authenticator_secret' => $secret, 'authenticator_confirmed_at' => now()])->save();
    ($this->as)(PC_COUNSEL)->post("/centre/counsel/{$room}/lock", ['code' => '000000'])->assertSessionHas('message.kind', 'stopped');
    $code = (new Google2FA)->getCurrentOtp($secret);
    ($this->as)(PC_COUNSEL)->post("/centre/counsel/{$room}/lock", ['code' => $code])->assertRedirect("/centre/counsel/{$room}")->assertSessionHas('counsel_open.who', $this->ids[PC_COUNSEL]);
    // After ten quiet minutes it is closed, and saving has half an hour more.
    $session = ['counsel_open' => ['who' => $this->ids[PC_COUNSEL], 'at' => now()->subMinutes(11)->getTimestamp()]];
    ($this->as)(PC_COUNSEL)->withSession($session)->get("/centre/counsel/{$room}")->assertRedirect("/centre/counsel/{$room}/lock");
    ($this->as)(PC_COUNSEL)->withSession($session)->post("/centre/counsel/{$room}/talk", ['key' => ($this->key)(), 'day' => '2027-07-05', 'told' => 'A long note'])->assertSessionHas('message.kind', 'done');
    ($this->as)(PC_COUNSEL)->withSession(['counsel_open' => ['who' => $this->ids[PC_COUNSEL], 'at' => now()->subMinutes(41)->getTimestamp()]])->post("/centre/counsel/{$room}/talk", ['key' => ($this->key)(), 'day' => '2027-07-05', 'told' => 'Too late'])->assertSessionHas('message.kind', 'stopped');
    // The lock of somebody else on the same computer does not count.
    ($this->as)(PC_COUNSEL)->withSession(['counsel_open' => ['who' => $this->ids[PC_COUNSEL2], 'at' => now()->getTimestamp()]])->get("/centre/counsel/{$room}")->assertRedirect("/centre/counsel/{$room}/lock");
});

it('lets the database itself refuse everybody else', function (): void {
    $room = ($this->room)();
    ($this->talk)($room)->assertSessionHas('message.kind', 'done');
    expect(($this->raw)(null))->toBe(0)->and(($this->raw)(PC_OWNER))->toBe(0)->and(($this->raw)(PC_DOCTOR))->toBe(0)->and(($this->raw)(PC_COUNSEL2))->toBe(0)->and(($this->raw)(PC_COUNSEL))->toBe(1);

    foreach ([PC_OWNER => 403, PC_DESK => 403, PC_WALKER => 403, PC_DOCTOR => 404, PC_COUNSEL2 => 404] as $phone => $status) {
        ($this->unlocked)((string) $phone)->get("/centre/counsel/{$room}")->assertStatus($status);
    }

    // Nobody writes under the name of the counsellor, and a line is never changed.
    expect(fn () => ($this->in)(fn () => ExtraLock::inside(StaffMember::query()->findOrFail($this->ids[PC_DOCTOR]), fn () => CounselNote::create(['patient_id' => $this->zanele, 'room_id' => $room, 'kind' => 'talk', 'day' => '2027-07-05', 'body' => ['told' => 'x'], 'written_by' => $this->ids[PC_DOCTOR], 'key' => ($this->key)()]))))->toThrow(QueryException::class)
        ->and(fn () => ($this->in)(fn () => ExtraLock::inside(StaffMember::query()->findOrFail($this->ids[PC_COUNSEL]), fn () => CounselNote::query()->update(['day' => '2027-07-01']))))->toThrow(QueryException::class);
    // The words are locked in the table, and stand in no log.
    expect(($this->in)(fn (): string => (string) json_encode(Activity::query()->get()->toArray())))->not->toContain('SECRET-WORDS');
});

it('shows colleagues that there are talks, and not a word more', function (): void {
    $room = ($this->room)();
    ($this->talk)($room);
    $cards = ($this->props)(($this->as)(PC_DOCTOR)->get("/centre/patients/{$this->zanele}"))['specialists'];
    $card = collect($cards)->firstWhere('key', 'counsel');
    expect($card['words'])->toContain('The notes are locked')->and(json_encode($cards))->not->toContain('SECRET');
    expect(($this->as)(PC_DOCTOR)->get("/centre/patients/{$this->zanele}/story")->assertOk()->getContent())->not->toContain('SECRET');
    expect(($this->as)(PC_COUNSEL)->get('/centre/counsel')->assertOk()->getContent())->not->toContain('SECRET');
    expect(collect(($this->props)(($this->as)(PC_DESK)->get("/centre/patients/{$this->zanele}"))['specialists'])->pluck('key'))->not->toContain('counsel');
});

it('lets a colleague read for a time, after a yes, and counts each look', function (): void {
    $room = ($this->room)();
    ($this->talk)($room);
    $let = fn (array $said) => ($this->unlocked)(PC_COUNSEL)->post("/centre/counsel/{$room}/doors", ['who' => $this->ids[PC_DOCTOR], 'until' => '2027-07-10', 'yes' => 'In the talk of today', ...$said]);
    $let(['yes' => ''])->assertSessionHasErrors('yes');
    $let(['until' => '2028-07-10'])->assertSessionHasErrors('until');
    $let(['who' => $this->ids[PC_DESK]])->assertSessionHas('message.kind', 'stopped');
    $let([])->assertSessionHas('message.kind', 'done');
    ($this->as)(PC_DOCTOR)->get("/centre/counsel/{$room}")->assertRedirect("/centre/counsel/{$room}/lock");
    $file = ($this->props)(($this->unlocked)(PC_DOCTOR)->get("/centre/counsel/{$room}"))['file'];
    expect($file['notes'])->toHaveCount(1)->and($file['mine'])->toBeFalse()->and($file['looks'])->toBe([]);
    ($this->unlocked)(PC_DOCTOR)->post("/centre/counsel/{$room}/talk", ['key' => ($this->key)(), 'day' => '2027-07-05', 'told' => 'x'])->assertForbidden();
    $file = ($this->props)(($this->unlocked)(PC_COUNSEL)->get("/centre/counsel/{$room}"))['file'];
    expect(array_column($file['looks'], 'name'))->toContain('P '.PC_DOCTOR);
    ($this->unlocked)(PC_COUNSEL)->post("/centre/counsel/{$room}/doors/{$file['doors'][0]['id']}/shut")->assertSessionHas('message.kind', 'done');
    ($this->unlocked)(PC_DOCTOR)->get("/centre/counsel/{$room}")->assertNotFound();
    expect(($this->raw)(PC_DOCTOR))->toBe(0);
    // The end comes by itself too.
    $let([]);
    $this->travelTo(new DateTimeImmutable('2027-07-11 10:00', new DateTimeZone('Africa/Johannesburg')));
    ($this->unlocked)(PC_DOCTOR)->get("/centre/counsel/{$room}")->assertNotFound();
});

it('shares only the safety plan that counts, with a yes or a reason', function (): void {
    $room = ($this->room)();
    $save = fn (array $said) => ($this->unlocked)(PC_COUNSEL)->post("/centre/counsel/{$room}/safety", ['key' => ($this->key)(), 'helps' => 'PLAN-WORDS walk to my sister', 'agreed' => 'A call each evening', 'worse' => 'Call Thandi', 'people' => [['name' => 'Thandi', 'phone' => '072 555 0101']], 'contact' => '2027-07-06', 'share' => 'no', ...$said]);
    $seen = fn (): ?array => ($this->props)(($this->as)(PC_DOCTOR)->get("/centre/counsel/patients/{$this->zanele}/safety"))['plan'];
    $save(['contact' => ''])->assertSessionHasErrors('contact');
    $save([])->assertSessionHas('message.kind', 'done');
    expect($seen())->toBeNull();
    $save(['share' => 'without'])->assertSessionHasErrors('because');
    $save(['share' => 'yes'])->assertSessionHas('message.kind', 'done');
    expect($seen()['helps'])->toContain('PLAN-WORDS')->and(($this->in)(fn (): int => CounselSafety::query()->count()))->toBe(1);
    // Nobody with a safety plan is left without a next day.
    ($this->talk)($room)->assertSessionHasErrors('next');
    // Taken back: the old shared one is closed too.
    $save(['share' => 'no']);
    expect($seen())->toBeNull()->and(($this->in)(fn (): int => CounselSafety::query()->count()))->toBe(0);
    ($this->as)(PC_DESK)->get("/centre/counsel/patients/{$this->zanele}/safety")->assertForbidden();
});

it('reminds until somebody has talked, hands over, and closes', function (): void {
    $room = ($this->room)();
    ($this->talk)($room, ['next' => '2027-07-07'])->assertSessionHas('message.kind', 'done');
    $board = fn (string $phone = PC_COUNSEL): array => ($this->props)(($this->as)($phone)->get('/centre/counsel'))['board'];
    expect($board()['numbers'])->toMatchArray(['late' => 0, 'on' => 1, 'month' => 1]);
    $this->travelTo(new DateTimeImmutable('2027-07-07 08:00', new DateTimeZone('Africa/Johannesburg')));
    expect($board()['numbers']['late'])->toBe(1);
    $call = fn (array $said) => ($this->unlocked)(PC_COUNSEL)->post("/centre/counsel/{$room}/contact", ['key' => ($this->key)(), 'words' => '', ...$said]);
    $call(['how' => 'not'])->assertSessionHasErrors('next');
    $call(['how' => 'reached'])->assertSessionHas('message.kind', 'done');
    expect($board()['numbers']['late'])->toBe(0);
    ($this->unlocked)(PC_COUNSEL)->post("/centre/counsel/{$room}/hand-over", ['to' => $this->ids[PC_DOCTOR], 'yes' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->unlocked)(PC_COUNSEL)->post("/centre/counsel/{$room}/hand-over", ['to' => $this->ids[PC_COUNSEL2], 'yes' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->raw)(PC_COUNSEL))->toBe(0)->and(($this->raw)(PC_COUNSEL2))->toBe(2)->and($board()['rows'])->toBe([])->and($board(PC_COUNSEL2)['rows'])->toHaveCount(1);
    ($this->unlocked)(PC_COUNSEL2)->post("/centre/counsel/{$room}/end")->assertSessionHas('message.kind', 'done');
    ($this->unlocked)(PC_COUNSEL2)->post("/centre/counsel/{$room}/talk", ['key' => ($this->key)(), 'day' => '2027-07-07', 'told' => 'x'])->assertSessionHas('message.kind', 'stopped');
});

it('corrects a talk with a new version', function (): void {
    $room = ($this->room)();
    ($this->talk)($room);
    $id = fn (): string => ($this->in)(fn (): string => ExtraLock::inside(StaffMember::query()->findOrFail($this->ids[PC_COUNSEL]), fn (): string => CounselNote::query()->oldest()->firstOrFail()->id));
    ($this->talk)($room, ['corrects' => $id(), 'told' => 'Better'])->assertSessionHasErrors('why');
    ($this->talk)($room, ['corrects' => $id(), 'told' => 'Better', 'why' => 'A wrong name'])->assertSessionHas('message.kind', 'done');
    ($this->talk)($room, ['corrects' => $id(), 'told' => 'Again', 'why' => 'Twice'])->assertSessionHas('message.kind', 'stopped');
    $notes = ($this->props)(($this->unlocked)(PC_COUNSEL)->get("/centre/counsel/{$room}"))['file']['notes'];
    expect(array_column($notes, 'old'))->toContain(true, false)->toHaveCount(2);
});

/* ---------- Mother and baby ---------- */

it('writes down a birth, and makes a file for the baby that knows its mother', function (): void {
    ($this->birth)(['babies' => [($this->baby)(['name' => '']), ($this->baby)(['name' => '', 'sex' => 'male'])]])->assertSessionHas('message.kind', 'done');
    $files = ($this->in)(fn (): array => BirthBaby::query()->orderBy('position')->get()->map(fn (BirthBaby $b): string => Patient::query()->findOrFail($b->patient_id)->name())->all());
    expect($files)->toBe(['Baby one Dube', 'Baby two Dube']);
    $baby = ($this->in)(fn (): string => (string) BirthBaby::query()->orderBy('position')->firstOrFail()->patient_id);
    $card = collect(($this->props)(($this->as)(PC_DOCTOR)->get("/centre/patients/{$baby}"))['specialists'])->firstWhere('key', 'births');
    expect($card)->toMatchArray(['title' => 'Mother', 'words' => 'Zanele Dube']);
    ($this->birth)()->assertSessionHas('message.kind', 'stopped');
    ($this->birth)([], $this->sipho)->assertSessionHas('message.kind', 'stopped');
    ($this->birth)(['weeks' => '12', 'babies' => [($this->baby)(['weight' => '32'])]])->assertSessionHasErrors(['weeks', 'babies.0.weight']);
    ($this->as)(PC_DESK)->get("/centre/births/new/{$this->zanele}")->assertForbidden();
});

it('asks for each look in its time, and an answer to each line', function (): void {
    ($this->birth)();
    $birth = ($this->in)(fn (): string => Birth::query()->sole()->id);
    $due = fn (): array => array_count_values(array_column(($this->props)(($this->as)(PC_MIDWIFE)->get("/centre/births/{$birth}"))['file']['due'], 'state'));
    expect($due())->toBe(['due' => 2, 'later' => 4]);
    $look = fn (array $said) => ($this->as)(PC_MIDWIFE)->post("/centre/births/{$birth}/checks", ['key' => ($this->key)(), 'who' => 'mother', 'moment' => 'first', 'day' => '2027-07-05', 'items' => ($this->fine)(), 'signs' => [], 'words' => '', ...$said]);
    $look(['items' => ['bleeding' => 'fine']])->assertSessionHasErrors('items');
    $look(['items' => [...($this->fine)(), 'legs' => 'not']])->assertSessionHasErrors('words');
    $look([])->assertSessionHas('message.kind', 'done');
    expect($due())->toBe(['done' => 1, 'due' => 1, 'later' => 4]);
    $check = ($this->props)(($this->as)(PC_MIDWIFE)->get("/centre/births/{$birth}"))['file']['checks'][0]['id'];
    ($this->as)(PC_MIDWIFE)->post("/centre/births/{$birth}/checks/{$check}/back", ['why' => 'Another mother'])->assertSessionHas('message.kind', 'done');
    expect($due())->toBe(['due' => 2, 'later' => 4]);
    $this->travel(4)->days();
    expect($due())->toBe(['missed' => 2, 'due' => 2, 'later' => 2]);
});

it('keeps a sign of danger on top until somebody has answered it', function (): void {
    ($this->birth)();
    $birth = ($this->in)(fn (): string => Birth::query()->sole()->id);
    $baby = ($this->in)(fn (): string => BirthBaby::query()->sole()->id);
    $look = fn (string $who, array $signs) => ($this->as)(PC_MIDWIFE)->post("/centre/births/{$birth}/checks", ['key' => ($this->key)(), 'who' => $who, 'moment' => 'first', 'day' => '2027-07-05', 'items' => ($this->fine)($who !== 'mother'), 'signs' => $signs, 'words' => '']);
    $look($baby, ['yellow'])->assertSessionHas('message.title', 'Written down. Now act');
    $file = fn (): array => ($this->props)(($this->as)(PC_MIDWIFE)->get("/centre/births/{$birth}"))['file'];
    expect($file()['alert'])->toMatchArray(['name' => 'Amo', 'now' => false]);
    // The mother too: neither of the two disappears.
    $look('mother', ['fits']);
    expect($file()['alert'])->toMatchArray(['name' => 'Amo and Zanele', 'now' => true, 'signs' => ['Yellow skin', 'Fits']]);
    // A sign that cannot wait calls the others, once, and never says about whom.
    $sent = ($this->in)(fn (): array => CentreMessage::query()->where('template', 'care_now')->get()->map(fn (CentreMessage $m): array => [$m->phone, $m->values])->all());
    expect(array_unique(array_column($sent, 0)))->toHaveCount(count($sent))->and($sent)->not->toBeEmpty()->and(json_encode($sent))->not->toContain('Zanele');
    expect(($this->props)(($this->as)(PC_MIDWIFE)->get('/centre/births'))['board']['numbers']['danger'])->toBe(1);
    ($this->as)(PC_MIDWIFE)->post("/centre/births/{$birth}/answered", ['words' => 'Ambulance has both'])->assertSessionHas('message.kind', 'done');
    expect($file()['alert'])->toBeNull();
    $look($baby, ['blood-pressure'])->assertSessionHasErrors('signs.0');
});

it('is quiet when a baby has died', function (): void {
    ($this->birth)(['babies' => [($this->baby)(['died' => true])]])->assertSessionHas('message.title', 'It is written down');
    expect(($this->in)(fn (): int => Patient::query()->count()))->toBe(2);
    $birth = ($this->in)(fn (): string => Birth::query()->sole()->id);
    $file = ($this->props)(($this->as)(PC_MIDWIFE)->get("/centre/births/{$birth}"))['file'];
    expect(array_unique(array_column($file['due'], 'who')))->toBe(['mother']);
    expect(collect(($this->props)(($this->as)(PC_DOCTOR)->get("/centre/patients/{$this->zanele}"))['specialists'])->firstWhere('key', 'births')['words'])->toContain('A baby has died');
});

it('stops every list and message for a baby that dies later', function (): void {
    ($this->birth)();
    [$birth, $baby, $patient] = ($this->in)(fn (): array => [Birth::query()->sole()->id, BirthBaby::query()->sole()->id, (string) BirthBaby::query()->sole()->patient_id]);
    ($this->as)(PC_MIDWIFE)->post("/centre/programmes/new/{$patient}", ['kind' => 'vaccines', 'by' => 'parent', 'because' => '', 'remind' => true, 'in_app' => false, 'agreed' => true]);
    expect(($this->in)(fn (): int => CarePlan::query()->where('state', 'on')->count()))->toBe(1);
    ($this->as)(PC_MIDWIFE)->post("/centre/births/{$birth}/died", ['baby' => $baby, 'day' => '2027-07-05'])->assertSessionHasErrors('sure');
    ($this->as)(PC_MIDWIFE)->post("/centre/births/{$birth}/died", ['baby' => $baby, 'day' => '2027-07-05', 'sure' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): array => [CarePlan::query()->where('state', 'on')->count(), Patient::query()->findOrFail($patient)->messages]))->toBe([0, 'stop']);
    ($this->as)(PC_MIDWIFE)->post("/centre/births/{$birth}/checks", ['key' => ($this->key)(), 'who' => $baby, 'moment' => 'first', 'day' => '2027-07-05', 'items' => ($this->fine)(true), 'signs' => []])->assertSessionHas('message.kind', 'stopped');
});

/* ---------- Home visits ---------- */

it('gives the phone only the own visits of today, and as little as possible', function (): void {
    ($this->plan)()->assertSessionHas('message.kind', 'done');
    ($this->plan)(['day' => '2027-07-06'], $this->zanele);
    ($this->plan)(['asked' => false])->assertSessionHasErrors('asked');
    ($this->plan)(['tasks' => []])->assertSessionHasErrors('tasks');
    ($this->plan)(['who' => $this->ids[PC_DESK]], $this->zanele)->assertSessionHas('message.kind', 'stopped');
    $pack = ($this->api)('GET', '/round', PC_WALKER)->assertOk()->json('pack');
    expect($pack['visits'])->toHaveCount(1)->and(array_keys($pack['visits'][0]))->toBe(['id', 'name', 'age', 'phone', 'day', 'address', 'why', 'careful', 'tasks'])->and(Carbon\Carbon::parse($pack['until'])->setTimezone('Africa/Johannesburg')->format('Y-m-d H:i'))->toBe('2027-07-06 00:00');
    expect(($this->api)('GET', '/round', PC_DOCTOR)->json('pack.visits'))->toBe([]);
    ($this->api)('GET', '/round', PC_DESK)->assertForbidden();
    expect(($this->props)(($this->as)(PC_WALKER)->get('/centre/rounds'))['board'])->toMatchArray(['may' => false, 'team' => []]);
});

it('takes an answer from a phone hours later, and counts it once', function (): void {
    ($this->plan)();
    $round = ($this->in)(fn (): string => Round::query()->sole()->id);
    $said = ($this->say)($round);
    $this->travel(5)->hours();
    ($this->api)('POST', "/round/{$round}", PC_WALKER, $said)->assertOk();
    ($this->api)('POST', "/round/{$round}", PC_WALKER, $said)->assertOk();
    $line = ($this->in)(fn (): RoundLine => RoundLine::query()->sole());
    expect($line->at->setTimezone('Africa/Johannesburg')->format('H:i'))->toBe('10:00')->and(($this->in)(fn (): string => Round::query()->sole()->state))->toBe('done');
    ($this->api)('POST', "/round/{$round}", PC_WALKER, ($this->say)($round, ['tasks' => ['talk' => 'done']]))->assertStatus(409);
    ($this->api)('POST', "/round/{$round}", PC_MIDWIFE, ($this->say)($round))->assertStatus(409);
    ($this->api)('POST', "/round/{$round}", PC_WALKER, ($this->say)($round, ['at' => now()->subDays(4)->toIso8601String()]))->assertStatus(409);
    // A clock that runs ahead.
    ($this->api)('POST', "/round/{$round}", PC_WALKER, ($this->say)($round, ['at' => now()->addYear()->toIso8601String()]))->assertOk();
    expect(($this->in)(fn (): int => RoundLine::query()->where('at', '>', now()->addMinute())->count()))->toBe(0);
});

it('calls the clinic once, and a later answer never makes it silent', function (): void {
    ($this->plan)();
    $round = ($this->in)(fn (): string => Round::query()->sole()->id);
    ($this->api)('POST', "/round/{$round}", PC_WALKER, ($this->say)($round, ['need' => 'now']))->assertStatus(409);
    ($this->api)('POST', "/round/{$round}", PC_WALKER, ($this->say)($round, ['need' => 'now', 'words' => 'He does not wake up well']))->assertOk();
    ($this->api)('POST', "/round/{$round}", PC_WALKER, ($this->say)($round))->assertOk();
    $texts = ($this->in)(fn (): array => CentreMessage::query()->where('template', 'round_now')->get()->map(fn (CentreMessage $m): string => $m->phone)->all());
    expect($texts)->toBe(['+27821321004'])->and(($this->in)(fn (): string => Round::query()->sole()->need))->toBe('now');
    $board = fn (): array => ($this->props)(($this->as)(PC_DOCTOR)->get('/centre/rounds'))['board'];
    expect($board()['numbers']['need'])->toBe(1)->and($board()['rows'][0]['words'])->toContain('wake up');
    ($this->as)(PC_WALKER)->post("/centre/rounds/{$round}/seen", ['words' => 'x y z'])->assertForbidden();
    ($this->as)(PC_DOCTOR)->post("/centre/rounds/{$round}/seen", ['words' => 'Ambulance is there'])->assertSessionHas('message.kind', 'done');
    expect($board()['numbers']['need'])->toBe(0);
    ($this->as)(PC_DOCTOR)->post("/centre/rounds/{$round}/seen", ['words' => 'Twice'])->assertSessionHas('message.kind', 'stopped');
});

it('moves and cancels a visit', function (): void {
    ($this->plan)();
    $round = ($this->in)(fn (): string => Round::query()->sole()->id);
    ($this->as)(PC_MIDWIFE)->post("/centre/rounds/{$round}/move", ['who' => $this->ids[PC_WALKER], 'day' => '2027-07-01'])->assertSessionHasErrors('day');
    ($this->as)(PC_MIDWIFE)->post("/centre/rounds/{$round}/move", ['who' => $this->ids[PC_MIDWIFE], 'day' => '2027-07-08'])->assertSessionHas('message.kind', 'done');
    ($this->as)(PC_MIDWIFE)->post("/centre/rounds/{$round}/off", ['why' => 'In hospital'])->assertSessionHas('message.kind', 'done');
    ($this->as)(PC_MIDWIFE)->post("/centre/rounds/{$round}/off", ['why' => 'In hospital'])->assertSessionHas('message.kind', 'stopped');
});

/* ---------- All three ---------- */

it('is closed while the updates are off, but still takes what a phone has kept', function (): void {
    ($this->plan)();
    $round = ($this->in)(fn (): string => Round::query()->sole()->id);
    ($this->turn)([]);
    ($this->as)(PC_COUNSEL)->get('/centre/counsel')->assertNotFound();
    ($this->as)(PC_MIDWIFE)->get('/centre/births')->assertNotFound();
    ($this->as)(PC_MIDWIFE)->get('/centre/rounds')->assertNotFound();
    ($this->api)('GET', '/round', PC_WALKER)->assertNotFound();
    ($this->api)('POST', "/round/{$round}", PC_WALKER, ($this->say)($round))->assertOk();
    expect(collect(($this->props)(($this->as)(PC_DOCTOR)->get("/centre/patients/{$this->zanele}"))['specialists'])->pluck('key')->all())->toBe([]);
    expect(($this->props)(($this->as)(PC_MIDWIFE)->get('/centre'))['special'])->toMatchArray(['counsel' => null, 'births' => null, 'rounds' => null]);
});

it('keeps all of it inside the centre', function (): void {
    $room = ($this->room)();
    ($this->talk)($room);
    ($this->birth)();
    ($this->plan)();
    $other = openCentre('Other', PC_OTHER);
    expect(($this->in)(fn (): array => [CounselRoom::query()->count(), Birth::query()->count(), Round::query()->count()], $other))->toBe([0, 0, 0]);
});
