<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Bills\BillDraft;
use App\Bills\BillMaker;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Claims\Claim;
use App\Claims\ClaimAnswers;
use App\Claims\ClaimCheck;
use App\Claims\ClaimDesk;
use App\Claims\ClaimLink;
use App\Claims\ClaimNumbers;
use App\Claims\ClaimPacket;
use App\Claims\ClaimService;
use App\ClaimStart\ClaimMeasure;
use App\ClaimStart\ClaimOpen;
use App\ClaimStart\ClaimStartReport;
use App\ClaimStart\ClaimTry;
use App\ClaimStart\OwnCheck;
use App\ClaimStart\OwnChecks;
use App\ClaimStart\Tries;
use App\ClaimTrial\SwitchAid;
use App\ClaimTrial\SwitchCertificate;
use App\ClaimTrial\SwitchTrialRun;
use App\Connections\Catalogue;
use App\Connections\CentreConnection;
use App\Country\Country;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Payer;
use App\Prices\PriceBook;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Watch\Eyes;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const CSTART_OWNER = '0821657001';
const CSTART_CLERK = '0821657002';
const CSTART_NURSE = '0821657003';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-06 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', CSTART_OWNER);
    $this->turn = function (array $keys = ['claims', 'claims-link', 'claims-answers', 'claims-trial', 'claims-better']): void {
        Update::query()->delete();
        array_map(fn (string $k) => Update::query()->create(['key' => $k, 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]), $keys);
        app()->forgetScopedInstances();
    };
    ($this->turn)();
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $this->owner = StaffMember::query()->oldest()->firstOrFail();
        $this->owner->update(['roles' => ['centre-owner', 'doctor-and-solo-gp']]);
        app(Team::class)->invite(Phone::from(CSTART_CLERK), 'Femi', ['billing-and-claims'], $this->owner);
        app(Team::class)->invite(Phone::from(CSTART_NURSE), 'Dora', ['nurse'], $this->owner);
        StaffMember::query()->update(['status' => 'active']);
        $this->services = [];

        // Odd cents on purpose.
        foreach ([['Doctor visit', 51_035], ['Blood sugar test', 9_999], ['Plaster', 101]] as [$name, $cents]) {
            $s = app(PriceBook::class)->add(['name' => $name, 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'standard'], $this->owner);
            app(PriceBook::class)->set($s, Payer::MedicalAid, $cents, '2027-09-06', null, Country::of('ZA'), $this->owner);
            ClaimService::create(['service_id' => $s->id, 'code' => 'X1']);
            $this->services[] = [$s, $cents];
        }

        CentreConnection::create(['kind' => 'claims', 'service' => 'test', 'keys' => ['word' => 'yes'], 'test_ok' => true, 'tested_at' => now()]);
    });
    $this->people = 0;
    $this->patient = fn (string $scheme, string $end = '0'): Patient => ($this->in)(fn (): Patient => app(PatientBook::class)->register(new PatientDetails(['Anna', 'Bongani', 'Carl', 'Dineo', 'Elsa', 'Farouk', 'Gugu'][$this->people % 7], ['Abrahams', 'Baloyi', 'Coetzee', 'Dlamini', 'Erasmus', 'Fakir', 'Gumede'][$this->people % 7], (1950 + 6 * $this->people).'-05-01', 'male', 'none', null, null, 'medical_aid', ['scheme' => $scheme, 'plan' => '', 'member' => '55'.$this->people++.$end, 'dependant' => '00']), [], 40, $this->owner));
    /** @param list<int> $what Numbers of the services */
    $this->ready = fn (Patient $p, array $what = [0]): string => ($this->in)(function () use ($p, $what): string {
        $bill = app(BillMaker::class)->make(new BillDraft($p->id, 'medical_aid', $this->owner->id, array_map(fn (int $i): array => ['service' => $this->services[$i][0]->id, 'quantity' => 1], $what), '', '', '', array_sum(array_map(fn (int $i): int => $this->services[$i][1], $what)), (string) str()->uuid()), $this->centre, $this->owner);
        $claim = Claim::query()->where('bill_id', $bill instanceof Bill ? $bill->id : '')->sole();
        app(ClaimDesk::class)->agree($p, true, 'here', $this->centre, $this->owner);
        // Straight to the state: what makes a claim ready stands in ClaimsTest.
        $claim->update(['state' => 'ready', 'codes' => [['code' => 'QX1.0', 'words' => 'SECRET illness']], 'confirmed_at' => now(), 'confirmed_by' => $this->owner->id, 'packet' => app(ClaimPacket::class)->make($claim, $this->centre)]);

        return $claim->id;
    });
    $this->as = fn (string $who) => at($this, $who, $this->centre)->from('/centre/claims');
    $this->claim = fn (string $id): Claim => ($this->in)(fn (): Claim => Claim::query()->with(['bill.lines', 'bill.payments', 'bill.creditNote'])->findOrFail($id));
    // A switch with a contract. No adapter stands behind it: only the locks are tried here.
    $this->real = function (): void {
        $kinds = json_decode((string) file_get_contents(base_path('../../packages/domain/connections.json')), true);
        $kinds = array_map(fn (array $k): array => $k['kind'] === 'claims' ? [...$k, 'services' => [['key' => 'acme', 'title' => 'Acme Switch', 'fields' => []]]] : $k, $kinds);
        $file = (string) tempnam(sys_get_temp_dir(), 'conn');
        file_put_contents($file, json_encode($kinds));
        app()->scoped(Catalogue::class, fn (): Catalogue => new Catalogue($file, true));
    };
    $this->passed = fn (int $good = 18): SwitchTrialRun => SwitchTrialRun::create(['service' => 'acme', 'version' => 'x', 'cases' => 18, 'good' => $good, 'body' => [], 'by' => 'Zanele']);
    $this->hq = fn (string $phone = '0820000001') => at($this, $phone)->from('/hq/claims-live');
    $this->live = fn (): array => json_decode(json_encode(($this->hq)()->get('/hq/claims-live')->assertOk()->viewData('page')['props']['page']), true);
    $this->better = fn (string $who = CSTART_CLERK): array => json_decode(json_encode(($this->as)($who)->get('/centre/claims/better')->assertOk()->viewData('page')['props']['page']), true);
    $this->tries = fn (): array => ($this->in)(fn (): array => ClaimTry::query()->orderBy('left_at')->orderBy('number')->get()->map(fn (ClaimTry $t): array => [$t->number, $t->way, $t->result, $t->reason])->all());
    $this->round = function (int $minutes): void {
        $this->travelTo(now()->addMinutes($minutes));
        app()->forgetScopedInstances();
        $this->artisan('claims:carry')->assertSuccessful();
    };
    /** All that a centre needs for a real switch, except the yes of HQ. */
    $this->all = function (): void {
        ($this->real)();
        $trial = ($this->passed)();
        SwitchCertificate::create(['service' => 'acme', 'person' => 'Lindi', 'number' => 'C7', 'day' => '2027-09-01', 'until' => null, 'trial_id' => $trial->id, 'by' => 'Zanele']);
        SwitchAid::create(['service' => 'acme', 'scheme' => 'Demo Scheme Blue', 'plain' => 'demoschemeblue', 'by' => 'Zanele']);
        ($this->in)(function (): void {
            CentreConnection::query()->sole()->update(['service' => 'acme']);
            app(ClaimNumbers::class)->save(['centre' => '1234567', 'people' => []]);
        });
    };
    $this->limits = fn () => array_map(fn (string $k) => ($this->hq)()->post('/hq/claims-live/limits', ['key' => $k, 'value' => '20', 'source' => 'Meeting of 1 September'])->assertSessionHasNoErrors(), ['refused', 'silent', 'first', 'late']);
    $this->open = fn (array $more = []) => ($this->hq)()->post("/hq/claims-live/{$this->centre->id}/open", ['agreed' => 'Dr Mokoena', 'words' => 'A new practice without an old system', 'sure' => true, ...$more]);
    $this->write = fn (array $more = [], string $who = CSTART_CLERK) => ($this->as)($who)->post('/centre/claims/better', ['scheme' => '', 'service' => '', 'what' => 'no_referral', 'number' => '', 'words' => 'Ask for the letter first', 'key' => (string) str()->uuid(), ...$more]);
    /** Old claims of one medical aid: paid, or not. */
    $this->old = function (string $scheme, string $results): void {
        foreach (str_split($results) as $r) {
            $id = ($this->ready)(($this->patient)($scheme));
            ($this->in)(function () use ($id, $r): void {
                $claim = Claim::query()->findOrFail($id);
                app(Tries::class)->leaves($claim, 'hand', now()->subDays(3)->toDateString());
                app(Tries::class)->ends($claim, $r === 'p' ? 'paid' : 'none', $r === 'p' ? '' : 'Not in the plan');
            });
        }
    };
});

