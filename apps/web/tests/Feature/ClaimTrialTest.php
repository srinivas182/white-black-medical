<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Bills\BillDraft;
use App\Bills\BillMaker;
use App\Bills\CashDesk;
use App\Bills\PayWay;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Claims\Claim;
use App\Claims\ClaimAnswer;
use App\Claims\ClaimAnswers;
use App\Claims\ClaimDesk;
use App\Claims\ClaimLink;
use App\Claims\ClaimPacket;
use App\Claims\ClaimService;
use App\Claims\LinkCall;
use App\Claims\LinkJob;
use App\Claims\SwitchGate;
use App\ClaimTrial\ClaimSide;
use App\ClaimTrial\ExactMoney;
use App\ClaimTrial\SwitchAid;
use App\ClaimTrial\SwitchCertificate;
use App\ClaimTrial\SwitchTrial;
use App\ClaimTrial\SwitchTrialRun;
use App\ClaimTrial\TrialRules;
use App\Connections\Catalogue;
use App\Connections\CentreConnection;
use App\Connections\ClaimService as Line;
use App\Connections\Services\TestClaims;
use App\Country\Country;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Payer;
use App\Prices\PriceBook;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

const CT_OWNER = '0821656001';
const CT_CLERK = '0821656002';
const CT_NURSE = '0821656003';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-06 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', CT_OWNER);
    $this->turn = function (array $keys = ['claims', 'claims-link', 'claims-answers', 'claims-trial']): void {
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
        app(Team::class)->invite(Phone::from(CT_CLERK), 'Femi', ['billing-and-claims'], $this->owner);
        app(Team::class)->invite(Phone::from(CT_NURSE), 'Dora', ['nurse'], $this->owner);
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
    $this->round = function (int $minutes): void {
        $this->travelTo(now()->addMinutes($minutes));
        app()->forgetScopedInstances();
        $this->artisan('claims:carry')->assertSuccessful();
    };
    // A switch with a contract. No adapter stands behind it: only the locks are tried here.
    $this->real = function (): void {
        $kinds = json_decode((string) file_get_contents(base_path('../../packages/domain/connections.json')), true);
        $kinds = array_map(fn (array $k): array => $k['kind'] === 'claims' ? [...$k, 'services' => [['key' => 'acme', 'title' => 'Acme Switch', 'fields' => []]]] : $k, $kinds);
        $file = (string) tempnam(sys_get_temp_dir(), 'conn');
        file_put_contents($file, json_encode($kinds));
        app()->scoped(Catalogue::class, fn (): Catalogue => new Catalogue($file, true));
    };
    $this->passed = fn (int $good = 18): SwitchTrialRun => SwitchTrialRun::create(['service' => 'acme', 'version' => 'x', 'cases' => 18, 'good' => $good, 'body' => [], 'by' => 'Zanele']);
    $this->say = fn (string $id, array $said) => ($this->as)(CT_CLERK)->post("/centre/claims/{$id}/side", $said);
});

it('runs every case against the test switch with one tap, and keeps each message', function (): void {
    at($this, '0820000001')->post('/hq/switch-trial', ['service' => 'test'])->assertSessionHas('message.kind', 'done');
    $run = SwitchTrialRun::query()->sole();
    expect($run->body)->toHaveCount(count(app(TrialRules::class)->cases))->and(array_column(array_filter($run->body, fn (array $c): bool => ! $c['good']), 'key'))->toBe([])->and($run->good)->toBe($run->cases);
    $broken = array_column($run->body, null, 'key')['broken']['steps'];
    expect(array_column($broken, 'ask'))->toBe(['send', 'status', 'send'])->and($broken[0]['came'])->toBe('silent')->and($broken[0]['sent']['patient']['name'])->toBe('Trial Patient');
    at($this, '0820000001')->get('/hq/switch-trial')->assertInertia(fn (AssertableInertia $p) => $p->component('hq/SwitchTrial')->where('page.service', 'test')->where('page.real', false)->has('page.last.cases', 18)->where('page.certificate', null));
    at($this, '0820000001')->get("/hq/switch-trial/{$run->id}/paper")->assertInertia(fn (AssertableInertia $p) => $p->component('hq/SwitchPaper')->where('page.test', true));
    expect(fn () => DB::transaction(fn () => SwitchTrialRun::query()->update(['good' => 0])))->toThrow(QueryException::class);
});

