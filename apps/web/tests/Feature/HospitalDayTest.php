<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\HospitalDay\DayDesk;
use App\HospitalDay\FoodChoice;
use App\HospitalDay\FoodDish;
use App\HospitalDay\FoodKind;
use App\HospitalDay\FoodMeal;
use App\HospitalDay\MealDesk;
use App\HospitalDay\PatientNeed;
use App\HospitalDay\RoundQuestion;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\StayForm;
use App\Wards\StayPlan;
use App\Wards\Ward;
use App\Wards\WardTask;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const HOSPDAY_OWNER = '0821980001';
const HOSPDAY_NURSE = '0821980002';
const HOSPDAY_COOK = '0821980003';
const HOSPDAY_DESK = '0821980004';
const HOSPDAY_DOCTOR = '0821980005';
const HOSPDAY_PATIENT = '0821980006';
const HOSPDAY_OTHER = '0821980007';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-20 08:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', HOSPDAY_OWNER, 'hospital');

    foreach (['wards', 'ward-round', 'ward-nurse', 'ward-paper', 'hospital-day'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[HOSPDAY_NURSE, 'Grace', ['ward-nurse']], [HOSPDAY_COOK, 'Pam', ['porter-cleaning-and-kitchen']], [HOSPDAY_DESK, 'Rita', ['receptionist']], [HOSPDAY_DOCTOR, 'Dr Zulu', ['ward-doctor']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $ward = Ward::create(['name' => 'Ward A'])->id;

        foreach ([['Nomvula', '1983-02-25', HOSPDAY_PATIENT], ['Sipho', '1980-02-20', null]] as $i => [$first, $born, $phone]) {
            $p = app(PatientBook::class)->register(new PatientDetails($first, 'Dube', $born, 'female', 'none', null, $phone === null ? null : (string) Phone::from($phone), 'cash', null, $phone === null ? null : 'yes'), [], 40, $owner)->id;
            $stay = Stay::create(['number' => $i + 1, 'patient_id' => $p, 'why' => 'A secret reason', 'state' => 'in', 'asked_by' => $owner->id, 'asked_at' => now()->subDay(), 'in_at' => now()->subDay(), 'key' => (string) str()->uuid()])->id;
            BedTime::create(['stay_id' => $stay, 'patient_id' => $p, 'bed_id' => Bed::create(['ward_id' => $ward, 'name' => (string) ($i + 1)])->id, 'from_at' => now()->subDay(), 'given_by' => $owner->id]);
            [$this->{$first}, $this->{"file{$first}"}] = [$stay, $p];
        }

        // She wrote her allergy at home.
        $plan = StayPlan::create(['patient_id' => $this->fileNomvula, 'stay_id' => $this->Nomvula, 'state' => 'here', 'day' => now()->toDateString(), 'nights' => 2, 'made_by' => $owner->id, 'why' => 'x', 'key' => (string) str()->uuid()]);
        StayForm::query()->updateOrCreate(['plan_id' => $plan->id], ['health' => ['medicines' => '', 'allergies' => 'Eggs, and penicillin', 'more' => ''], 'about' => ['callName' => 'x', 'callPhone' => '0', 'callWho' => '', 'food' => '', 'help' => ''], 'filled_at' => now()]);
        $this->soft = FoodKind::create(['name' => 'Soft', 'made_by' => $owner->id])->id;
        $this->lunch = FoodMeal::create(['name' => 'Lunch', 'at' => '12:30', 'until' => '09:00', 'day_before' => false, 'made_by' => $owner->id])->id;
        $this->soup = FoodDish::create(['name' => 'Soup', 'words' => 'Pumpkin, milk', 'meals' => [$this->lunch], 'kinds' => [$this->soft], 'days' => [], 'made_by' => $owner->id])->id;
        $this->pie = FoodDish::create(['name' => 'Pie', 'words' => 'Wheat, egg', 'meals' => [$this->lunch], 'kinds' => [], 'days' => [], 'made_by' => $owner->id])->id;
    });
    $self = Account::forPhone(Phone::from(HOSPDAY_PATIENT))->people()->firstOrCreate(['relation' => 'self'], ['first_name' => 'Nomvula', 'last_name' => 'Dube', 'birth_date' => '1983-02-25']);
    $this->link = CareLink::create(['person_id' => $self->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $this->fileNomvula, 'checked_at' => now(), 'sees_all' => true])->id;
    $this->key = fn (): string => (string) str()->uuid();
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/beds/day');
    $this->post = fn (string $path, array $said = [], string $by = HOSPDAY_NURSE) => ($this->as)($by)->post("/centre/stays/{$this->Nomvula}/day/{$path}", ['key' => ($this->key)(), ...$said]);
    $this->home = fn (string $of = HOSPDAY_PATIENT) => at($this, $of)->from('/me/stay/day');
    $this->mine = fn (): array => ($this->home)()->get('/me/stay/day')->assertOk()->viewData('page')['props']['page']['rows'][0];
    $this->my = fn (string $path, array $said = [], string $of = HOSPDAY_PATIENT) => ($this->home)($of)->post("/me/stay/{$this->link}/day/{$this->Nomvula}/{$path}", ['key' => ($this->key)(), ...$said]);
    $this->board = fn (): array => ($this->as)(HOSPDAY_NURSE)->get('/centre/beds/day')->assertOk()->viewData('page')['props']['board'];
    $this->list = fn (string $by = HOSPDAY_COOK): array => collect(($this->as)($by)->get('/centre/beds/kitchen')->assertOk()->viewData('page')['props']['list']['rows'])->keyBy('id')->all();
    $this->lunchOf = fn (?string $dish): array => ['day' => '2027-09-20', 'meal' => $this->lunch, 'dish' => $dish];
});

