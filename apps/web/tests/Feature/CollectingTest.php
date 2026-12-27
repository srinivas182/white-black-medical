<?php

declare(strict_types=1);

use App\Booking\BookingSettings;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Collecting\BagHand;
use App\Collecting\Pickup;
use App\Collecting\ResultPaper;
use App\Identity\Account;
use App\Identity\Phone;
use App\Lab\BenchReport;
use App\Lab\LabBag;
use App\Lab\LabSample;
use App\Lab\LabWork;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const OUT_OWNER = '0821799001';
const OUT_TAKER = '0821799002';
const OUT_DESK = '0821799003';
const OUT_NURSE = '0821799004';
const OUT_ME = '0721799005';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-08 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => OUT_OWNER, '--tests' => OUT_TAKER, '--outside' => ''])->assertSuccessful();
    $this->centre = Centre::query()->sole();
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $this->owner = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner());

        foreach ([[OUT_DESK, 'Eve', 'receptionist'], [OUT_NURSE, 'Nurse Joy', 'nurse']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $this->owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $find = fn (string $first): Patient => Patient::query()->get()->firstOrFail(fn (Patient $p): bool => $p->first_name === $first);
        [$this->nomvula, $this->petrus, $this->karabo] = [$find('Nomvula'), $find('Petrus'), $find('Karabo')];
        $this->taker = StaffMember::query()->get()->firstWhere('name', 'Kabelo Mokoena')->id;
        $this->now = Pickup::query()->where('patient_id', $this->nomvula->id)->sole()->id;
        $this->later = Pickup::query()->where('patient_id', $this->petrus->id)->sole()->id;
        $this->warm = LabBag::query()->where('watch', 'open')->sole()->id;
    });
    $this->as = fn (string $who): object => at($this, $who, $this->centre)->from('/centre/collect');
    $this->board = fn (string $who): array => ($this->as)($who)->get('/centre/collect')->assertOk()->viewData('page')['props']['board'];
    $this->step = fn (string $to, string $why = '', string $who = OUT_TAKER, ?string $id = null) => ($this->as)($who)->post('/centre/collect/visits/'.($id ?? $this->now).'/step', ['to' => $to, 'why' => $why]);
    $this->state = fn (string $id): string => ($this->in)(fn (): string => Pickup::query()->findOrFail($id)->state);
    $this->plan = fn (array $more = [], string $who = OUT_DESK) => ($this->as)($who)->post("/centre/collect/new/{$this->karabo->id}", ['key' => (string) Str::uuid(), 'who' => $this->taker, 'day' => '2027-09-09', 'from' => '08:00', 'until' => '10:00', 'address' => '7 Test Road', 'careful' => '', 'asked' => true, 'tell' => false, ...$more]);
    /** Gives name and birth date, and reads each label. */
    $this->takeAll = function (Patient $p, int $most = 9): void {
        $ids = ($this->in)(fn (): array => LabSample::query()->where(['patient_id' => $p->id, 'state' => 'wait'])->limit($most)->pluck('id')->all());
        ($this->as)(OUT_TAKER)->post("/centre/tests/take/{$p->id}", ['born' => ($this->in)(fn (): string => Patient::query()->findOrFail($p->id)->birth_date), 'name' => true, 'way' => 'paper', 'samples' => $ids])->assertSessionHas('message.kind', 'done');

        foreach ($ids as $id) {
            ($this->as)(OUT_TAKER)->post("/centre/tests/samples/{$id}/taken", ['code' => ($this->in)(fn (): string => (string) LabSample::query()->findOrFail($id)->code)])->assertSessionHas('message.kind', 'done');
        }
    };
});