it('writes down each time a claim goes out, and only the first thing that comes back', function (): void {
    foreach (['0' => 'Test Aid Fast', '5' => 'Test Aid Fast', '7' => 'Test Aid Fast'] as $end => $scheme) {
        ($this->as)(CSTART_CLERK)->post('/centre/claims/'.($this->ready)(($this->patient)($scheme, (string) $end)).'/send');
    }

    ($this->round)(65);
    $tries = ($this->tries)();
    expect(array_column($tries, 2))->toEqualCanonicalizing(['paid', 'refused', 'less'])->and(collect($tries)->firstWhere(2, 'refused')[3])->not->toBeNull();
    // Repaired and sent again: the second time does not make the first one good.
    $id = ($this->in)(fn (): string => ClaimTry::query()->where('result', 'refused')->sole()->claim_id);
    ($this->in)(function () use ($id): void {
        $claim = Claim::query()->findOrFail($id);
        $claim->update(['state' => 'ready', 'packet' => app(ClaimPacket::class)->make($claim->load('bill.lines'), $this->centre)]);
        app(ClaimDesk::class)->given($id, 'site', now()->toDateString(), '', $this->centre, $this->owner);
        app(ClaimAnswers::class)->byHand($id, ['number' => '1', 'day' => now()->toDateString(), 'needs' => false, 'reference' => '', 'words' => '', 'lines' => [['cents' => 51_035, 'code' => '', 'words' => '']]], 'again', $this->centre, $this->owner);
    });
    $of = ($this->in)(fn (): array => app(Tries::class)->first(now()->subDays(30), 100)->pluck('result')->all());
    expect($of)->toEqualCanonicalizing(['paid', 'refused', 'less'])->and(($this->better)()['numbers'])->toMatchArray(['known' => 3, 'paid' => 1]);
    $raw = json_encode(DB::connection('pgsql_owner')->table('claim_tries')->get());
    expect($raw)->not->toContain('Test Aid')->and($raw)->not->toContain('SECRET');
});