it('is gone when it is off, for the ward, the kitchen and the patient', function (string $key): void {
    Update::query()->where('key', $key)->delete();
    app()->forgetScopedInstances();
    ($this->as)(HOSPDAY_NURSE)->get('/centre/beds/day')->assertNotFound();
    ($this->as)(HOSPDAY_COOK)->get('/centre/beds/kitchen')->assertNotFound();
    ($this->my)('needs', ['kind' => 'water'])->assertNotFound();
    expect(($this->home)()->get('/me/stay/day')->viewData('page')['props']['page']['rows'])->toBe([])->and(($this->home)()->get('/me')->viewData('page')['props']['hospitalDay'])->toBeNull();
})->with([DayDesk::UPDATE, 'ward-nurse']);

it('shows each person only what the work needs', function (): void {
    ($this->as)(HOSPDAY_DESK)->get('/centre/beds/day')->assertForbidden();
    ($this->as)(HOSPDAY_DESK)->get('/centre/beds/kitchen')->assertForbidden();
    ($this->as)(HOSPDAY_COOK)->get('/centre/beds/day')->assertForbidden();
    ($this->as)(HOSPDAY_COOK)->get("/centre/stays/{$this->Nomvula}/day")->assertForbidden();
    ($this->as)(HOSPDAY_NURSE)->get('/centre/beds/menu')->assertForbidden();
    ($this->as)(HOSPDAY_COOK)->get('/centre/beds/kitchen')->assertOk()->assertDontSee('secret reason');
});

