<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Privacy\MyData;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Stay;
use App\Wards\StayAnswer;
use App\Wards\StayCost;
use App\Wards\StayPlan;
use App\Wards\Ward;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

const SAH_OWNER = '0821880001';
const SAH_CLERK = '0821880002';
const SAH_NURSE = '0821880003';
const SAH_PORTER = '0821880004';
const SAH_PATIENT = '0821880005';
const SAH_STRANGER = '0821880006';

beforeEach(function (): void {
    config(['platform.demo' => true]);
    // A Monday morning.
    $this->travelTo(new DateTimeImmutable('2027-09-06 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', SAH_OWNER, 'hospital');

    foreach (['wards', 'stay-ahead'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();
        $owner->update(['roles' => ['centre-owner', 'doctor-and-solo-gp']]);

        foreach ([[SAH_CLERK, 'Busi', ['admissions-clerk']], [SAH_NURSE, 'Grace', ['ward-nurse']], [SAH_PORTER, 'Pam', ['porter-cleaning-and-kitchen']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        Ward::create(['name' => 'Ward A']);
    });
    $this->file = function (string $first, string $born, string $relation = 'self', string $phone = SAH_PATIENT): CareLink {
        $id = ($this->in)(fn (): string => app(PatientBook::class)->register(new PatientDetails($first, 'Sibiya', $born, 'female', 'none', null, (string) Phone::from($phone), 'cash', null, 'yes'), [], 40, StaffMember::query()->oldest()->orderBy('id')->firstOrFail())->id);
        $person = Account::forPhone(Phone::from($phone))->people()->create(['first_name' => $first, 'last_name' => 'Sibiya', 'birth_date' => $born, 'relation' => $relation]);

        return CareLink::create(['person_id' => $person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $id, 'checked_at' => now(), 'sees_all' => true]);
    };
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/beds/coming');
    $this->plan = fn (string $patient, string $day = '2027-09-09', array $more = [], string $by = SAH_OWNER) => ($this->as)($by)->post('/centre/beds/coming', ['patient' => $patient, 'day' => $day, 'time' => '07:30', 'nights' => 2, 'why' => 'A secret reason', 'key' => (string) str()->uuid(), ...$more]);
    $this->id = fn (): string => ($this->in)(fn (): string => StayPlan::query()->latest()->orderByDesc('id')->firstOrFail()->id);
    $this->paper = fn (string $title, array $more = []) => ($this->as)(SAH_OWNER)->post('/centre/beds/papers', ['title' => $title, 'body' => 'The words of this paper.', 'no' => 'You can still come.', ...$more]);
    $this->mine = fn (string $phone = SAH_PATIENT): array => at($this, $phone)->get('/me/stay')->assertOk()->viewData('page')['props']['page']['rows'];
    $this->do = fn (CareLink $link, string $step, array $said, string $phone = SAH_PATIENT) => at($this, $phone)->from('/me/stay')->post("/me/stay/{$link->id}/".($this->id)()."/{$step}", $said);
    $this->form = ['medicines' => 'Tablet A', 'allergies' => 'Nuts', 'more' => '', 'callName' => 'Thandi', 'callPhone' => '082 111 2222', 'callWho' => 'Sister', 'food' => 'No meat', 'help' => ''];
    $this->board = fn (string $by = SAH_CLERK): array => ($this->as)($by)->get('/centre/beds/coming')->assertOk()->viewData('page')['props']['board'];
    $this->open = fn (string $by): array => ($this->as)($by)->get('/centre/coming/'.($this->id)())->assertOk()->viewData('page')['props']['plan'];
});

it('is gone when it is off, or when the beds are off', function (string $key): void {
    $link = ($this->file)('Nomvula', '1983-02-25');
    ($this->plan)($link->patient_id)->assertSessionHas('message.kind', 'done');
    expect(($this->mine)())->toHaveCount(1);
    Update::query()->where('key', $key)->delete();
    app()->forgetScopedInstances();

    foreach (['beds/coming', 'beds/coming/new', 'beds/papers', 'coming/'.($this->id)()] as $path) {
        ($this->as)(SAH_OWNER)->get("/centre/{$path}")->assertNotFound();
    }

    expect(($this->mine)())->toBe([])->and(at($this, SAH_PATIENT)->get('/me')->viewData('page')['props']['stay'])->toBeNull();
    ($this->do)($link, 'form', $this->form)->assertNotFound();
})->with(['wards', 'stay-ahead']);

it('plans a day, finds the patient, and asks to prepare without a word about the illness', function (): void {
    $link = ($this->file)('Nomvula', '1983-02-25');
    ($this->as)(SAH_NURSE)->get('/centre/beds/coming/new')->assertForbidden();
    expect(($this->as)(SAH_CLERK)->get('/centre/beds/coming/new?find=Sibiya')->viewData('page')['props']['page']['found'][0]['name'])->toBe('Nomvula Sibiya');
    ($this->plan)($link->patient_id, '2027-09-05')->assertSessionHas('message.kind', 'stopped');
    ($this->plan)($link->patient_id, '2028-10-05')->assertSessionHas('message.kind', 'stopped');
    ($this->plan)($link->patient_id, more: ['why' => ''])->assertSessionHasErrors('why');
    $key = (string) str()->uuid();
    ($this->plan)($link->patient_id, more: ['key' => $key], by: SAH_CLERK)->assertSessionHas('message.text', 'The patient gets a message to prepare at home.');
    // Tapped twice, and planned twice.
    ($this->plan)($link->patient_id, more: ['key' => $key]);
    ($this->plan)($link->patient_id)->assertSessionHas('message.kind', 'stopped');
    expect(($this->in)(fn (): int => StayPlan::query()->count()))->toBe(1)->and(DB::table('stay_plans')->value('why') ?? '')->not->toContain('secret');
    $letters = ($this->in)(fn (): array => CentreMessage::query()->where('template', 'like', 'stay_%')->get()->map(fn (CentreMessage $m): array => [$m->template, (string) json_encode($m->values)])->all());
    expect($letters)->toHaveCount(1)->and($letters[0][0])->toBe('stay_prepare')->and($letters[0][1])->not->toContain('secret')->toContain('Thu 9 Sep');
});

it('says when no message can go out', function (): void {
    $link = ($this->file)('Nomvula', '1983-02-25');
    ($this->in)(fn () => Patient::query()->update(['messages' => 'no']));
    ($this->plan)($link->patient_id)->assertSessionHas('message.text', 'No message went out: Nomvula has not said yes to reminders.');
});

it('is prepared by the patient, and the hospital sees who is ready', function (): void {
    ($this->paper)('House rules')->assertSessionHas('message.kind', 'done');
    ($this->paper)('Who may know', ['no' => ''])->assertSessionHasErrors('no');
    ($this->paper)('Who may know');
    ($this->as)(SAH_OWNER)->post('/centre/beds/things', ['words' => 'Your ID'])->assertSessionHas('message.kind', 'done');
    ($this->as)(SAH_OWNER)->post('/centre/beds/things', ['words' => 'your id'])->assertSessionHas('message.kind', 'stopped');
    $link = ($this->file)('Nomvula', '1983-02-25');
    ($this->plan)($link->patient_id);
    $row = ($this->mine)()[0];
    expect($row)->toMatchArray(['day' => '2027-09-09', 'days' => 3, 'time' => '07:30', 'ready' => false, 'form' => false, 'cost' => null])->and(json_encode($row))->not->toContain('secret')->and(at($this, SAH_PATIENT)->get('/me')->viewData('page')['props']['stay'])->toBe(1);
    ($this->do)($link, 'form', [...$this->form, 'callPhone' => ''])->assertSessionHasErrors('callPhone');
    ($this->do)($link, 'form', $this->form)->assertSessionHas('message.kind', 'done');
    [$a, $b] = array_column($row['papers'], 'id');
    ($this->do)($link, "papers/{$a}", ['yes' => true])->assertSessionHas('message.title', 'You said yes');
    expect(($this->board)()['rows'][0])->toMatchArray(['form' => true, 'papers' => 1, 'no' => 0, 'ready' => false]);
    // A no is an answer, and the hospital sees it.
    ($this->do)($link, "papers/{$b}", ['yes' => false])->assertSessionHas('message.title', 'You said no');
    expect(($this->board)()['rows'][0])->toMatchArray(['papers' => 0, 'no' => 1, 'ready' => true, 'inApp' => true]);
    ($this->do)($link, "papers/{$b}", ['yes' => true]);
    // Tapped twice.
    ($this->do)($link, "papers/{$b}", ['yes' => true]);
    expect(($this->in)(fn (): array => StayAnswer::query()->orderBy('id')->get()->map(fn (StayAnswer $x): array => [$x->answer, $x->by])->all()))->toBe([[true, 'Nomvula Sibiya'], [false, 'Nomvula Sibiya'], [true, 'Nomvula Sibiya']]);
    ($this->do)($link, 'packed', ['things' => [$row['things'][0]['id'], (string) str()->uuid()]]);
    expect(($this->mine)()[0]['things'][0]['packed'])->toBeTrue()->and(($this->mine)()[0]['ready'])->toBeTrue()->and(at($this, SAH_PATIENT)->get('/me')->viewData('page')['props']['stay'])->toBe(0);
    expect(DB::table('stay_forms')->value('health') ?? '')->not->toContain('Tablet');
});

it('shows medicines and the reason only to people who treat', function (): void {
    $link = ($this->file)('Nomvula', '1983-02-25');
    ($this->plan)($link->patient_id);
    ($this->do)($link, 'form', $this->form);
    expect(($this->open)(SAH_NURSE))->toMatchArray(['why' => 'A secret reason'])->and(($this->open)(SAH_NURSE)['health']['medicines'])->toBe('Tablet A');
    $clerk = ($this->open)(SAH_CLERK);
    expect($clerk['why'])->toBeNull()->and($clerk['health'])->toBeNull()->and($clerk['about']['callName'])->toBe('Thandi');
    ($this->as)(SAH_PORTER)->get('/centre/beds/coming')->assertForbidden();
    ($this->as)(SAH_PORTER)->get('/centre/coming/'.($this->id)())->assertForbidden();
});

it('asks again when the words of a paper change, and keeps the old answer with the old words', function (): void {
    ($this->paper)('House rules');
    $link = ($this->file)('Nomvula', '1983-02-25');
    ($this->plan)($link->patient_id);
    $old = ($this->mine)()[0]['papers'][0]['id'];
    ($this->do)($link, "papers/{$old}", ['yes' => true]);
    ($this->paper)('House rules', ['id' => $old, 'body' => 'Quite other words now.']);
    expect(($this->mine)()[0]['papers'][0])->toMatchArray(['body' => 'Quite other words now.', 'answer' => null]);
    // The page of the patient was still open with the old words.
    ($this->do)($link, "papers/{$old}", ['yes' => true])->assertSessionHas('message.kind', 'stopped');
    $answers = ($this->open)(SAH_CLERK)['answers'];
    expect($answers)->toHaveCount(2)->and($answers[0])->toMatchArray(['old' => false, 'answer' => null])->and($answers[1])->toMatchArray(['old' => true, 'answer' => true, 'body' => 'The words of this paper.']);
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::table('stay_answers')->update(['answer' => false]))))->toThrow(QueryException::class);
});

it('tells the cost as an estimate, and keeps what was told before', function (): void {
    $link = ($this->file)('Nomvula', '1983-02-25');
    ($this->plan)($link->patient_id);
    $cost = fn (string $total, string $least, string $most, string $by = SAH_CLERK) => ($this->as)($by)->post('/centre/coming/'.($this->id)().'/cost', ['total' => $total, 'least' => $least, 'most' => $most, 'words' => 'Medicine to take home']);
    $cost('1000', '0', '500', SAH_NURSE)->assertForbidden();
    $cost('much', '0', '500')->assertSessionHasErrors('total');
    $cost('1000', '600', '500')->assertSessionHas('message.kind', 'stopped');
    $cost('1000', '0', '1000.01')->assertSessionHas('message.kind', 'stopped');
    $cost('1000', '0', '500')->assertSessionHas('message.kind', 'done');
    $cost('1200', '100', '700');
    expect(($this->mine)()[0]['cost'])->toMatchArray(['total' => 120_000, 'least' => 10_000, 'most' => 70_000, 'words' => 'Medicine to take home'])->and(array_column(($this->open)(SAH_CLERK)['costs'], 'total'))->toBe([120_000, 100_000]);
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => StayCost::query()->update(['total_cents' => 1]))))->toThrow(QueryException::class);
});