it('lets reception plan a visit without seeing a test', function (): void {
    $board = ($this->board)(OUT_DESK);
    expect($board['bags'])->toBe([])->and($board['results'])->toBeNull()->and($board['labs'])->toBe([])->and(collect($board['toPlan'])->pluck('name'))->toContain('Karabo Mahlangu')->and(json_encode($board))->not->toContain('Kidney')->not->toContain('blood');
    ($this->as)(OUT_DESK)->get('/centre/tests')->assertForbidden();
    ($this->plan)(['asked' => false])->assertSessionHasErrors('asked');
    ($this->plan)(['day' => '2027-09-07'])->assertSessionHasErrors('day');
    ($this->plan)(['until' => '20:00'])->assertSessionHasErrors('until');
    ($this->plan)(['who' => ($this->in)(fn () => StaffMember::query()->get()->firstWhere('name', 'Eve')->id)])->assertSessionHas('message.kind', 'stopped');
    ($this->plan)()->assertSessionHas('message.kind', 'done');
    // Two visits to one person at once: no.
    ($this->plan)()->assertSessionHas('message.kind', 'stopped');
    $rows = json_encode(($this->in)(fn () => DB::table('lab_pickups')->get()));
    expect($rows)->not->toContain('Test Road')->not->toContain('Demo Street')->and(DB::table('lab_pickups')->count())->toBe(0);
    $team = ($this->as)(OUT_DESK)->get("/centre/collect/new/{$this->karabo->id}")->assertOk()->viewData('page')['props']['form']['team'];
    expect(collect($team)->pluck('registered', 'name')->all())->toMatchArray(['Kabelo Mokoena' => true, 'Nurse Joy' => false]);
});

it('goes to the door, takes, and ends only with the truth', function (): void {
    ($this->step)('done')->assertSessionHas('message.kind', 'stopped');
    ($this->step)('way', who: OUT_NURSE)->assertSessionHas('message.kind', 'stopped');
    ($this->step)('way', id: $this->later)->assertSessionHas('message.kind', 'stopped');
    ($this->step)('way')->assertSessionHas('message.kind', 'done');
    // The message has the name of who comes, and not a word about blood or tests.
    $sent = ($this->in)(fn () => CentreMessage::query()->where('template', 'pickup_way')->get());
    expect($sent)->toHaveCount(($this->in)(fn (): int => BookingSettings::current()->phone ? 1 : 0));
    ($this->step)('door')->assertSessionHas('message.kind', 'done');
    ($this->step)('done')->assertSessionHas('message.kind', 'stopped');
    ($this->takeAll)($this->nomvula, 1);
    ($this->step)('away')->assertSessionHas('message.kind', 'stopped');
    ($this->step)('done')->assertSessionHasErrors('why');
    ($this->step)('done', 'The vein was gone')->assertSessionHas('message.kind', 'done');
    $p = ($this->in)(fn (): array => Pickup::query()->findOrFail($this->now)->only(['state', 'tubes', 'in_time', 'why']));
    expect($p)->toBe(['state' => 'done', 'tubes' => 1, 'in_time' => true, 'why' => 'The vein was gone']);
    ($this->step)('away')->assertSessionHas('message.kind', 'stopped');
});

it('tells the patient who comes, and hears when it does not suit', function (): void {
    $account = Account::forPhone(Phone::from(OUT_ME));
    $person = $account->people()->create(['first_name' => 'Petrus', 'last_name' => 'Nel', 'birth_date' => '1941-01-08', 'relation' => 'self']);
    $link = CareLink::create(['person_id' => $person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $this->petrus->id, 'checked_at' => now(), 'sees_all' => true]);
    ($this->in)(fn () => Pickup::query()->whereKey($this->later)->update(['wish' => null]));
    $mine = fn (): array => at($this, OUT_ME)->get('/me/treatment')->assertOk()->viewData('page')['props']['mine']['visits'];
    expect($mine()[0])->toMatchArray(['state' => 'plan', 'comes' => 'Kabelo Mokoena', 'day' => '2027-09-09', 'from' => '08:00', 'wish' => '']);
    at($this, OUT_ME)->post("/me/treatment/{$link->id}/visits/{$this->later}", ['words' => 'Friday please'])->assertSessionHas('message.kind', 'done');
    // The visit of somebody else is not there.
    at($this, OUT_ME)->post("/me/treatment/{$link->id}/visits/{$this->now}", ['words' => 'Friday please'])->assertNotFound();
    expect($mine()[0]['wish'])->toBe('Friday please')->and(collect(($this->board)(OUT_DESK)['visits'])->firstWhere('id', $this->later)['wish'])->toBe('Friday please');
    ($this->as)(OUT_DESK)->post("/centre/collect/visits/{$this->later}/move", ['who' => $this->taker, 'day' => '2027-09-10', 'from' => '08:00', 'until' => '09:00', 'tell' => false])->assertSessionHas('message.kind', 'done');
    expect($mine()[0])->toMatchArray(['day' => '2027-09-10', 'wish' => '']);
    ($this->as)(OUT_DESK)->post("/centre/collect/visits/{$this->later}/off", ['why' => 'Comes here now'])->assertSessionHas('message.kind', 'done');
    expect($mine())->toBe([]);
});