it('finds a switch that pays more than was asked, forgets a claim, or takes one twice', function (string $fault, array $cases): void {
    $good = app(TestClaims::class);
    app()->bind(TestClaims::class, fn (): Line => new class($good, $fault) implements Line
    {
        private int $n = 0;

        public function __construct(private readonly Line $good, private readonly string $fault) {}

        public function member(array $keys, string $key, array $about): array
        {
            return $this->good->member($keys, $key, $about);
        }

        public function send(array $keys, string $key, array $claim): array
        {
            $said = $this->good->send($keys, $key, $claim);

            return $this->fault === 'twice' ? [...$said, 'reference' => 'N'.++$this->n] : $said;
        }

        public function status(array $keys, string $key): ?array
        {
            return $this->fault === 'forgets' ? null : $this->good->status($keys, $key);
        }

        public function outcome(array $keys, string $key): ?array
        {
            $said = $this->good->outcome($keys, $key);

            return $said === null || $this->fault !== 'more' ? $said : [...$said, 'lines' => array_map(fn (array $l): array => [...$l, 'cents' => $l['cents'] + 1], $said['lines'])];
        }

        public function takeBack(array $keys, string $key): array
        {
            return $this->good->takeBack($keys, $key);
        }

        public function test(array $keys): void
        {
            $this->good->test($keys);
        }
    });
    $run = app(SwitchTrial::class)->run('test', 'Zanele');
    expect(array_column(array_values(array_filter($run->body, fn (array $c): bool => ! $c['good'])), 'key'))->toBe($cases);
})->with([['more', ['paid', 'none', 'needs', 'late', 'cents']], ['twice', ['twice', 'broken']], ['forgets', ['broken']]]);

it('gives our own test switch no certificate, and a real one only after every case', function (): void {
    $said = ['person' => 'Lindi Maseko', 'number' => 'CERT 7', 'day' => '2027-09-01', 'until' => null, 'seen' => true];
    at($this, '0820000001')->post('/hq/switch-trial/certificates', ['service' => 'test', ...$said])->assertSessionHas('message.kind', 'stopped');
    ($this->real)();
    $post = fn (array $more = []) => at($this, '0820000001')->post('/hq/switch-trial/certificates', ['service' => 'acme', ...$said, ...$more]);
    $post()->assertSessionHas('message.kind', 'stopped');
    ($this->passed)();
    $this->travel(1)->minutes();
    ($this->passed)(17);
    // The newest one counts.
    $post()->assertSessionHas('message.kind', 'stopped');
    $this->travel(1)->minutes();
    ($this->passed)();
    $post(['day' => '2027-09-30'])->assertSessionHas('message.kind', 'stopped');
    $post(['seen' => false])->assertSessionHasErrors('seen');
    at($this, '0820000001')->post('/hq/switch-trial/aids', ['service' => 'acme', 'scheme' => 'Demo Scheme Blue'])->assertSessionHas('message.kind', 'stopped');
    $post()->assertSessionHas('message.kind', 'done');
    $post()->assertSessionHas('message.kind', 'stopped');
    expect(SwitchCertificate::query()->sole()->only(['person', 'number', 'day']))->toBe(['person' => 'Lindi Maseko', 'number' => 'CERT 7', 'day' => '2027-09-01']);
});

