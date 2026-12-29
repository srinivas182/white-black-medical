<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\FollowUps\FollowDesk;
use App\FollowUps\FollowUp;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\AdmissionDesk;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\CaseAsk;
use App\Wards\CaseDesk;
use App\Wards\CasePaper;
use App\Wards\Stay;
use App\Wards\StayItem;
use App\Wards\StayList;
use App\Wards\StayListPrice;
use App\Wards\StayPermission;
use App\Wards\Ward;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

const SCASE_OWNER = '0821950001';
const SCASE_CASES = '0821950002';
const SCASE_DOCTOR = '0821950003';
const SCASE_NURSE = '0821950004';
const SCASE_PATIENT = '0821950005';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-20 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', SCASE_OWNER, 'hospital');

    foreach (['wards', 'stay-ahead', 'admissions', 'stay-prices', 'stay-cases', 'follow-ups'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[SCASE_CASES, 'Carl', ['case-manager']], [SCASE_DOCTOR, 'Dr Zulu', ['ward-doctor']], [SCASE_NURSE, 'Grace', ['ward-nurse']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->doctor = StaffMember::query()->get()->firstWhere('name', 'Dr Zulu')->id;
        [$this->wardA, $this->wardB] = [Ward::create(['name' => 'Ward A'])->id, Ward::create(['name' => 'Ward B'])->id];
        [$this->bedA, $this->bedB] = [Bed::create(['ward_id' => $this->wardA, 'name' => '1'])->id, Bed::create(['ward_id' => $this->wardB, 'name' => '1'])->id];
        $this->patient = app(PatientBook::class)->register(new PatientDetails('Nomvula', 'Sibiya', '1983-02-25', 'female', 'none', null, (string) Phone::from(SCASE_PATIENT), 'cash', null, 'yes'), [], 40, $owner)->id;
        Patient::query()->whereKey($this->patient)->sole()->update(['payer' => 'medical_aid', 'medical_aid' => ['scheme' => 'Test Aid', 'plan' => 'Gold', 'member' => 'M123', 'dependant' => '01']]);
        // Came in on Friday the 17th at noon, lay in Ward A, and since Sunday noon in Ward B. Today is Monday the 20th.
        $in = now()->subDays(3)->addHours(2);
        $this->stay = Stay::create(['number' => 7, 'patient_id' => $this->patient, 'why' => 'A secret reason', 'state' => 'in', 'asked_by' => $owner->id, 'asked_at' => $in, 'in_at' => $in, 'key' => (string) str()->uuid()])->id;
        $time = fn (string $bed, $from, $until) => BedTime::create(['stay_id' => $this->stay, 'patient_id' => $this->patient, 'bed_id' => $bed, 'from_at' => $from, 'until_at' => $until, 'given_by' => $owner->id]);
        $time($this->bedA, $in, $in->copy()->addDays(2));
        $time($this->bedB, $in->copy()->addDays(2), null);
        $item = fn (string $name, string $unit, ?string $ward): string => StayItem::create(['name' => $name, 'unit' => $unit, 'ward_id' => $ward, 'made_by' => $owner->id])->id;
        [$this->nightA, $this->nightB, $this->theatre] = [$item('Night A', 'night', $this->wardA), $item('Night B', 'night', $this->wardB), $item('Theatre', 'minute', null)];
        $this->list = StayList::create(['scheme' => 'Test Aid', 'plan' => null, 'starts_on' => '2027-09-01', 'made_by' => $owner->id])->id;

        foreach ([[$this->nightA, 200_000], [$this->nightB, 300_000]] as [$i, $cents]) {
            StayListPrice::create(['list_id' => $this->list, 'item_id' => $i, 'cents' => $cents]);
        }

        StayList::query()->whereKey($this->list)->update(['state' => 'agreed', 'sent_by' => $owner->id, 'sent_at' => now(), 'agreed_by' => $this->doctor, 'agreed_at' => now()]);
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/beds/cases');
    $this->base = "/centre/stays/{$this->stay}/case";
    $this->post = fn (string $path, array $said, string $by = SCASE_CASES) => ($this->as)($by)->post("{$this->base}/{$path}", ['key' => (string) str()->uuid(), ...$said]);
    $this->file = fn (): array => ($this->as)(SCASE_CASES)->get($this->base)->assertOk()->viewData('page')['props']['file'];
    $this->board = fn (): array => ($this->as)(SCASE_CASES)->get('/centre/beds/cases')->assertOk()->viewData('page')['props']['board'];
    $this->ask = fn (array $more = [], string $by = SCASE_CASES) => ($this->post)('asks', ['way' => 'phone', 'until' => '2027-09-25', 'who' => 'Mary', 'number' => 'C1', 'words' => 'Needs more time', ...$more], $by);
    $this->open = fn (): string => ($this->in)(fn (): string => CaseAsk::query()->whereNull('answered_at')->whereNull('off_at')->sole()->id);
    $this->answer = fn (array $said) => ($this->post)('asks/'.($this->open)().'/answer', $said);
    /** Written down at the desk when the stay began. */
    $this->given = fn (array $said) => ($this->in)(function () use ($said): void {
        $me = StaffMember::query()->get()->firstWhere('name', 'Carl');
        app(AdmissionDesk::class)->permission(app(AdmissionDesk::class)->open(null, $this->stay)->id, ['state' => 'yes', 'number' => 'A1', 'until' => null, 'days' => null, 'who' => null, 'words' => null, ...$said], (string) str()->uuid(), $me);
    });
    $this->count = fn (array $more = []) => ($this->post)('costs', ['list' => $this->list, 'end' => '2027-09-22', 'now' => [$this->nightA => 2, $this->nightB => 1], 'then' => [$this->nightA => 2, $this->nightB => 3], 'least' => '0', 'most' => '1500,50', 'words' => 'Doctors', ...$more]);
    $this->me = function (): void {
        $person = Account::forPhone(Phone::from(SCASE_PATIENT))->people()->firstOrCreate(['relation' => 'self'], ['first_name' => 'Nomvula', 'last_name' => 'Sibiya', 'birth_date' => '1983-02-25']);
        CareLink::query()->firstOrCreate(['person_id' => $person->id, 'for_centre_id' => $this->centre->id], ['patient_id' => $this->patient, 'checked_at' => now(), 'sees_all' => true]);
    };
});

it('is gone when it is off, or when something it needs is off', function (string $key): void {
    ($this->file)();
    Update::query()->whereKey($key)->delete();
    app()->forgetScopedInstances();
    ($this->as)(SCASE_CASES)->get('/centre/beds/cases')->assertNotFound();
    ($this->as)(SCASE_CASES)->get($this->base)->assertNotFound();
    ($this->ask)()->assertNotFound();
})->with(['wards', 'admissions', 'stay-cases']);

it('is only for people who work with medical aids or count costs', function (): void {
    foreach ([SCASE_NURSE, SCASE_DOCTOR] as $phone) {
        ($this->as)($phone)->get('/centre/beds/cases')->assertForbidden();
        ($this->as)($phone)->get($this->base)->assertForbidden();
        ($this->ask)(by: $phone)->assertForbidden();
    }

    // The owner counts costs, and does not talk with medical aids: so no number of the member.
    ($this->as)(SCASE_OWNER)->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('file.aid.member', '')->where('file.facts', []));
    ($this->ask)(by: SCASE_OWNER)->assertForbidden();
});