it('follows a bag from hand to hand, and a person decides when it was too warm', function (): void {
    expect(($this->board)(OUT_TAKER)['numbers']['watch'])->toBe(1)->and(($this->board)(OUT_TAKER)['bags'][0])->toMatchArray(['id' => $this->warm, 'holder' => 'Lindiwe of the courier', 'degrees' => 11.5, 'warmth' => 'warm']);
    ($this->as)(OUT_DESK)->post("/centre/collect/bags/{$this->warm}/decide", ['words' => 'All good'])->assertForbidden();
    ($this->as)(OUT_NURSE)->post("/centre/collect/bags/{$this->warm}/decide", ['words' => ''])->assertSessionHasErrors('words');
    ($this->as)(OUT_NURSE)->post("/centre/collect/bags/{$this->warm}/decide", ['words' => 'Nomsa says still good'])->assertSessionHas('message.kind', 'done');
    // No tube was refused by the program.
    expect(($this->in)(fn (): array => LabSample::query()->where('bag_id', $this->warm)->pluck('state')->all()))->toBe(['sent']);
    $hand = fn (array $more) => ($this->as)(OUT_TAKER)->post("/centre/collect/bags/{$this->warm}/hand", ['key' => (string) Str::uuid(), 'step' => 'carry', 'taker' => 'Bongani', 'degrees' => 5, ...$more]);
    $hand(['degrees' => null])->assertSessionHasErrors('degrees');
    $hand(['degrees' => 400])->assertSessionHasErrors('degrees');
    $hand([])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): string => LabBag::query()->findOrFail($this->warm)->watch))->toBe('seen');
    $hand(['degrees' => 1.9, 'step' => 'lab', 'taker' => 'Nomsa'])->assertSessionHas('message.kind', 'done');
    $all = ($this->in)(fn (): array => BagHand::query()->where('bag_id', $this->warm)->orderBy('id')->get()->map(fn (BagHand $h): array => [$h->step, $h->giver, $h->taker, $h->warmth])->all());
    expect(array_slice($all, 1))->toBe([['carry', 'Sipho of the courier', 'Lindiwe of the courier', 'warm'], ['carry', 'Lindiwe of the courier', 'Bongani', 'ok'], ['lab', 'Bongani', 'Nomsa', 'cold']]);
    // Too cold after the decision: somebody has to look again. And nobody can have it after the laboratory.
    expect(($this->in)(fn (): string => LabBag::query()->findOrFail($this->warm)->watch))->toBe('open');
    $hand([])->assertSessionHas('message.kind', 'stopped');
});

it('shows a courier one bag and no patient, and another code opens the page of the laboratory', function (): void {
    [$carry, $lab] = ($this->in)(function (): array {
        $b = LabBag::query()->findOrFail($this->warm);

        return [(string) $b->carry, $b->code];
    });
    auth()->forgetGuards();
    $this->flushSession();
    $this->post('/carry/open', ['code' => $lab])->assertSessionHas('message.kind', 'stopped');
    $this->post('/lab/open', ['code' => $carry])->assertSessionHas('message.kind', 'stopped');
    $this->get("/carry/{$carry}")->assertRedirect('/carry');
    $this->post('/carry/open', ['code' => strtolower($carry)])->assertRedirect('/carry');
    $page = $this->get('/carry')->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->viewData('page')['props']['open'];
    expect($page)->toMatchArray(['lab' => 'Vaal Laboratory', 'tubes' => 1, 'there' => false])->and(json_encode($page))->not->toContain('Refilwe')->not->toContain('Tau')->not->toContain('Kidney')->not->toContain('1988');
    $key = (string) Str::uuid();
    $this->post('/carry/take', ['key' => $key, 'who' => 'Bongani', 'no_temp' => 'none', 'degrees' => null])->assertSessionHas('message.kind', 'done');
    $this->post('/carry/take', ['key' => $key, 'who' => 'Bongani', 'no_temp' => 'none', 'degrees' => null]);
    expect(($this->in)(fn (): int => BagHand::query()->where('bag_id', $this->warm)->count()))->toBe(3);
    $this->travel(31)->minutes();
    $this->post('/carry/give', ['key' => (string) Str::uuid(), 'who' => 'Nomsa', 'degrees' => 4])->assertSessionHas('message.kind', 'stopped');
    expect(($this->in)(fn (): string => (string) DB::table('lab_bags')->where('id', $this->warm)->value('carry')))->not->toBe($carry)->and(json_encode(DB::table('lab_carry_links')->get()))->not->toContain($carry);
    // The laboratory measures first.
    $this->post('/lab/open', ['code' => $lab])->assertRedirect('/lab');
    expect($this->get('/lab')->viewData('page')['props']['open']['bag']['warm'])->toBeTrue();
    $this->post('/lab/warm', ['key' => (string) Str::uuid(), 'who' => 'Nomsa Dube', 'degrees' => 4])->assertSessionHas('message.kind', 'done');
    expect($this->get('/lab')->viewData('page')['props']['open']['bag']['warm'])->toBeFalse();
    ($this->as)(OUT_TAKER)->get("/centre/collect/bags/{$this->warm}/label")->assertOk()->assertDontSee('Refilwe')->assertDontSee('Kidney');
});