it('sends nothing through a real switch without a certificate, and only to medical aids that HQ has opened', function (): void {
    $p = ($this->patient)('Demo Scheme (Blue)');
    $id = ($this->ready)($p);
    ($this->in)(fn () => CentreConnection::query()->sole()->update(['service' => 'acme']));
    ($this->real)();
    $works = fn (): bool => ($this->in)(fn (): bool => app(ClaimLink::class)->works($this->centre));
    $open = fn (string $scheme): bool => ($this->in)(fn (): bool => app(ClaimLink::class)->isOpen($scheme));
    expect([$works(), $open('Demo Scheme Blue')])->toBe([false, false]);
    ($this->as)(CT_CLERK)->post("/centre/claims/{$id}/send")->assertSessionHas('message.kind', 'stopped');
    $trial = ($this->passed)();
    $paper = SwitchCertificate::create(['service' => 'acme', 'person' => 'Lindi', 'number' => 'C7', 'day' => '2027-09-01', 'until' => '2027-12-31', 'trial_id' => $trial->id, 'by' => 'Zanele']);
    expect([$works(), $open('Demo Scheme Blue')])->toBe([true, false]);
    // Not open: it stays ready, and can still go by hand.
    ($this->as)(CT_CLERK)->post("/centre/claims/{$id}/send")->assertSessionHas('message.kind', 'stopped');
    expect(($this->claim)($id)->state)->toBe('ready')->and(($this->in)(fn (): int => LinkCall::query()->count()))->toBe(0);
    at($this, '0820000001')->post('/hq/switch-trial/aids', ['service' => 'acme', 'scheme' => 'demo scheme BLUE'])->assertSessionHas('message.kind', 'done');
    at($this, '0820000001')->post('/hq/switch-trial/aids', ['service' => 'acme', 'scheme' => 'Demo  Scheme Blue'])->assertSessionHas('message.kind', 'stopped');
    expect([$open('Demo Scheme (Blue)'), $open('Demo Scheme Blue 2')])->toBe([true, false]);
    at($this, '0820000001')->post('/hq/switch-trial/aids/'.SwitchAid::query()->sole()->id.'/stop', ['why' => 'They asked us'])->assertSessionHas('message.kind', 'done');
    expect($open('Demo Scheme Blue'))->toBeFalse();
    // Its time is over, or somebody ends it.
    $this->travelTo(new DateTimeImmutable('2028-01-01 09:00', new DateTimeZone('Africa/Johannesburg')));
    expect($works())->toBeFalse();
    $this->travelTo(new DateTimeImmutable('2027-10-01 09:00', new DateTimeZone('Africa/Johannesburg')));
    expect($works())->toBeTrue();
    at($this, '0820000001')->post("/hq/switch-trial/certificates/{$paper->id}/stop", ['why' => 'New version'])->assertSessionHas('message.kind', 'done');
    expect($works())->toBeFalse()->and(app(SwitchGate::class)->isApproved('acme'))->toBeFalse();
});

it('lets only a super admin write down a certificate, and support run the cases', function (): void {
    hqMember('hq-support', '0820000077');
    hqMember('hq-finance', '0820000078');
    at($this, '0820000077')->post('/hq/switch-trial', ['service' => 'test'])->assertSessionHas('message.kind', 'done');
    at($this, '0820000077')->get('/hq/switch-trial')->assertInertia(fn (AssertableInertia $p) => $p->where('page.decides', false));
    at($this, '0820000077')->post('/hq/switch-trial/certificates', [])->assertForbidden();
    at($this, '0820000077')->post('/hq/switch-trial/aids', [])->assertForbidden();
    at($this, '0820000078')->get('/hq/switch-trial')->assertForbidden();
});

it('takes three medical aids from the bill to the account, each in its own way', function (string $scheme, array $pays, int $rounds): void {
    $id = ($this->ready)(($this->patient)($scheme), [0, 1]);
    ($this->as)(CT_CLERK)->post("/centre/claims/{$id}/send");
    $answer = fn (): ?ClaimAnswer => ($this->in)(fn (): ?ClaimAnswer => ClaimAnswer::query()->first());

    for ($i = 0; $i < $rounds; $i++) {
        expect($answer())->toBeNull();
        ($this->round)(65);
    }

    $a = $answer();
    expect(array_column(($this->in)(fn (): array => $a->body['lines']), 'cents'))->toBe($pays)->and($a->cents)->toBe(array_sum($pays));
    ($this->as)(CT_CLERK)->post("/centre/claims/{$id}/answer/book", ['answer' => $a->id, 'amount' => number_format($a->cents / 100, 2, '.', ''), 'seen' => true]);
    ['items' => $items, 'sums' => $sums] = ($this->in)(fn (): array => app(ExactMoney::class)->of(collect([Claim::query()->with(['bill.lines', 'bill.payments', 'bill.creditNote'])->findOrFail($id)])));
    expect($items)->toBe([])->and($sums[$id])->toBe(['asked' => 61_034, 'said' => $a->cents, 'came' => $a->cents, 'own' => 0, 'credited' => 0, 'open' => 61_034 - $a->cents]);
})->with([['Test Aid Fast', [51_035, 9_999], 1], ['Test Aid Careful', [40_828, 7_999], 1], ['Test Aid Slow', [25_517, 9_999], 2]]);