it('counts our own mistake for nothing, and silence as not paid', function (): void {
    $id = ($this->ready)(($this->patient)('Test Aid Fast'));
    ($this->in)(function () use ($id): void {
        $desk = app(ClaimDesk::class);
        $desk->given($id, 'site', now()->toDateString(), '', $this->centre, $this->owner);
        $desk->back($id, false, 'Wrong file', $this->centre, $this->owner);
    });
    expect(array_column(($this->tries)(), 2))->toBe(['stopped'])->and(($this->better)()['numbers']['known'])->toBe(0);
    $lost = ($this->ready)(($this->patient)('Test Aid Fast'));
    ($this->in)(function () use ($lost): void {
        app(ClaimDesk::class)->leaves($lost, $this->owner);
        app(ClaimDesk::class)->stays($lost, 'They know nothing', $this->owner);
    });
    expect(($this->better)()['numbers'])->toMatchArray(['known' => 1, 'paid' => 0]);
});

it('sends nothing to a real switch before a person of HQ has opened the centre, and stops only what is new', function (): void {
    ($this->all)();
    $first = ($this->ready)(($this->patient)('Demo Scheme Blue'));
    $begins = fn (): bool => ($this->in)(fn (): bool => app(ClaimLink::class)->begins($this->centre));
    expect($begins())->toBeFalse();
    ($this->as)(CSTART_CLERK)->post("/centre/claims/{$first}/send");
    expect(session('message')['kind'])->toBe('stopped')->and(($this->claim)($first)->state)->toBe('ready');
    ($this->as)(CSTART_CLERK)->get('/centre/claims/link')->assertInertia(fn ($p) => $p->where('page.start.needs', ['no_list', 'no_side']));

    app(ClaimMeasure::class)->run();
    // Nobody has said what is too much.
    ($this->open)();
    expect(session('message')['text'] ?? session('message')['title'])->toContain('too much');
    ($this->limits)();
    ($this->open)(['sure' => false])->assertSessionHasErrors('sure');
    ($this->open)(['words' => ''])->assertSessionHas('message.kind', 'stopped');
    ($this->open)()->assertSessionHas('message.kind', 'done');
    ($this->open)()->assertSessionHas('message.kind', 'stopped');
    expect($begins())->toBeTrue()->and(($this->live)()['rows'][0])->toMatchArray(['state' => 'open', 'agreed' => 'Dr Mokoena', 'by' => 'Lindiwe Maseko']);
    ($this->hq)()->post("/hq/claims-live/{$this->centre->id}/stop", ['why' => 'Too many come back'])->assertSessionHas('message.kind', 'done');
    // The line itself goes on, for answers and for what is on its way.
    expect($begins())->toBeFalse()->and(($this->in)(fn (): bool => app(ClaimLink::class)->works($this->centre)))->toBeTrue();
    expect(fn () => DB::transaction(fn () => ClaimOpen::query()->update(['open' => true])))->toThrow(QueryException::class);
});