it('asks for the temperature when a bag goes, and an old app may say nothing', function (): void {
    ($this->takeAll)($this->nomvula);
    $cold = ($this->in)(fn (): string => LabSample::query()->where(['patient_id' => $this->nomvula->id, 'keep' => 'cold'])->sole()->id);
    $room = ($this->in)(fn (): string => LabSample::query()->where(['patient_id' => $this->nomvula->id, 'keep' => 'room'])->sole()->id);
    $pack = fn (string $id, array $more = []): array => ['key' => (string) Str::uuid(), 'samples' => [$id], 'carrier' => 'Sipho', ...$more];
    ($this->as)(OUT_TAKER)->post('/centre/tests/bags', $pack($cold, ['expected' => '2027-09-08 12:00']))->assertSessionHasErrors('degrees');
    ($this->as)(OUT_TAKER)->post('/centre/tests/bags', $pack($cold, ['expected' => '2027-09-08 12:00', 'degrees' => 8]))->assertSessionHas('message.kind', 'done');
    $t = Account::forPhone(Phone::from(OUT_TAKER))->createToken('phone');
    $t->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();
    app()->forgetScopedInstances();
    app('auth')->forgetGuards();
    $r = $this->withToken($t->plainTextToken)->postJson("/api/v1/centres/{$this->centre->id}/tests/bags", $pack($room, ['hours' => 2]));
    $r->status() === 201 || $r->assertOk();
    $this->withToken($t->plainTextToken)->getJson("/api/v1/centres/{$this->centre->id}/collect")->assertOk()->assertJsonPath('page.visits.0.state', 'plan');
    $this->withToken($t->plainTextToken)->postJson("/api/v1/centres/{$this->centre->id}/collect/{$this->now}", ['to' => 'door'])->assertOk()->assertJsonPath('page.visits.0.state', 'door');
    expect($r->json('carry'))->toBeString()->and(($this->in)(fn (): array => BagHand::query()->where('step', 'out')->latest('id')->limit(2)->pluck('warmth')->all()))->toBe(['blind', 'ok']);
});