it('shows ours only after somebody has typed what the other system says', function (): void {
    $id = ($this->ready)(($this->patient)('Test Aid Careful'));
    ($this->as)(CT_CLERK)->post("/centre/claims/{$id}/send");
    ($this->round)(65);
    ($this->as)(CT_CLERK)->get('/centre/claims/side')->assertInertia(fn (AssertableInertia $p) => $p->component('centre/ClaimSides')->where('page.rows.0.state', 'todo')->where('page.rows.0.ours', null));
    ($this->say)($id, ['kind' => 'less', 'amount' => '510.35'])->assertSessionHasErrors('amount');
    // One cent is a difference, and it needs a reason.
    ($this->say)($id, ['kind' => 'less', 'amount' => '408.27'])->assertSessionHasErrors('reason');
    expect(($this->in)(fn (): int => ClaimSide::query()->count()))->toBe(0);
    ($this->say)($id, ['kind' => 'less', 'amount' => '408.27', 'reason' => 'ours', 'words' => 'No'])->assertSessionHasErrors('words');
    ($this->say)($id, ['kind' => 'less', 'amount' => '408.27', 'reason' => 'ours', 'words' => 'Ours is one cent too high'])->assertSessionHas('message.kind', 'done');
    ($this->as)(CT_CLERK)->get('/centre/claims/side')->assertInertia(fn (AssertableInertia $p) => $p->where('page.rows.0.state', 'differs')->where('page.rows.0.ours.cents', 40_828)->where('page.rows.0.theirs.cents', 40_827)->where('page.numbers.open', 1)->where('page.schemes.0.inRow', 0));
    ($this->say)($id, ['kind' => 'less', 'amount' => '408.28'])->assertSessionHas('message.kind', 'done');
    ($this->as)(CT_CLERK)->get('/centre/claims/side')->assertInertia(fn (AssertableInertia $p) => $p->where('page.rows.0.state', 'same')->where('page.numbers.open', 0)->where('page.schemes.0.inRow', 1));
    // Both lines stay, and nobody changes them.
    expect(($this->in)(fn (): int => ClaimSide::query()->count()))->toBe(2)->and(fn () => ($this->in)(fn () => DB::transaction(fn () => ClaimSide::query()->update(['cents' => 1]))))->toThrow(QueryException::class);
    expect(($this->in)(fn (): string => (string) json_encode(DB::table('claim_sides')->get())))->not->toContain('one cent');
});

it('counts in a row from the newest, and starts again when our program was wrong', function (): void {
    $p = ($this->patient)('Test Aid Fast');
    $ids = [];

    foreach (['same', 'ours', 'same', 'theirs', 'same'] as $what) {
        $ids[] = $id = ($this->ready)($p);
        ($this->as)(CT_CLERK)->post("/centre/claims/{$id}/send");
        ($this->round)(65);
        ($this->say)($id, $what === 'same' ? ['kind' => 'paid'] : ['kind' => 'none', 'reason' => $what, 'words' => 'We looked at both']);
    }

    // Two are the same after the one where ours was wrong. A mistake of the other system does not count, and does not stop it.
    ($this->as)(CT_CLERK)->get('/centre/claims/side')->assertInertia(fn (AssertableInertia $x) => $x->where('page.schemes.0.inRow', 2)->where('page.schemes.0.enough', false)->where('page.numbers.same', 3));
    // The medical aid sends one back after it was compared.
    ($this->in)(fn () => app(ClaimDesk::class)->back($ids[4], true, 'Wrong code', $this->centre, $this->owner));
    ($this->as)(CT_CLERK)->get('/centre/claims/side')->assertInertia(fn (AssertableInertia $x) => $x->where('page.rows.0.id', $ids[4])->where('page.rows.0.state', 'moved')->where('page.schemes.0.inRow', 1));
});