it('never lets a centre begin without a certificate, a medical aid, or somebody who confirms codes', function (): void {
    app(ClaimMeasure::class)->run();
    ($this->limits)();
    expect(($this->live)()['rows'][0]['needs'])->toContain('test_only', 'no_number');
    ($this->open)()->assertSessionHas('message.kind', 'stopped');
    ($this->all)();
    SwitchCertificate::query()->update(['stopped_at' => now()]);
    ($this->open)()->assertSessionHas('message.kind', 'stopped');
    expect(ClaimOpen::query()->count())->toBe(0)->and(session('message')['title'].session('message')['text'])->toContain('certified');
    SwitchCertificate::query()->update(['stopped_at' => null]);
    // Nobody treats here any more. The nurse could have confirmed a code too.
    ($this->in)(fn () => StaffMember::query()->whereKeyNot($this->owner->id)->update(['status' => 'stopped']));
    ($this->in)(fn () => StaffMember::query()->whereKey($this->owner->id)->update(['roles' => json_encode(['centre-owner'])]));
    ($this->open)()->assertSessionHas('message.kind', 'stopped');
    expect(ClaimOpen::query()->count())->toBe(0);
});

it('makes the next centre wait when a number is too high, too old, or enough are open', function (): void {
    ($this->all)();
    ($this->limits)();
    $night = fn (int $bad, int $hours = 0) => DB::table('claim_nights')->upsert([['day' => now()->toDateString(), 'numbers' => json_encode(['first' => ['centres' => 2, 'of' => 40, 'bad' => $bad]]), 'schemes' => '{}', 'weeks' => '{}', 'counted_at' => now()->subHours($hours)]], ['day'], ['numbers', 'counted_at']);
    app(ClaimMeasure::class)->run();
    $night(9);
    expect(($this->live)()['stops'])->toContain('Not paid in full at the first try');
    // Two centres only: the number itself stays hidden, the answer does not.
    expect(collect(($this->live)()['looks'])->firstWhere('key', 'first'))->toMatchArray(['verdict' => 'bad', 'value' => null]);
    ($this->open)()->assertSessionHas('message.kind', 'stopped');
    expect(collect(app(Eyes::class)->look())->firstWhere('kind', 'claims')['ok'])->toBeFalse();
    $night(8);
    expect(($this->live)()['stops'])->toBeNull();
    $night(8, 49);
    expect(($this->live)()['stops'])->toContain('not counted')->and(collect(app(Eyes::class)->look())->firstWhere('kind', 'counts'))->toMatchArray(['ok' => false, 'words' => 'Not counted last night: claims']);
    $night(8);
    $other = openCentre('Other', '0821657009');
    ClaimOpen::create(['for_centre_id' => $other->id, 'open' => true, 'by' => 'x']);
    ($this->hq)()->post('/hq/claims-live/limits', ['key' => 'most', 'value' => '1', 'source' => 'Meeting of 1 September'])->assertSessionHasNoErrors();
    expect(($this->live)()['stops'])->toContain('One centre is open');
});

it('gives HQ sums only, and hides what few centres made', function (): void {
    ($this->old)('Test Aid Fast', 'ppn');
    ($this->old)('Secret Name of Anna', 'p');
    app(ClaimMeasure::class)->run();
    $all = json_encode([DB::table('claim_needs')->get(), DB::table('claim_nights')->get()]);
    expect($all)->not->toContain('Anna')->and($all)->toContain('Other medical aids')->and($all)->toContain('Test Aid Fast');
    $page = ($this->live)();
    expect($page['schemes'])->toBe(['rows' => [], 'hidden' => 2])->and(array_sum($page['weeks']['paid']))->toBe(0)->and($page['rows'][0]['numbers'])->toBe([]);
    hqMember('hq-support', '0820000077');
    hqMember('hq-finance', '0820000078');
    ($this->hq)('0820000078')->get('/hq/claims-live')->assertForbidden();
    ($this->hq)('0820000077')->get('/hq/claims-live')->assertOk();
    ($this->hq)('0820000077')->post("/hq/claims-live/{$this->centre->id}/count")->assertSessionHas('message.kind', 'done');
    ($this->hq)('0820000077')->post("/hq/claims-live/{$this->centre->id}/open", [])->assertForbidden();
    ($this->hq)('0820000077')->post('/hq/claims-live/limits', [])->assertForbidden();
});