describe('what comes next', function (): void {
    it('is only what a person has released, in own words', function (): void {
        ($this->as)(HOSPDAY_NURSE)->post("/centre/stays/{$this->Nomvula}/plan", ['kind' => 'task', 'words' => 'Bowel chart', 'at' => '2027-09-20T10:00', 'key' => ($this->key)()]);
        $task = ($this->in)(fn () => WardTask::query()->sole()->id);
        expect(($this->mine)()['lines'])->toBe([]);
        ($this->post)('lines', ['words' => 'Somebody comes for an X-ray', 'day' => '2027-09-20', 'at' => '10:00', 'task' => $task])->assertSessionHasErrors('read');
        ($this->post)('lines', ['words' => 'Somebody comes for an X-ray', 'day' => '2027-09-20', 'at' => '10:00', 'task' => $task, 'read' => true])->assertSessionHas('message.kind', 'done');
        expect(($this->mine)()['lines'][0])->toMatchArray(['words' => 'Somebody comes for an X-ray', 'at' => '10:00', 'state' => 'next']);
        $this->travel(151)->minutes();
        expect(($this->mine)()['lines'][0]['state'])->toBe('late');
        ($this->as)(HOSPDAY_NURSE)->post("/centre/stays/{$this->Nomvula}/tasks/{$task}/done")->assertSessionHas('message.kind', 'done');
        expect(($this->mine)()['lines'][0]['state'])->toBe('done');
        ($this->home)()->get('/me/stay/day')->assertDontSee('Bowel');
    });

    it('takes no dose, no far day, and can be taken away', function (): void {
        ($this->post)('lines', ['words' => 'You get 5 mg', 'day' => '2027-09-20', 'read' => true])->assertSessionHas('message.kind', 'stopped');
        ($this->post)('lines', ['words' => 'Going home', 'day' => '2027-09-25', 'read' => true])->assertSessionHasErrors('day');
        ($this->post)('lines', ['words' => 'You go for a walk', 'day' => '2027-09-21', 'read' => true]);
        $id = ($this->mine)()['lines'][0]['id'];
        ($this->post)("lines/{$id}/off")->assertSessionHas('message.kind', 'done');
        ($this->post)("lines/{$id}/done")->assertSessionHas('message.kind', 'stopped');
        expect(($this->mine)()['lines'])->toBe([]);
    });
});

describe('needs', function (): void {
    it('go to the ward, get an answer, and count once when tapped twice', function (): void {
        ($this->my)('needs', ['kind' => 'water'])->assertRedirect('/me/stay/day')->assertSessionHas('message.kind', 'done');
        ($this->my)('needs', ['kind' => 'water']);
        ($this->my)('needs', ['kind' => 'rocket'])->assertSessionHasErrors('kind');
        $this->travel(4)->minutes();
        $needs = ($this->board)()['needs'];
        expect($needs)->toHaveCount(1)->and($needs[0])->toMatchArray(['kind' => 'water', 'by' => 'Nomvula', 'minutes' => 4, 'coming' => null]);
        ($this->post)("needs/{$needs[0]['id']}/coming")->assertRedirect('/centre/beds/day');
        expect(($this->mine)()['needs'][0]['coming'])->toMatchArray(['by' => 'Grace']);
        ($this->post)("needs/{$needs[0]['id']}/coming")->assertSessionHas('message.kind', 'stopped');
        ($this->post)("needs/{$needs[0]['id']}/done");
        expect(($this->board)()['middle'])->toBe(4)->and(array_sum(($this->board)()['chart']['asked']))->toBe(1);
        // A new one is a new one.
        ($this->my)('needs', ['kind' => 'water']);
        $id = ($this->in)(fn () => PatientNeed::query()->whereNull('done_at')->sole()->id);
        ($this->my)("needs/{$id}/back")->assertSessionHas('message.kind', 'done');
        expect(($this->in)(fn () => PatientNeed::query()->whereNull('done_at')->count()))->toBe(0);
    });

    it('stand in the menu of whoever looks after the patient, or of everybody', function (): void {
        $many = fn (string $of): int => (int) (($this->as)($of)->get('/centre/beds/day')->viewData('page')['props']['beds'] ?? 0);
        [$nurse, $doctor] = [$many(HOSPDAY_NURSE), $many(HOSPDAY_DOCTOR)];
        ($this->my)('needs', ['kind' => 'pain']);
        expect($many(HOSPDAY_NURSE))->toBe($nurse + 1)->and($many(HOSPDAY_DOCTOR))->toBe($doctor + 1);
        ($this->as)(HOSPDAY_NURSE)->post("/centre/stays/{$this->Nomvula}/care/take", ['key' => ($this->key)()]);
        expect($many(HOSPDAY_NURSE))->toBe($nurse + 1)->and($many(HOSPDAY_DOCTOR))->toBe($doctor);
    });
});