it('is only for the patient, and for the parent of a young child', function (): void {
    $me = ($this->file)('Nomvula', '1983-02-25');
    $child = ($this->file)('Ayanda', '2022-05-05', 'child');
    $teen = ($this->file)('Zola', '2013-05-05', 'child');
    $mother = ($this->file)('Gogo', '1950-05-05', 'parent');

    foreach ([$me, $child, $teen, $mother] as $link) {
        ($this->plan)($link->patient_id);
    }

    expect(array_column(($this->mine)(), 'who'))->toEqualCanonicalizing(['Nomvula', 'Ayanda']);
    ($this->paper)('House rules');
    $rows = collect(($this->mine)())->keyBy('who');
    $path = fn (CareLink $l, string $id, string $paper): string => "/me/stay/{$l->id}/{$id}/papers/{$paper}";
    at($this, SAH_PATIENT)->post($path($child, $rows['Ayanda']['id'], $rows['Ayanda']['papers'][0]['id']), ['yes' => true]);
    expect(($this->in)(fn (): string => StayAnswer::query()->sole()->by))->toBe('Nomvula Sibiya, for Ayanda');
    // Another account, a link of another person, and a file without a code from the desk.
    at($this, SAH_STRANGER)->post($path($child, $rows['Ayanda']['id'], $rows['Ayanda']['papers'][0]['id']), ['yes' => true])->assertNotFound();
    at($this, SAH_PATIENT)->post($path($me, $rows['Ayanda']['id'], $rows['Ayanda']['papers'][0]['id']), ['yes' => true])->assertNotFound();
    $me->update(['sees_all' => false]);
    expect(array_column(($this->mine)(), 'who'))->toBe(['Ayanda'])->and(collect(($this->board)()['rows'])->where('inApp', true))->toHaveCount(1);
});