describe('days that were given', function (): void {
    it('counts all days from the first one, and the earlier end when both were said', function (): void {
        expect(($this->file)()['given']['state'])->toBe('none');
        ($this->given)(['days' => 5]);
        expect(($this->file)()['given'])->toMatchArray(['state' => 'tomorrow', 'until' => '2027-09-21', 'left' => 1, 'all' => 5, 'number' => 'A1'])->and(($this->file)()['day'])->toBe(4);
        ($this->given)(['days' => 9, 'until' => '2027-09-20']);
        expect(($this->file)()['given'])->toMatchArray(['state' => 'today', 'until' => '2027-09-20']);
        $this->travel(1)->days();
        expect(($this->file)()['given'])->toMatchArray(['state' => 'over', 'left' => -1]);
        ($this->given)([]);
        expect(($this->file)()['given'])->toMatchArray(['state' => 'open', 'until' => null]);
        ($this->given)(['state' => 'no']);
        expect(($this->file)()['given']['state'])->toBe('no')->and(($this->file)()['before'])->toHaveCount(4);
    });

    it('stands on the board and in the menu until somebody asks', function (): void {
        ($this->given)(['until' => '2027-09-20']);
        $menu = fn () => ($this->as)(SCASE_CASES)->get('/centre/beds/cases')->viewData('page')['props']['beds'];
        $b = ($this->board)();
        expect($b['rows'][0])->toMatchArray(['day' => 4, 'aid' => 'Test Aid', 'asked' => null, 'told' => null])->and($b['chart']['ends'])->toBe([0, 1, 0, 0, 0, 0, 0, 0])->and($menu())->toBe(1);
        ($this->ask)()->assertSessionHas('message.kind', 'done');
        expect(($this->board)()['rows'][0]['asked']['until'])->toBe('2027-09-25')->and($menu())->toBe(0);
    });

    it('leaves out whoever pays alone', function (): void {
        ($this->in)(fn () => Patient::query()->whereKey($this->patient)->sole()->update(['payer' => 'cash', 'medical_aid' => null]));
        expect(($this->board)()['rows'][0]['given']['state'])->toBe('own');
        ($this->ask)()->assertSessionHas('message.kind', 'stopped');
    });
});