describe('meals', function (): void {
    it('are chosen by the patient until the hour, then only by the ward', function (): void {
        $meals = ($this->mine)()['meals'];
        expect($meals)->toHaveCount(2)->and($meals[0])->toMatchArray(['name' => 'Lunch', 'open' => true, 'choice' => null, 'ends' => '2027-09-20 09:00']);
        ($this->my)('meals', ($this->lunchOf)($this->soup))->assertSessionHas('message.kind', 'done');
        expect(($this->list)()[$this->Nomvula])->toMatchArray(['state' => 'dish', 'dish' => 'Soup', 'born' => '1983-02-25', 'late' => false])->and(($this->list)()[$this->Sipho]['state'])->toBe('open');
        $this->travel(61)->minutes();
        ($this->my)('meals', ($this->lunchOf)(null))->assertSessionHas('message.kind', 'stopped');
        ($this->post)('meals', ($this->lunchOf)(null))->assertSessionHas('message.kind', 'done');
        expect(($this->list)()[$this->Nomvula])->toMatchArray(['state' => 'no', 'late' => true]);
        ($this->in)(fn () => expect(FoodChoice::query()->count())->toBe(2)->and(fn () => DB::transaction(fn () => DB::table('food_choices')->delete()))->toThrow(QueryException::class));
    });

    it('stop at a word of the allergies, and never call anything safe', function (): void {
        expect(collect(($this->mine)()['meals'][0]['dishes'])->firstWhere('name', 'Pie')['same'])->toBe(['egg']);
        ($this->my)('meals', ($this->lunchOf)($this->pie))->assertSessionHas('message.kind', 'stopped');
        ($this->post)('meals', ($this->lunchOf)($this->pie))->assertSessionHasErrors('sure');
        ($this->post)('meals', [...($this->lunchOf)($this->pie), 'sure' => true])->assertSessionHasNoErrors();
        $rows = ($this->list)();
        expect($rows[$this->Nomvula])->same->toBe(['egg'])->allergies->toBe([['words' => 'Eggs, and penicillin', 'from' => 'home', 'day' => '2027-09-20']])
            // Nobody wrote anything about him. That is not "none".
            ->and($rows[$this->Sipho]['allergies'])->toBe([]);
    });

    it('stop at once when somebody may not eat, and fit the kind of food', function (): void {
        ($this->my)('meals', ($this->lunchOf)($this->soup));
        ($this->post)('food', ['eats' => false, 'words' => 'Operation at 14:00'])->assertSessionHas('message.kind', 'done');
        expect(($this->list)()[$this->Nomvula]['state'])->toBe('nothing')->and(($this->mine)()['eats'])->toBeFalse();
        ($this->home)()->get('/me/stay/day')->assertDontSee('Operation at');
        ($this->my)('meals', ($this->lunchOf)($this->soup))->assertSessionHas('message.kind', 'stopped');
        ($this->post)('meals', ($this->lunchOf)($this->soup))->assertSessionHas('message.kind', 'stopped');
        $this->travel(1)->minutes();
        ($this->post)('food', ['eats' => true, 'kind' => null]);
        ($this->post)('meals', [...($this->lunchOf)($this->pie), 'sure' => true]);
        $this->travel(1)->minutes();
        ($this->post)('food', ['eats' => true, 'kind' => $this->soft]);
        // What was chosen before does not fit any more. The kitchen must not cook it.
        expect(($this->list)()[$this->Nomvula])->toMatchArray(['state' => 'unfit', 'kind' => 'Soft'])->and(array_column(($this->mine)()['meals'][0]['dishes'], 'name'))->toBe(['Soup']);
        ($this->in)(fn () => expect(fn () => DB::transaction(fn () => DB::table('food_rules')->update(['eats' => true])))->toThrow(QueryException::class));
    });

    it('come from a menu that the hospital writes', function (): void {
        $save = fn (string $path, array $said) => ($this->as)(HOSPDAY_COOK)->post("/centre/beds/menu/{$path}", $said);
        $save('kinds', ['name' => 'soft'])->assertSessionHasErrors('name');
        $save('meals', ['name' => 'Supper', 'at' => '17:30', 'until' => '18:00'])->assertSessionHasErrors('until');
        $save('meals', ['name' => 'Breakfast', 'at' => '07:00', 'until' => '18:00', 'before' => true])->assertSessionHasNoErrors();
        $save('dishes', ['name' => 'Eggs', 'words' => '', 'meals' => [], 'kinds' => [], 'days' => []])->assertSessionHasErrors(['words', 'meals']);
        $breakfast = ($this->in)(fn () => FoodMeal::query()->where('name', 'Breakfast')->sole());
        $save('dishes', ['name' => 'Porridge', 'words' => 'Maize, milk', 'meals' => [$breakfast->id], 'kinds' => [], 'days' => [2]])->assertSessionHasNoErrors();
        $meals = collect(($this->mine)()['meals'])->where('name', 'Breakfast')->values();
        // Tomorrow is Tuesday. The choice ends today at 18:00.
        expect($meals)->toHaveCount(1)->and($meals->first())->toMatchArray(['day' => '2027-09-21', 'ends' => '2027-09-20 18:00', 'open' => true])->and($meals->first()['dishes'])->toHaveCount(1);
        $save('dishes', ['id' => $this->soup, 'name' => 'Soup', 'words' => 'x y z', 'meals' => [$this->lunch], 'kinds' => [], 'days' => [], 'active' => false]);
        ($this->my)('meals', ($this->lunchOf)($this->soup))->assertSessionHas('message.kind', 'stopped');
    });

    it('finds the same word also with an s, and no part of another word', function (): void {
        $dish = new FoodDish(['name' => 'Fishcake', 'words' => 'Potato, nuts and milk']);
        $of = fn (string $words): array => MealDesk::same($dish, [['words' => $words, 'from' => 'home', 'day' => '']]);
        expect($of('Nut'))->toBe(['nut'])->and($of('fish'))->toBe([])->and($of('allergic to all food with MILK'))->toBe(['milk'])->and($of(''))->toBe([]);
    });
});