it('moves a day and calls it off, and the patient hears of it', function (): void {
    $link = ($this->file)('Nomvula', '1983-02-25');
    ($this->plan)($link->patient_id);
    $id = ($this->id)();
    ($this->as)(SAH_CLERK)->post("/centre/coming/{$id}/day", ['day' => '2027-09-14', 'time' => '09:00'])->assertSessionHas('message.text', 'The patient gets a message.');
    expect(($this->mine)()[0])->toMatchArray(['day' => '2027-09-14', 'time' => '09:00']);
    ($this->as)(SAH_CLERK)->post("/centre/coming/{$id}/off", ['why' => 'x'])->assertSessionHasErrors('why');
    ($this->as)(SAH_CLERK)->post("/centre/coming/{$id}/off", ['why' => 'The doctor is ill'])->assertSessionHas('message.kind', 'done');
    ($this->as)(SAH_CLERK)->post("/centre/coming/{$id}/off", ['why' => 'The doctor is ill'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->mine)()[0]['state'])->toBe('off')->and(json_encode(($this->mine)()))->not->toContain('is ill')->and(at($this, SAH_PATIENT)->get('/me')->viewData('page')['props']['stay'])->toBeNull();
    ($this->do)($link, 'form', $this->form)->assertSessionHas('message.kind', 'stopped');
    expect(($this->in)(fn (): array => CentreMessage::query()->where('template', 'like', 'stay_%')->get()->pluck('template')->sort()->values()->all()))->toBe(['stay_changed', 'stay_changed', 'stay_prepare']);
});