it('tries a check on old claims, and only a second person turns it on', function (): void {
    ($this->old)('Demo Scheme Blue', 'nnnp');
    ($this->old)('Demo Scheme Red', 'pp');
    ($this->write)(['what' => 'always'])->assertSessionHas('message.kind', 'stopped');
    ($this->write)(['what' => 'days'])->assertSessionHasErrors('number');
    ($this->write)(['what' => 'always', 'scheme' => 'demo scheme (blue)', 'words' => 'Look at the plan.', 'key' => $key = (string) str()->uuid()])->assertSessionHas('message.kind', 'done');
    ($this->write)(['what' => 'always', 'scheme' => 'demo scheme (blue)', 'words' => 'Look at the plan.', 'key' => $key]);
    $check = ($this->better)()['checks'];
    expect($check)->toHaveCount(1)->and($check[0])->toMatchArray(['right' => 3, 'wrong' => 1, 'state' => 'draft', 'mine' => true, 'words' => 'Look at the plan']);
    $id = $check[0]['id'];
    ($this->as)(CSTART_CLERK)->post("/centre/claims/better/{$id}/on")->assertSessionHas('message.kind', 'stopped');
    ($this->as)(CSTART_NURSE)->get('/centre/claims/better')->assertForbidden();

    $claim = ($this->ready)(($this->patient)('Demo Scheme Blue'));
    $says = fn (): array => ($this->in)(function () use ($claim): array {
        return collect(app(ClaimCheck::class)->of(Claim::query()->whereKey($claim)->get()->toBase(), now()->toDateString())[$claim])->where('key', 'own')->pluck('about')->all();
    });
    expect($says())->toBe([]);
    ($this->as)(CSTART_OWNER)->post("/centre/claims/better/{$id}/on")->assertSessionHas('message.kind', 'done');
    expect($says())->toBe(['Look at the plan'])->and(($this->claim)($claim)->state)->toBe('ready');
    // HQ turns the function off: nothing warns, and the check stays.
    ($this->turn)(['claims', 'claims-link', 'claims-answers']);
    expect($says())->toBe([])->and(($this->in)(fn (): int => OwnCheck::query()->where('state', 'on')->count()))->toBe(1);
    ($this->as)(CSTART_CLERK)->get('/centre/claims/better')->assertNotFound();
    ($this->write)()->assertNotFound();
    ($this->turn)();
    ($this->as)(CSTART_CLERK)->post("/centre/claims/better/{$id}/off")->assertSessionHas('message.kind', 'done');
    expect($says())->toBe([]);
});

it('warns by what was missing, by days and by amount', function (string $what, ?int $number, bool $hit): void {
    $c = new OwnCheck(['what' => $what, 'number' => $number]);
    expect(OwnChecks::fits($c, ['scheme' => 'Blue', 'services' => ['s'], 'auth' => true, 'referral' => false, 'dependant' => true, 'codes' => 1, 'days' => 30, 'cents' => 50_000]))->toBe($hit);
})->with([['no_auth', null, false], ['no_referral', null, true], ['no_dependant', null, false], ['one_code', null, true], ['days', 29, true], ['days', 30, false], ['amount', 49_999, true], ['amount', 50_000, false], ['unknown', null, false]]);

it('fills the demos', function (): void {
    config(['platform.demo' => true]);
    $this->artisan('demo:centre', ['phone' => '0821657077', 'name' => 'Better', '--claims' => '0821657078', '--link' => true, '--answers' => true, '--better' => true])->assertSuccessful();
    $this->artisan('demo:claims-live')->assertSuccessful();
    $this->artisan('demo:claims-live')->assertSuccessful();
    $page = json_decode(json_encode(at($this, '0821657078', Centre::query()->where('name', 'Better')->sole())->get('/centre/claims/better')->assertOk()->viewData('page')['props']['page']), true);
    expect($page['checks'])->toHaveCount(3)->and($page['numbers']['all'])->toBeGreaterThan(20)->and($page['reasons'])->not->toBe([]);
    expect(app(ClaimStartReport::class)->page(true)['schemes']['rows'])->toHaveCount(3);
});