it('adds a second answer to the first when it compares', function (): void {
    $id = ($this->ready)(($this->patient)('Test Aid Careful'));
    ($this->as)(CT_CLERK)->post("/centre/claims/{$id}/send");
    ($this->round)(65);
    ($this->in)(function () use ($id): void {
        $answers = app(ClaimAnswers::class);
        $answers->book($id, (string) Claim::query()->findOrFail($id)->answer_id, 40_828, $this->centre, $this->owner);
        $answers->byHand($id, ['number' => '', 'day' => '2027-09-06', 'reference' => '', 'needs' => false, 'words' => '', 'lines' => [['cents' => 5_000, 'code' => '', 'words' => 'A little more']]], (string) str()->uuid(), $this->centre, $this->owner);
    });
    ($this->say)($id, ['kind' => 'less', 'amount' => '458.28'])->assertSessionHasNoErrors()->assertSessionHas('message.title', 'Both say the same');
});

it('takes the claim of a cancelled bill back, once, and says when it is too late', function (): void {
    $cancel = fn (string $id) => ($this->in)(fn () => app(BillMaker::class)->credit(Bill::query()->findOrFail(Claim::query()->findOrFail($id)->bill_id), 'Wrong person', $this->centre, $this->owner));
    $id = ($this->ready)(($this->patient)('Test Aid Fast'));
    ($this->as)(CT_CLERK)->post("/centre/claims/{$id}/send");
    ($this->as)(CT_CLERK)->post("/centre/claims/{$id}/take-back")->assertSessionHas('message.kind', 'stopped');
    $cancel($id);
    ($this->as)(CT_CLERK)->get("/centre/claims/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('claim.takeBack.state', 'none'));
    ($this->as)(CT_CLERK)->post("/centre/claims/{$id}/take-back")->assertSessionHas('message.kind', 'done');
    ($this->as)(CT_CLERK)->post("/centre/claims/{$id}/take-back")->assertSessionHas('message.kind', 'stopped');
    ($this->as)(CT_CLERK)->get("/centre/claims/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('claim.takeBack.state', 'done'));
    expect(($this->in)(fn (): array => LinkJob::query()->orderBy('created_at')->orderBy('id')->pluck('state', 'kind')->all()))->toBe(['send' => 'done', 'back' => 'done']);
    ($this->as)(CT_CLERK)->get('/centre/claims/side')->assertInertia(fn (AssertableInertia $p) => $p->has('page.gone', 0));
    $late = ($this->ready)(($this->patient)('Another Scheme', '7'));
    ($this->as)(CT_CLERK)->post("/centre/claims/{$late}/send");
    $cancel($late);
    ($this->as)(CT_CLERK)->post("/centre/claims/{$late}/take-back");
    ($this->as)(CT_CLERK)->get("/centre/claims/{$late}")->assertInertia(fn (AssertableInertia $p) => $p->where('claim.takeBack.state', 'refused')->where('claim.takeBack.reason', 'TEST: It is paid already. Call us, and pay it back.'));
    ($this->as)(CT_CLERK)->get('/centre/claims/side')->assertInertia(fn (AssertableInertia $p) => $p->has('page.gone', 1)->where('page.gone.0.id', $late));
    // It never left: there is nothing to take back.
    $here = ($this->ready)(($this->patient)('Test Aid Fast'));
    $cancel($here);
    ($this->as)(CT_CLERK)->get("/centre/claims/{$here}")->assertInertia(fn (AssertableInertia $p) => $p->where('claim.takeBack', null));
});

it('is right to the cent in 60 ways that money can go, and finds each difference that was put in', function (): void {
    $seed = random_int(1, 1_000_000);
    mt_srand($seed);
    $people = array_map(fn (int $i): Patient => ($this->patient)('Demo Scheme Blue'), range(1, 5));
    $ids = [];
    $wrong = [];

    for ($n = 0; $n < 60; $n++) {
        $what = array_slice([[0, 1, 2], [0, 1], [0, 2], [1, 2], [0]][mt_rand(0, 4)], 0);
        $ids[] = $id = ($this->ready)($people[$n % 5], $what);
        ($this->in)(function () use ($id, $what, &$wrong): void {
            Claim::query()->findOrFail($id)->forceFill(['state' => 'given', 'given' => ['way' => 'site', 'on' => '2027-09-06', 'reference' => '', 'by' => 'x']])->save();
            $lines = array_map(fn (int $i): array => ['cents' => mt_rand(0, 3) === 0 ? $this->services[$i][1] : mt_rand(0, $this->services[$i][1]), 'code' => '', 'words' => 'x'], $what);
            $said = array_sum(array_column($lines, 'cents'));
            $answers = app(ClaimAnswers::class);
            $answers->byHand($id, ['number' => '', 'day' => '2027-09-06', 'reference' => '', 'needs' => false, 'words' => '', 'lines' => $lines], (string) str()->uuid(), $this->centre, $this->owner);
            $way = mt_rand(0, 5);

            if ($way > 0) {
                // One time in five less comes than they said, by some cents.
                $less = $way === 1 && $said > 0 ? mt_rand(1, min(99, $said)) : 0;
                $less > 0 && $wrong[$id] = -$less;
                $answers->book($id, (string) Claim::query()->findOrFail($id)->answer_id, $said - $less, $this->centre, $this->owner);
            }

            $bill = Claim::query()->with(['bill.payments', 'bill.creditNote'])->findOrFail($id)->bill;
            $open = $bill->open();
            $next = mt_rand(0, 3);
            $next === 1 && $open > 0 && app(CashDesk::class)->receive($bill, PayWay::Card, mt_rand(1, $open), (string) str()->uuid(), Country::of('ZA'), $this->owner);
            $next === 2 && $open > 0 && app(BillMaker::class)->letGo($bill, $open, 'A small rest', $this->centre, $this->owner);
        });
    }

    $found = ($this->in)(fn (): array => app(ExactMoney::class)->of(Claim::query()->with(['bill.lines', 'bill.payments', 'bill.creditNote'])->whereKey($ids)->get()->toBase()));
    $items = array_column($found['items'], 'cents', 'claimId');
    ksort($items);
    ksort($wrong);
    expect($items)->toBe($wrong, "Seed {$seed}")->and(count($found['items']))->toBe(count($wrong))->and($found['sums'])->toHaveCount(60);

    foreach ($found['sums'] as $s) {
        expect($s['came'] + $s['own'] + $s['credited'] + $s['open'])->toBe($s['asked'], "Seed {$seed}")->and($s['open'])->toBeGreaterThanOrEqual(0);
    }
});

it('puts a mistake of a program first, with the amount', function (): void {
    $id = ($this->ready)(($this->patient)('Test Aid Fast'));
    ($this->in)(function () use ($id): void {
        $c = Claim::query()->findOrFail($id);
        $c->forceFill(['state' => 'given', 'packet' => [...(array) $c->packet, 'total' => 51_036]])->save();
        $items = app(ExactMoney::class)->of(Claim::query()->with(['bill.lines', 'bill.payments', 'bill.creditNote'])->whereKey($id)->get()->toBase())['items'];
        expect($items)->toHaveCount(1)->and($items[0]['hard'])->toBeTrue()->and($items[0]['title'])->toBe('The claim asks for another amount than the bill');
    });
});

it('is closed for others, and gone when it is switched off', function (): void {
    ($this->as)(CT_NURSE)->get('/centre/claims/side')->assertForbidden();
    ($this->as)(CT_CLERK)->get('/centre/claims')->assertInertia(fn (AssertableInertia $p) => $p->where('board.side', true));
    $id = ($this->ready)(($this->patient)('Test Aid Fast'));
    ($this->as)(CT_CLERK)->post("/centre/claims/{$id}/send");
    ($this->turn)(['claims', 'claims-link', 'claims-answers']);
    ($this->as)(CT_CLERK)->get('/centre/claims/side')->assertNotFound();
    ($this->as)(CT_CLERK)->post("/centre/claims/{$id}/side", ['kind' => 'paid'])->assertNotFound();
    ($this->as)(CT_CLERK)->post("/centre/claims/{$id}/take-back")->assertNotFound();
    ($this->as)(CT_CLERK)->get('/centre/claims')->assertInertia(fn (AssertableInertia $p) => $p->where('board.side', false));
    // The link itself works as before.
    expect(($this->claim)($id)->state)->toBe('given');
});
