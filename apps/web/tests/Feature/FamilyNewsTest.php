<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\FamilyNews;
use App\Wards\FamilyYes;
use App\Wards\Relative;
use App\Wards\Stay;
use App\Wards\StayPlan;
use App\Wards\Ward;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

const FAMNEWS_OWNER = '0821930001';
const FAMNEWS_NURSE = '0821930002';
const FAMNEWS_CLERK = '0821930003';
const FAMNEWS_PORTER = '0821930004';
const FAMNEWS_PATIENT = '0821930005';
const FAMNEWS_SON = '0821930006';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-06 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', FAMNEWS_OWNER, 'hospital');

    foreach (['wards', 'stay-ahead', 'family-news'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[FAMNEWS_NURSE, 'Grace', ['ward-nurse']], [FAMNEWS_CLERK, 'Busi', ['admissions-clerk']], [FAMNEWS_PORTER, 'Pam', ['porter-cleaning-and-kitchen']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->nurse = StaffMember::query()->get()->firstWhere('name', 'Grace')->id;
        $this->ward = Ward::create(['name' => 'Cancer ward'])->id;
        $this->patient = app(PatientBook::class)->register(new PatientDetails('Nomvula', 'Sibiya', '1983-02-25', 'female', 'none', null, (string) Phone::from(FAMNEWS_PATIENT), 'cash', null, 'yes'), [], 40, $owner)->id;
        $this->stay = Stay::create(['number' => 7, 'patient_id' => $this->patient, 'why' => 'A secret reason', 'state' => 'in', 'asked_by' => $owner->id, 'asked_at' => now()->subDay(), 'in_at' => now()->subDay(), 'key' => (string) str()->uuid()])->id;
        BedTime::create(['stay_id' => $this->stay, 'patient_id' => $this->patient, 'bed_id' => Bed::create(['ward_id' => $this->ward, 'name' => '1'])->id, 'from_at' => now()->subDay(), 'given_by' => $owner->id]);
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/beds');
    $this->path = "/centre/stays/{$this->stay}/family";
    $this->add = fn (array $more = [], string $by = FAMNEWS_NURSE) => ($this->as)($by)->post($this->path, ['name' => 'Themba', 'phone' => FAMNEWS_SON, 'who' => 'son', 'topics' => ['here', 'word'], 'way' => 'paper', 'ground' => 'Folder at the desk', ...$more]);
    $this->son = fn (): object => (object) ($this->in)(fn (): array => Relative::query()->sole()->makeVisible(['code', 'token'])->only(['id', 'code', 'token']));
    $this->tell = fn (array $more = [], string $by = FAMNEWS_NURSE) => ($this->as)($by)->post("{$this->path}/news", ['people' => [($this->son)()->id], 'kind' => 'word', 'words' => 'She slept well', 'read' => true, ...$more]);
    // Somebody outside, with an own browser.
    $this->door = function (string $token, string $code): mixed {
        app('auth')->forgetGuards();
        $this->flushSession();
        $this->get("/family/{$token}")->assertRedirect('/family');

        return $this->from('/family')->post('/family/open', ['code' => $code]);
    };
    $this->read = fn (): ?array => $this->get('/family')->assertOk()->viewData('page')['props']['open'];
    // The patient has the own app connected.
    $this->me = function (): string {
        $person = Account::forPhone(Phone::from(FAMNEWS_PATIENT))->people()->firstOrCreate(['relation' => 'self'], ['first_name' => 'Nomvula', 'last_name' => 'Sibiya', 'birth_date' => '1983-02-25']);

        return CareLink::query()->firstOrCreate(['person_id' => $person->id, 'for_centre_id' => $this->centre->id], ['patient_id' => $this->patient, 'checked_at' => now(), 'sees_all' => true])->id;
    };
});

it('is off until it is turned on, and closes every page when it is turned off', function (): void {
    ($this->add)();
    ($this->tell)();
    $son = ($this->son)();
    ($this->door)($son->token, $son->code)->assertRedirect('/family');
    expect(($this->read)()['news'])->toHaveCount(1);
    Update::query()->whereKey('family-news')->delete();
    app()->forgetScopedInstances();
    expect(($this->read)())->toBeNull();
    ($this->as)(FAMNEWS_NURSE)->get($this->path)->assertNotFound();
    ($this->as)(FAMNEWS_NURSE)->get('/centre/beds/family')->assertNotFound();
    ($this->tell)()->assertNotFound();
    $link = ($this->me)();
    at($this, FAMNEWS_PATIENT)->get('/me/stay/family')->assertInertia(fn (AssertableInertia $p) => $p->where('page.rows', []));
    at($this, FAMNEWS_PATIENT)->post("/me/stay/{$link}/family", ['for' => $this->stay, 'name' => 'Lena', 'phone' => '0821930009', 'topics' => ['here']])->assertNotFound();
});

describe('only with a yes', function (): void {
    it('needs a paper, or who decided for somebody who cannot', function (): void {
        ($this->add)(['way' => ''])->assertSessionHasErrors('way');
        ($this->add)(['way' => 'app'])->assertSessionHasErrors('way');
        ($this->add)(['ground' => ''])->assertSessionHasErrors(['ground' => 'Write where the signed paper lies.']);
        ($this->add)(['way' => 'hospital', 'ground' => ''])->assertSessionHasErrors(['ground' => 'Write who decided it, and why the patient cannot.']);
        ($this->add)(['topics' => []])->assertSessionHasErrors('topics');
        ($this->add)(['phone' => '12'])->assertSessionHasErrors('phone');
        ($this->add)(by: FAMNEWS_PORTER)->assertForbidden();
        expect(($this->in)(fn (): int => Relative::query()->count()))->toBe(0);
        ($this->add)(by: FAMNEWS_CLERK)->assertSessionHas('message.kind', 'done');
        ($this->add)()->assertSessionHas('message.kind', 'stopped');
        ($this->in)(function (): void {
            expect(FamilyYes::query()->sole())->yes->toBeTrue()->words->toBe('Folder at the desk')->and(DB::table('family_people')->value('name'))->not->toContain('Themba')->and(DB::table('family_people')->value('code'))->not->toBe(Relative::query()->sole()->code);
        });
    });

    it('is refused by the database without a ground, and nobody changes an old answer', function (): void {
        ($this->add)();
        $id = ($this->son)()->id;
        $write = fn (array $row) => fn () => ($this->in)(fn () => FamilyYes::create(['relative_id' => $id, 'yes' => true, 'topics' => ['here'], 'way' => 'paper', 'words' => 'x', 'made_by' => $this->nurse, ...$row]));
        expect($write(['words' => null]))->toThrow(QueryException::class)->and($write(['way' => 'app']))->toThrow(QueryException::class)->and($write(['topics' => []]))->toThrow(QueryException::class)
            ->and(fn () => ($this->in)(fn () => DB::table('family_yeses')->update(['yes' => false])))->toThrow(QueryException::class)->and(fn () => ($this->in)(fn () => DB::table('family_news')->delete()))->toThrow(QueryException::class);
    });

    it('tells nobody anything that was not in the yes', function (): void {
        ($this->add)();
        ($this->tell)(['kind' => 'home'])->assertSessionHas('message.kind', 'stopped');
        ($this->tell)(['read' => false])->assertSessionHasErrors('read');
        ($this->tell)(['words' => ''])->assertSessionHasErrors('words');
        ($this->tell)(['people' => [(string) str()->uuid()]])->assertSessionHas('message.kind', 'stopped');
        ($this->tell)(by: FAMNEWS_CLERK)->assertForbidden();
        expect(($this->in)(fn (): int => FamilyNews::query()->count() + CentreMessage::query()->where('template', 'family_news')->count()))->toBe(0);
        ($this->tell)()->assertSessionHas('message.kind', 'done');
    });

    it('is taken back at once, also for a page that is open now', function (): void {
        ($this->add)();
        ($this->tell)();
        $son = ($this->son)();
        ($this->door)($son->token, $son->code);
        expect(($this->read)())->not->toBeNull();
        $outside = session()->all();
        ($this->as)(FAMNEWS_CLERK)->post("{$this->path}/{$son->id}/no")->assertSessionHas('message.kind', 'done');
        app('auth')->forgetGuards();
        $this->flushSession();
        expect($this->withSession($outside)->get('/family')->viewData('page')['props']['open'])->toBeNull();
        ($this->tell)()->assertSessionHas('message.kind', 'stopped');
        ($this->door)($son->token, $son->code)->assertSessionHas('message.kind', 'stopped');
        // Yes again: the old link and the old code stay dead.
        ($this->as)(FAMNEWS_CLERK)->post("{$this->path}/{$son->id}/yes", ['topics' => ['here'], 'way' => 'paper', 'ground' => 'A second paper'])->assertSessionHas('message.kind', 'done');
        ($this->door)($son->token, $son->code)->assertSessionHas('message.kind', 'stopped');
        $new = ($this->son)();
        ($this->door)($new->token, $new->code);
        // The word from before does not belong to this yes.
        expect(($this->read)()['news'])->toBe([]);
    });
});

describe('the message', function (): void {
    it('says that there is news, and nothing about anybody', function (): void {
        ($this->add)();
        ($this->tell)();
        [$to, $text] = ($this->in)(function (): array {
            $m = CentreMessage::query()->where('template', 'family_news')->sole();

            return [$m->phone, (string) json_encode($m->values)];
        });
        expect($to)->toBe((string) Phone::from(FAMNEWS_SON))->and($text)->not->toContain('Nomvula')->not->toContain('slept')->not->toContain('Cancer')->not->toContain(($this->son)()->code)->toContain(($this->son)()->token);
        ($this->in)(fn () => expect(Activity::query()->where('action', 'family.told')->sole()->patient_id)->toBe($this->patient));
    });

    it('is not possible after the stay, and never after a death', function (): void {
        ($this->add)();
        ($this->tell)();
        $son = ($this->son)();
        $end = fn (string $way) => ($this->in)(fn () => Stay::query()->whereKey($this->stay)->update(['state' => 'gone', 'way' => $way, 'ended_at' => now()]));
        $end('home');
        ($this->tell)()->assertSessionHas('message.kind', 'stopped');
        ($this->door)($son->token, $son->code);
        expect(($this->read)())->not->toBeNull()->and(($this->read)()['visits'])->toBeNull();
        $this->travel(3)->days();
        ($this->door)($son->token, $son->code)->assertSessionHas('message.kind', 'stopped');
        $this->travelBack();
        $this->travelTo(new DateTimeImmutable('2027-09-06 10:00', new DateTimeZone('Africa/Johannesburg')));
        $end('died');
        ($this->door)($son->token, $son->code)->assertSessionHas('message.kind', 'stopped');
        expect(($this->read)())->toBeNull();
    });
});

describe('the page of the family', function (): void {
    beforeEach(function (): void {
        ($this->add)();
        ($this->tell)();
    });

    it('says nothing before the code, not even that somebody is here', function (): void {
        $son = ($this->son)();
        app('auth')->forgetGuards();
        $this->flushSession();
        $this->get("/family/{$son->token}")->assertRedirect('/family');
        $known = $this->get('/family')->assertDontSee('Hillside')->assertDontSee('Nomvula')->assertHeader('Referrer-Policy', 'no-referrer')->viewData('page')['props'];
        $this->flushSession();
        $this->get('/family/'.str_repeat('a', 40));
        $unknown = $this->get('/family')->viewData('page')['props'];
        expect($known['open'])->toBeNull()->and($unknown['open'])->toBeNull();
    });

    it('shows the first name, the words, and no ward', function (): void {
        ($this->as)(FAMNEWS_OWNER)->post('/centre/beds/family/times', ['ward' => $this->ward, 'hours' => [['days' => [1, 2], 'from' => '15:00', 'until' => '16:00']], 'people' => 2, 'words' => 'Main door'])->assertSessionHas('message.kind', 'done');
        $son = ($this->son)();
        ($this->door)($son->token, implode(' ', str_split($son->code, 3)));
        $page = ($this->read)();
        expect($page['patient'])->toBe('Nomvula')->and($page['news'][0])->toMatchArray(['kind' => 'word', 'words' => 'She slept well'])->and($page['visits']['hours'])->toBe([['days' => [1, 2], 'from' => '15:00', 'until' => '16:00']])
            ->and((string) json_encode($page))->not->toContain('Cancer')->not->toContain('Sibiya')->not->toContain('secret');
        $this->travel(31)->minutes();
        expect(($this->read)())->toBeNull();
    });

    it('closes after five wrong codes, and opens with a new one', function (): void {
        $son = ($this->son)();
        $wrong = $son->code === '111111' ? '222222' : '111111';

        foreach (range(1, 5) as $n) {
            ($this->door)($son->token, $wrong)->assertSessionHas('message.kind', 'stopped');
        }

        ($this->door)($son->token, $son->code)->assertSessionHas('message.kind', 'stopped');
        ($this->tell)()->assertSessionHas('message.kind', 'stopped');
        ($this->as)(FAMNEWS_NURSE)->get('/centre/beds/family')->assertInertia(fn (AssertableInertia $p) => $p->where('news.rows.0.stopped', 1));
        ($this->as)(FAMNEWS_NURSE)->post("{$this->path}/{$son->id}/code")->assertSessionHas('message.kind', 'done');
        $new = ($this->son)();
        expect($new->token)->not->toBe($son->token);
        ($this->door)($new->token, $new->code);
        expect(($this->read)()['news'])->toHaveCount(1);
    });
});

describe('the patient', function (): void {
    it('decides in the own app, changes it, and takes it back', function (): void {
        $link = ($this->me)();
        $as = fn () => at($this, FAMNEWS_PATIENT)->from('/me/stay/family');
        $as()->get('/me')->assertInertia(fn (AssertableInertia $p) => $p->where('inside', 0));
        $as()->post("/me/stay/{$link}/family", ['for' => $this->stay, 'name' => 'Themba', 'phone' => FAMNEWS_SON, 'who' => 'son', 'topics' => []])->assertSessionHasErrors('topics');
        $as()->post("/me/stay/{$link}/family", ['for' => $this->stay, 'name' => 'Themba', 'phone' => FAMNEWS_SON, 'who' => 'son', 'topics' => ['word']])->assertSessionHas('message.kind', 'done');
        $page = fn (): array => $as()->get('/me/stay/family')->assertOk()->viewData('page')['props']['page']['rows'][0]['people'][0];
        expect($page())->toMatchArray(['yes' => true, 'topics' => ['word'], 'way' => 'app'])->and($page()['code'])->toHaveLength(6);
        ($this->tell)()->assertSessionHas('message.kind', 'done');
        // The patient reads what was told.
        expect($page()['told'][0]['words'])->toBe('She slept well');
        $id = ($this->son)()->id;
        $as()->post("/me/stay/{$link}/family/{$id}", ['topics' => ['here', 'home']]);
        ($this->tell)()->assertSessionHas('message.kind', 'stopped');
        $as()->post("/me/stay/{$link}/family/{$id}/stop");
        expect($page())->toMatchArray(['yes' => false, 'code' => null]);
        $as()->get('/me')->assertInertia(fn (AssertableInertia $p) => $p->where('inside', 0));
        $as()->withSession(['signed_in_at' => now()->getTimestamp()])->get('/me/privacy/my-data.json')->assertOk()->assertSee('Themba')->assertSee('She slept well');
    });

    it('can do it at home before the day, and it goes along', function (): void {
        ($this->in)(fn () => Stay::query()->whereKey($this->stay)->update(['state' => 'gone', 'way' => 'home', 'ended_at' => now()]));
        ($this->in)(fn () => BedTime::query()->update(['until_at' => now()]));
        $plan = ($this->in)(fn (): string => StayPlan::create(['patient_id' => $this->patient, 'day' => '2027-09-06', 'why' => 'Planned', 'made_by' => $this->nurse, 'key' => (string) str()->uuid()])->id);
        $link = ($this->me)();
        at($this, FAMNEWS_PATIENT)->post("/me/stay/{$link}/family", ['for' => $plan, 'name' => 'Themba', 'phone' => FAMNEWS_SON, 'topics' => ['here']])->assertSessionHas('message.kind', 'done');
        at($this, FAMNEWS_PATIENT)->get('/me')->assertInertia(fn (AssertableInertia $p) => $p->where('inside', null));
        ($this->as)(FAMNEWS_CLERK)->post("/centre/coming/{$plan}/here");
        ($this->in)(fn () => expect(Relative::query()->sole()->stay_id)->toBe(StayPlan::query()->whereKey($plan)->value('stay_id'))->not->toBeNull());
    });

    it('reaches only the own people, also in the app', function (): void {
        $link = ($this->me)();
        ($this->add)();
        $id = ($this->son)()->id;
        at($this, '0821930077')->post("/me/stay/{$link}/family/{$id}/stop")->assertNotFound();
        app('auth')->forgetGuards();
        $phone = function (string $of): string {
            $t = Account::forPhone(Phone::from($of))->createToken('phone');
            $t->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();
            app('auth')->forgetGuards();

            return $t->plainTextToken;
        };
        $token = $phone(FAMNEWS_PATIENT);
        $this->flushSession()->withToken($token)->getJson('/api/v1/me/stay/family')->assertOk()->assertJsonPath('rows.0.people.0.name', 'Themba')->assertJsonPath('rows.0.people.0.way', 'paper');
        $this->withToken($token)->postJson("/api/v1/me/stay/{$link}/family/{$id}/stop")->assertOk()->assertJsonPath('rows.0.people.0.yes', false);
        app('auth')->forgetGuards();
        $this->withToken($phone('0821930077'))->postJson("/api/v1/me/stay/{$link}/family/{$id}", ['topics' => ['here']])->assertNotFound();
    });
});

describe('when people may visit', function (): void {
    beforeEach(function (): void {
        $this->times = fn (array $more = [], string $by = FAMNEWS_OWNER) => ($this->as)($by)->post('/centre/beds/family/times', ['ward' => null, 'hours' => [['days' => [7, 1], 'from' => '15:00', 'until' => '16:00']], 'people' => '', 'words' => '', ...$more]);
        $this->visits = fn (): ?array => ($this->as)(FAMNEWS_NURSE)->get($this->path)->viewData('page')['props']['news']['visits'];
    });

    it('is written by the hospital, for all wards or for one', function (): void {
        expect(($this->visits)())->toBeNull();
        ($this->times)(by: FAMNEWS_NURSE)->assertForbidden();
        ($this->times)(['hours' => [['days' => [1], 'from' => '16:00', 'until' => '15:00']]])->assertSessionHasErrors('hours.0.until');
        ($this->times)(['hours' => [['days' => [], 'from' => '15:00', 'until' => '16:00']]])->assertSessionHasErrors('hours.0.days');
        // Two times on the same day are allowed.
        ($this->times)(['hours' => [['days' => [7, 1, 1], 'from' => '15:00', 'until' => '16:00'], ['days' => [1], 'from' => '18:00', 'until' => '19:00']]])->assertSessionHas('message.kind', 'done');
        expect(array_column(($this->visits)()['hours'], 'days'))->toBe([[1, 7], [1]]);
        ($this->times)(['ward' => $this->ward, 'hours' => [], 'words' => 'Ask first']);
        expect(($this->visits)())->toMatchArray(['hours' => [], 'words' => 'Ask first']);
        // Emptied: this ward goes with the others again.
        ($this->times)(['ward' => $this->ward, 'hours' => [], 'words' => '']);
        expect(($this->visits)()['hours'][0]['from'])->toBe('15:00');
    });

    it('has days that are different, for two weeks ahead', function (): void {
        $break = fn (array $more = []) => ($this->as)(FAMNEWS_OWNER)->post('/centre/beds/family/breaks', ['ward' => null, 'from' => '2027-09-08', 'until' => '2027-09-09', 'words' => 'We paint', ...$more]);
        $break(['until' => '2027-09-07'])->assertSessionHas('message.kind', 'stopped');
        $break(['from' => '2027-09-01', 'until' => '2027-09-02'])->assertSessionHas('message.kind', 'stopped');
        $break();
        $break(['from' => '2027-10-20', 'until' => '2027-10-21', 'words' => 'Later']);
        expect(array_column(($this->visits)()['breaks'], 'words'))->toBe(['We paint']);
        $id = ($this->in)(fn (): string => (string) DB::table('visit_breaks')->where('words', 'We paint')->value('id'));
        ($this->as)(FAMNEWS_OWNER)->post("/centre/beds/family/breaks/{$id}/off");
        expect(($this->visits)())->toBeNull();
    });
});

it('has a demo', function (): void {
    $this->artisan('demo:centre', ['phone' => '0821930099', 'name' => 'Demo hospital', '--beds' => '', '--coming' => '', '--news' => '0821930098'])->assertSuccessful();
    $demo = Centre::query()->where('name', 'Demo hospital')->sole();
    at($this, '0821930099', $demo)->get('/centre/beds/family')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('news.times', 2)->has('news.breaks', 1)->where('news.chart.told', fn ($all): bool => collect($all)->sum() === 5));
});