it('brings questions to the round, and the answer back', function (): void {
    ($this->my)('questions', ['words' => ''])->assertSessionHasErrors('words');
    ($this->my)('questions', ['words' => 'When may I walk alone?']);
    $this->travel(1)->minutes();
    ($this->my)('questions', ['words' => 'May my son bring food?']);
    $round = ($this->as)(HOSPDAY_DOCTOR)->get("/centre/stays/{$this->Nomvula}/round")->viewData('page')['props']['round'];
    expect(array_column($round['questions'], 'words'))->toBe(['When may I walk alone?', 'May my son bring food?']);
    expect(collect(($this->as)(HOSPDAY_DOCTOR)->get('/centre/beds/round')->viewData('page')['props']['round']['rows'])->firstWhere('id', $this->Nomvula)['asks'])->toBe(2);
    [$walk, $food] = array_column($round['questions'], 'id');
    ($this->post)("questions/{$walk}", ['words' => 'Tomorrow'], HOSPDAY_NURSE)->assertForbidden();
    ($this->post)("questions/{$walk}", ['words' => ''], HOSPDAY_DOCTOR)->assertSessionHasErrors('words');
    ($this->post)("questions/{$walk}", ['words' => 'Tomorrow, with a nurse', 'to' => 'round'], HOSPDAY_DOCTOR)->assertRedirect("/centre/stays/{$this->Nomvula}/round");
    ($this->post)("questions/{$walk}", ['words' => 'Again'], HOSPDAY_DOCTOR)->assertSessionHas('message.kind', 'stopped');
    ($this->post)("questions/{$food}", ['talked' => true], HOSPDAY_DOCTOR)->assertSessionHasNoErrors();
    expect(collect(($this->mine)()['questions'])->firstWhere('id', $walk)['answer'])->toMatchArray(['words' => 'Tomorrow, with a nurse', 'by' => 'Dr Zulu'])->and(collect(($this->mine)()['questions'])->firstWhere('id', $food)['answer']['words'])->toBeNull();
    ($this->my)("questions/{$walk}/back")->assertSessionHas('message.kind', 'stopped');
    ($this->in)(fn () => expect(DB::table('round_questions')->pluck('words')->implode(' '))->not->toContain('walk')->and(RoundQuestion::query()->count())->toBe(2));
});