it('becomes a stay when the person comes, on the day and not before', function (): void {
    $link = ($this->file)('Nomvula', '1983-02-25');
    ($this->plan)($link->patient_id, more: ['ward' => ($this->in)(fn (): string => Ward::query()->sole()->id)]);
    $id = ($this->id)();
    $here = fn () => ($this->as)(SAH_CLERK)->post("/centre/coming/{$id}/here");
    $here()->assertSessionHas('message.kind', 'stopped');
    $this->travel(3)->days();
    $here()->assertSessionHas('message.kind', 'done');
    $here()->assertSessionHas('message.kind', 'stopped');
    [$stay, $why] = ($this->in)(function (): array {
        $s = Stay::query()->sole();

        return [$s, $s->why];
    });
    expect($stay->state)->toBe('asked')->and($stay->visit_id)->toBeNull()->and($why)->toBe('A secret reason')->and(($this->mine)())->toBe([])->and(($this->board)()['rows'])->toBe([]);
    expect(($this->as)(SAH_NURSE)->get("/centre/stays/{$stay->id}")->viewData('page')['props']['stay']['coming'])->toBe($id);
});

it('reminds once, three days before, and only who is not ready', function (): void {
    $late = ($this->file)('Nomvula', '1983-02-25');
    ($this->plan)($late->patient_id, '2027-09-13');
    $count = fn (): int => ($this->in)(fn (): int => CentreMessage::query()->where('template', 'stay_reminder')->count());
    $this->travel(3)->days();
    Artisan::call('stays:remind');
    expect($count())->toBe(0);
    $this->travel(1)->days();
    Artisan::call('stays:remind');
    Artisan::call('stays:remind');
    expect($count())->toBe(1);
    // A new day, a new reminder. But not when everything is done.
    ($this->as)(SAH_CLERK)->post('/centre/coming/'.($this->id)().'/day', ['day' => '2027-09-12']);
    ($this->do)($late, 'form', $this->form);
    Artisan::call('stays:remind');
    expect($count())->toBe(1);
    ($this->paper)('House rules');
    Artisan::call('stays:remind');
    expect($count())->toBe(2);
});