describe('asking for more', function (): void {
    it('is one question at a time, with an answer that counts', function (): void {
        ($this->given)(['until' => '2027-09-20']);
        ($this->ask)(['way' => 'pigeon', 'until' => '', 'words' => ''])->assertSessionHasErrors(['way', 'until', 'words']);
        ($this->ask)(['until' => '2027-09-19'])->assertSessionHasErrors('until');
        ($this->ask)();
        ($this->ask)()->assertSessionHas('message.kind', 'stopped');
        ($this->answer)(['state' => ''])->assertSessionHasErrors('state');
        ($this->answer)(['state' => 'yes', 'number' => 'B2'])->assertSessionHasErrors('until');
        ($this->answer)(['state' => 'yes', 'until' => '2027-09-23'])->assertSessionHas('message.kind', 'stopped');
        ($this->answer)(['state' => 'part', 'until' => '2027-09-23', 'number' => 'B2', 'place' => 'General ward'])->assertSessionHas('message.kind', 'done');
        $f = ($this->file)();
        expect($f['given'])->toMatchArray(['state' => 'ok', 'until' => '2027-09-23', 'number' => 'B2', 'place' => 'General ward'])->and($f['asks'][0]['answer']['state'])->toBe('part')->and($f['before'])->toHaveCount(1);
    });

    it('keeps the days before a no, and says what happens now', function (): void {
        ($this->given)(['until' => '2027-09-21']);
        ($this->ask)();
        ($this->answer)(['state' => 'no', 'number' => 'N1'])->assertSessionHasErrors('next');
        ($this->answer)(['state' => 'no', 'number' => 'N1', 'words' => 'Their reason', 'next' => 'Our doctor calls', 'nextDay' => '2027-09-20'])->assertSessionHas('message.kind', 'done');
        $row = ($this->board)()['rows'][0];
        expect($row['given'])->toMatchArray(['state' => 'tomorrow', 'until' => '2027-09-21'])->and($row['next'])->toBe(['words' => 'Our doctor calls', 'day' => '2027-09-20', 'due' => true]);
        // The stay goes on.
        expect(($this->in)(fn (): string => Stay::query()->whereKey($this->stay)->value('state')))->toBe('in');
        $this->travel(1)->minutes();
        ($this->ask)();
        expect(($this->file)()['asks'][0]['kind'])->toBe('again')->and(($this->board)()['rows'][0]['next'])->toBeNull();
        ($this->post)('asks/'.($this->open)().'/off', [])->assertSessionHasErrors('why');
        ($this->post)('asks/'.($this->open)().'/off', ['why' => 'Goes home today'])->assertSessionHas('message.kind', 'done');
        ($this->ask)()->assertSessionHas('message.kind', 'done');
    });

    it('counts once when tapped twice, and the database keeps one open question', function (): void {
        $key = (string) str()->uuid();
        ($this->ask)(['key' => $key]);
        ($this->ask)(['key' => $key])->assertSessionHas('message.kind', 'done');
        $row = fn () => ($this->in)(fn () => CaseAsk::create(['stay_id' => $this->stay, 'kind' => 'more', 'way' => 'phone', 'until_day' => '2027-09-25', 'words' => 'x', 'made_by' => $this->doctor, 'key' => (string) str()->uuid()]));
        expect($row)->toThrow(QueryException::class);
        $answer = (string) str()->uuid();
        $id = ($this->open)();
        ($this->post)("asks/{$id}/answer", ['state' => 'yes', 'until' => '2027-09-23', 'number' => 'B', 'key' => $answer]);
        ($this->post)("asks/{$id}/answer", ['state' => 'yes', 'until' => '2027-09-23', 'number' => 'B', 'key' => $answer])->assertSessionHas('message.kind', 'done');
        expect(($this->in)(fn (): int => StayPermission::query()->count()))->toBe(1);
        ($this->post)("asks/{$id}/answer", ['state' => 'yes', 'until' => '2027-09-29', 'number' => 'C'])->assertSessionHas('message.kind', 'stopped');
    });

    it('asks a doctor by name, and the answer comes back', function (): void {
        ($this->post)('needs', ['doctor' => '', 'words' => '', 'due' => ''])->assertSessionHasErrors(['doctor', 'words', 'due']);
        ($this->post)('needs', ['doctor' => ($this->in)(fn (): string => StaffMember::query()->get()->firstWhere('name', 'Grace')->id), 'words' => 'Why more days?', 'due' => '2027-09-20'])->assertSessionHasErrors('doctor');
        ($this->post)('needs', ['doctor' => $this->doctor, 'words' => 'Why more days?', 'due' => '2027-09-20'])->assertSessionHas('message.kind', 'done');
        ($this->as)(SCASE_DOCTOR)->get('/centre/follow-ups')->assertOk()->assertSee('Why more days?');
        ($this->in)(fn () => app(FollowDesk::class)->done(FollowUp::query()->sole()->id, 'Cannot walk alone yet', StaffMember::query()->findOrFail($this->doctor)));
        $f = ($this->file)();
        expect($f['tasks'][0])->toMatchArray(['answer' => 'Cannot walk alone yet', 'doctor' => 'Dr Zulu'])->and(array_column($f['facts'], 'text'))->toContain('Cannot walk alone yet (Dr Zulu, 2027-09-20)');
    });

    it('makes a summary only of what was ticked, and sends it to nobody', function (): void {
        ($this->post)('papers', ['ticked' => [], 'may' => false])->assertSessionHasErrors(['ticked', 'may']);
        ($this->post)('papers', ['ticked' => ['nothing'], 'may' => true])->assertSessionHasErrors('ticked');
        ($this->post)('papers', ['ticked' => ['name', 'since'], 'words' => 'Please call us', 'may' => true]);
        $id = ($this->in)(fn (): string => CasePaper::query()->sole()->id);
        $page = ($this->as)(SCASE_CASES)->get("{$this->base}/papers/{$id}")->assertOk()->viewData('page')['props']['paper'];
        expect($page['lines'])->toBe([['label' => 'Patient', 'text' => 'Nomvula Sibiya'], ['label' => 'Here since', 'text' => '2027-09-17'], ['label' => 'More', 'text' => 'Please call us']])
            ->and((string) json_encode($page))->not->toContain('secret')->not->toContain('M123')
            ->and(fn () => ($this->in)(fn () => DB::table('case_papers')->update(['lines' => ''])))->toThrow(QueryException::class);
        ($this->as)(SCASE_OWNER)->get("{$this->base}/papers/{$id}")->assertForbidden();
    });
});