it('opens for nobody else, and ends with the stay', function (): void {
    ($this->my)('needs', ['kind' => 'water'], HOSPDAY_OTHER)->assertNotFound();
    expect(($this->home)(HOSPDAY_OTHER)->get('/me/stay/day')->viewData('page')['props']['page']['rows'])->toBe([]);
    ($this->home)()->post("/me/stay/{$this->link}/day/{$this->Sipho}/needs", ['kind' => 'water', 'key' => ($this->key)()])->assertNotFound();
    ($this->in)(fn () => Stay::query()->whereKey($this->Nomvula)->update(['state' => 'gone', 'way' => 'home', 'ended_at' => now()]));
    ($this->my)('needs', ['kind' => 'water'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->home)()->get('/me/stay/day')->viewData('page')['props']['page']['rows'])->toBe([]);
});

it('has the same steps in both apps, and stands in "my data"', function (): void {
    $phone = function (string $of): string {
        $t = Account::forPhone(Phone::from($of))->createToken('phone');
        $t->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();
        app('auth')->forgetGuards();

        return $t->plainTextToken;
    };
    $this->flushSession()->withToken($phone(HOSPDAY_PATIENT))->postJson("/api/v1/me/stay/{$this->link}/day/{$this->Nomvula}/needs", ['kind' => 'talk', 'key' => ($this->key)()])->assertOk()->assertJsonPath('rows.0.needs.0.kind', 'talk');
    $this->postJson("/api/v1/me/stay/{$this->link}/day/{$this->Nomvula}/questions", ['words' => 'Who comes tonight?', 'key' => ($this->key)()])->assertOk();
    $this->postJson("/api/v1/me/stay/{$this->link}/day/{$this->Nomvula}/meals", [...($this->lunchOf)($this->soup), 'key' => ($this->key)()])->assertOk()->assertJsonPath('rows.0.meals.0.choice.name', 'Soup');
    app('auth')->forgetGuards();
    $base = "/api/v1/centres/{$this->centre->id}";
    $need = $this->withToken($phone(HOSPDAY_NURSE))->getJson("{$base}/patient-day")->assertOk()->json('page.needs.0.id');
    $this->postJson("{$base}/stays/{$this->Nomvula}/day/needs/{$need}/coming")->assertOk()->assertJsonPath('message.kind', 'done');
    $this->getJson("{$base}/stays/{$this->Nomvula}/day")->assertOk()->assertJsonPath('page.questions.0.words', 'Who comes tonight?');
    app('auth')->forgetGuards();
    $this->flushSession()->flushHeaders();
    $data = ($this->home)()->withSession(['signed_in_at' => now()->getTimestamp()])->get('/me/privacy/my-data.json')->assertOk()->json();
    expect($data['day_in_hospital'][0])->questions->toHaveCount(1)->needs->toHaveCount(1)->meals->toHaveCount(1);
});

it('fills a day with made-up people', function (): void {
    $this->artisan('demo:centre', ['phone' => '0821980050', 'name' => 'Demo', '--beds' => '', '--round' => '', '--nurse' => '0821980051', '--day' => '0821980052'])->assertSuccessful();
    $centre = Centre::query()->where('name', 'Demo')->sole();
    $b = at($this, '0821980051', $centre)->get('/centre/beds/day')->assertOk()->viewData('page')['props']['board'];
    expect(collect($b['needs'])->whereNull('done'))->toHaveCount(3)->and(array_sum(array_column($b['people'], 'questions')))->toBe(3)->and($b['middle'])->toBeGreaterThan(0);
    $r = ($this->home)('0821980052')->get('/me/stay/day')->viewData('page')['props']['page']['rows'][0];
    expect($r['allergies'])->toBe(['Egg'])->and(count($r['questions']))->toBe(2)->and($r['nurse'])->toBe('Sister Zanele Mokoena');
    $k = at($this, '0821980050', $centre)->get('/centre/beds/kitchen?day='.now()->addDay()->setTimezone('Africa/Johannesburg')->toDateString())->viewData('page')['props']['list'];
    expect(array_column($k['rows'], 'state'))->toContain('nothing')->toContain('dish')->toContain('open')->toContain('no');
});