it('works in the app with the same answers, and stands in the download', function (): void {
    ($this->paper)('House rules');
    $link = ($this->file)('Nomvula', '1983-02-25');
    ($this->plan)($link->patient_id);
    $account = Account::forPhone(Phone::from(SAH_PATIENT));
    $token = ['Authorization' => 'Bearer '.$account->createToken('phone', ['app'], now()->addDays(90))->plainTextToken];
    app('auth')->forgetGuards();
    $this->withHeaders($token)->postJson('/api/v1/me/door', ['birth_date' => '1983-02-25'])->assertOk();
    $row = $this->withHeaders($token)->getJson('/api/v1/me/stay')->assertOk()->json('rows.0');
    $path = "/api/v1/me/stay/{$link->id}/{$row['id']}";
    $this->withHeaders($token)->postJson("{$path}/form", $this->form)->assertOk()->assertJsonPath('rows.0.form', true);
    $this->withHeaders($token)->postJson("{$path}/papers/{$row['papers'][0]['id']}", ['yes' => false])->assertOk()->assertJsonPath('rows.0.papers.0.answer', false)->assertJsonPath('rows.0.ready', true);
    expect(json_encode(app(MyData::class)->collect($account)['hospital']))->toContain('House rules')->toContain('Tablet A')->not->toContain('secret');
});

it('has people who come soon for a demo', function (): void {
    $this->artisan('demo:centre', ['phone' => '0821880099', 'name' => 'Demo hospital', '--beds' => '', '--coming' => '0821880098'])->assertSuccessful();
    $centre = Centre::query()->where('name', 'Demo hospital')->sole();
    $board = at($this, '0821880099', $centre)->get('/centre/beds/coming')->assertOk()->viewData('page')['props']['board'];
    expect($board['rows'])->toHaveCount(5)->and(collect($board['rows'])->where('ready', true))->toHaveCount(2)->and($board['papers'])->toBe(2);
    expect(($this->mine)('0821880098')[0]['cost']['most'])->toBe(410_000);
});