describe('what a stay costs', function (): void {
    it('counts nights where somebody lies at midnight', function (): void {
        $spent = ($this->in)(fn (): array => CaseDesk::spent(Stay::query()->findOrFail($this->stay), Country::of('ZA')));
        expect($spent['nights'])->toBe([$this->wardA => 2, $this->wardB => 1])->and($spent['days'])->toBe([$this->wardA => 2, $this->wardB => 2]);
        $m = ($this->file)()['costs']['make'];
        expect($m['fits'])->toBe($this->list)->and((array) $m['nights'])->toBe([$this->wardA => 2, $this->wardB => 1])->and($m['ward'])->toBe($this->wardB);
    });

    it('is told to the patient as an estimate, with the prices as they were', function (): void {
        at($this, SCASE_PATIENT)->get('/me')->assertInertia(fn (AssertableInertia $p) => $p->where('stayNow', false));
        ($this->me)();
        at($this, SCASE_PATIENT)->get('/me')->assertInertia(fn (AssertableInertia $p) => $p->where('stayNow', true));
        $mine = fn (): array => at($this, SCASE_PATIENT)->get('/me/stay')->assertOk()->viewData('page')['props']['page']['now'];
        expect($mine()[0])->toMatchArray(['who' => 'Nomvula', 'centre' => 'Hillside', 'since' => '2027-09-17', 'cost' => null, 'aid' => ['state' => 'none', 'until' => null]]);
        ($this->count)()->assertSessionHas('message.kind', 'done');
        $c = $mine()[0]['cost'];
        expect($c)->toMatchArray(['now' => 700_000, 'whole' => 1_300_000, 'least' => 0, 'most' => 150_050, 'end' => '2027-09-22', 'words' => 'Doctors', 'paid' => 0])->and($c['nowLines'])->toHaveCount(2)
            ->and((string) json_encode($mine()))->not->toContain('secret')->not->toContain('Ward');
        ($this->as)(SCASE_CASES)->get("{$this->base}/costs/{$c['id']}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('centre/CaseCosts')->where('paper.cost.whole', 1_300_000));
        // The next count takes its place, and the old one stays.
        $this->travel(1)->minutes();
        ($this->count)(['end' => null, 'then' => []]);
        expect($mine()[0]['cost'])->toMatchArray(['whole' => null, 'end' => null, 'endLines' => null])->and(($this->file)()['costs']['older'])->toHaveCount(1);
        at($this, SCASE_PATIENT)->withSession(['signed_in_at' => now()->getTimestamp()])->get('/me/privacy/my-data.json')->assertOk()->assertSee('costs_of_a_stay_now');
        ($this->in)(fn () => Stay::query()->whereKey($this->stay)->update(['state' => 'gone', 'way' => 'home', 'ended_at' => now()]));
        expect($mine())->toBe([]);
    });

    it('has no sum with a hole in it, and no patient who pays more than the whole', function (): void {
        ($this->count)(['now' => [$this->theatre => 60], 'then' => [$this->theatre => 60]])->assertSessionHas('message.kind', 'stopped');
        ($this->count)(['then' => [$this->nightA => 1, $this->nightB => 3]])->assertSessionHasErrors('then');
        ($this->count)(['most' => '99999'])->assertSessionHasErrors('most');
        ($this->count)(['least' => '900', 'most' => '100'])->assertSessionHasErrors('most');
        ($this->count)(['end' => '2027-09-19'])->assertSessionHasErrors('end');
        ($this->count)(['most' => 'much'])->assertSessionHasErrors('most');
        ($this->count)(['list' => (string) str()->uuid()])->assertSessionHas('message.kind', 'stopped');
        expect(($this->file)()['costs']['told'])->toBeNull();
    });

    it('is not there without prices of a stay, and the days are', function (): void {
        Update::query()->whereKey('stay-prices')->delete();
        app()->forgetScopedInstances();
        expect(($this->file)()['costs'])->toBeNull()->and(($this->board)()['costs'])->toBeFalse();
        ($this->count)()->assertSessionHas('message.kind', 'stopped');
    });

    it('uses the lists of today when there was none on the first day', function (): void {
        ($this->in)(fn () => Stay::query()->whereKey($this->stay)->update(['in_at' => now()->subDays(30)]));
        expect(($this->file)()['costs']['make']['fits'])->toBe($this->list);
        ($this->count)()->assertSessionHas('message.kind', 'done');
    });

    it('keeps every talk', function (): void {
        ($this->post)('talks', ['who' => '', 'words' => ''])->assertSessionHasErrors(['who', 'words']);
        ($this->post)('talks', ['who' => 'The patient', 'words' => 'Explained the own part'])->assertSessionHas('message.kind', 'done');
        expect(($this->file)()['talks'][0])->toMatchArray(['who' => 'The patient', 'by' => 'Carl'])->and(fn () => ($this->in)(fn () => DB::table('case_talks')->delete()))->toThrow(QueryException::class);
    });
});

it('has a demo', function (): void {
    $this->artisan('demo:centre', ['phone' => '0821950099', 'name' => 'Demo hospital', '--beds' => '', '--coming' => '', '--cases' => ''])->assertSuccessful();
    $demo = Centre::query()->where('name', 'Demo hospital')->sole();
    $b = at($this, '0821950099', $demo)->get('/centre/beds/cases')->assertOk()->viewData('page')['props']['board'];
    expect(array_count_values(array_map(fn (array $r): string => $r['given']['state'], $b['rows'])))->toMatchArray(['over' => 1, 'today' => 2, 'tomorrow' => 1, 'none' => 1])->and(count(array_filter($b['rows'], fn (array $r): bool => $r['told'] !== null)))->toBe(1);
});