it('types a result from the paper of another laboratory, and a second person releases it', function (): void {
    $rows = collect(($this->board)(OUT_NURSE)['results']);
    expect($rows)->toHaveCount(2)->and($rows->where('late', true))->toHaveCount(0);
    $this->travel(5)->hours();
    expect(collect(($this->board)(OUT_NURSE)['results'])->where('late', true))->toHaveCount(1);
    [$id, $other] = $rows->pluck('id')->all();
    // Not on the list of the own laboratory, and not in its numbers.
    expect(($this->in)(fn (): int => app(BenchReport::class)->waiting()))->toBe(0);
    $part = ($this->as)(OUT_NURSE)->get("/centre/bench/{$id}")->assertOk()->viewData('page')['props']['page'];
    expect($part['row']['outside'])->toBeTrue()->and($part['lab'])->toBe('Vaal Laboratory');
    $said = ['seen' => 0, 'values' => [$part['parts'][0]['key'] => '620'], 'words' => '', 'reason' => '', 'sure' => false];
    ($this->as)(OUT_NURSE)->post("/centre/bench/{$id}/type", $said)->assertSessionHasErrors(['number', 'signed', 'day']);
    ($this->as)(OUT_NURSE)->post("/centre/bench/{$id}/type", [...$said, 'number' => 'VL 88', 'signed' => 'Dr Path', 'day' => '2027-09-01'])->assertSessionHasErrors('day');
    expect(($this->in)(fn (): string => LabWork::query()->findOrFail($id)->state))->toBe('todo');
    ($this->as)(OUT_NURSE)->post("/centre/bench/{$id}/type", [...$said, 'number' => 'VL 88', 'signed' => 'Dr Path', 'day' => '2027-09-08'])->assertSessionHas('message.kind', 'done');
    ($this->as)(OUT_NURSE)->post("/centre/bench/{$id}/release", ['seen' => 1, 'compared' => true])->assertForbidden();
    ($this->as)(OUT_OWNER)->post("/centre/bench/{$id}/release", ['seen' => 1, 'compared' => true])->assertSessionHas('message.kind', 'done');
    // Above the limit that the laboratory gave: somebody has to be called, as with the own one.
    $w = ($this->in)(fn (): LabWork => LabWork::query()->findOrFail($id));
    expect([$w->state, $w->call])->toBe(['out', 'open'])->and(($this->in)(fn (): string => ResultPaper::query()->sole()->number))->toBe('VL 88');
    $read = ($this->as)(OUT_OWNER)->get("/centre/tests/results/{$id}?listen=1")->assertOk()->viewData('page')['props']['page'];
    expect($read['versions'][0]['paper'])->toBe(['number' => 'VL 88', 'signed' => 'Dr Path', 'day' => '2027-09-08']);
    // Only on paper: read by a person, and off the list.
    ($this->as)(OUT_TAKER)->post("/centre/collect/results/{$other}/paper", ['words' => 'In the file'])->assertForbidden();
    ($this->as)(OUT_NURSE)->post("/centre/collect/results/{$other}/paper", ['words' => 'In the file'])->assertSessionHas('message.kind', 'done');
    expect(($this->board)(OUT_NURSE)['results'])->toBe([]);
});

it('counts by laboratory, and never by the person who took a bad tube', function (): void {
    $b = ($this->board)(OUT_NURSE);
    $lab = collect($b['labs'])->firstWhere('name', 'Vaal Laboratory');
    expect($lab['refused'])->toBeGreaterThan(0)->and($lab['warm'])->toBe(3)->and($lab['results'])->toBe(12)->and($lab['hours'])->toBeFloat()->and(array_keys($b['people'][0]))->toBe(['name', 'visits', 'inTime'])->and($b['limits'])->toBeNull();
    ($this->as)(OUT_NURSE)->post('/centre/collect/limits', [])->assertForbidden();
    $limits = fn (array $more) => ($this->as)(OUT_OWNER)->post('/centre/collect/limits', ['lab' => ($this->board)(OUT_OWNER)['limits'][0]['id'], 'keep' => 'frozen', 'low' => -25, 'high' => -15, 'copied' => true, ...$more]);
    $limits(['copied' => false])->assertSessionHasErrors('copied');
    $limits(['high' => -30])->assertSessionHasErrors('high');
    $limits([])->assertSessionHas('message.kind', 'done');
});

it('keeps lines that nobody changes', function (string $table): void {
    ($this->in)(fn () => DB::table($table)->update(['centre_id' => $this->centre->id]));
})->with(['lab_hands', 'lab_pickup_lines', 'lab_papers'])->throws(QueryException::class, 'permission denied');

it('is not there without the switch, and nobody is left at a door', function (): void {
    ($this->step)('door')->assertSessionHas('message.kind', 'done');
    Update::query()->where('key', 'outside-samples')->delete();
    app()->forgetScopedInstances();
    ($this->as)(OUT_DESK)->get('/centre/collect')->assertNotFound();
    ($this->plan)()->assertNotFound();
    ($this->step)('away')->assertSessionHas('message.kind', 'done');
    expect(($this->as)(OUT_TAKER)->get('/centre/tests')->assertOk()->viewData('page')['props']['outside'])->toBeFalse();
    ($this->takeAll)($this->karabo);
    $id = ($this->in)(fn (): string => LabSample::query()->where(['patient_id' => $this->karabo->id, 'keep' => 'room'])->sole()->id);
    ($this->as)(OUT_TAKER)->post('/centre/tests/bags', ['key' => (string) Str::uuid(), 'samples' => [$id], 'carrier' => 'Sipho', 'expected' => '2027-09-08 12:00'])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): ?string => LabBag::query()->findOrFail((string) LabSample::query()->findOrFail($id)->bag_id)->carry))->toBeNull();
});
