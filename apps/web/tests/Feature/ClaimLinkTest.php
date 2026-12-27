<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Bills\BillDraft;
use App\Bills\BillMaker;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Claims\BenefitCheck;
use App\Claims\CarryLinkJob;
use App\Claims\Claim;
use App\Claims\ClaimDesk;
use App\Claims\ClaimLine;
use App\Claims\ClaimLink;
use App\Claims\ClaimPacket;
use App\Claims\ClaimRules;
use App\Claims\ClaimService;
use App\Claims\LinkCall;
use App\Claims\LinkJob;
use App\Claims\LinkState;
use App\Connections\Catalogue;
use App\Connections\CentreConnection;
use App\Country\Country;
use App\Diary\BookingWish;
use App\Diary\Diary;
use App\Diary\WorkHours;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Payer;
use App\Prices\PriceBook;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

const LK_OWNER = '0821645001';
const LK_CLERK = '0821645002';
const LK_DESK = '0821645003';
const LK_NURSE = '0821645004';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-06 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', LK_OWNER);
    $this->turn = function (array $keys = ['claims', 'claims-link']): void {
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

        foreach ([[LK_CLERK, 'Femi', 'billing-and-claims'], [LK_DESK, 'Eve', 'receptionist'], [LK_NURSE, 'Dora', 'nurse']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $this->owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->visit = app(PriceBook::class)->add(['name' => 'Doctor visit', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'standard'], $this->owner);
        app(PriceBook::class)->set($this->visit, Payer::MedicalAid, 50000, '2027-09-06', null, Country::of('ZA'), $this->owner);
        ClaimService::create(['service_id' => $this->visit->id, 'code' => 'X1']);
        CentreConnection::create(['kind' => 'claims', 'service' => 'test', 'keys' => ['word' => 'yes'], 'test_ok' => true, 'tested_at' => now()]);

        for ($d = 1; $d <= 7; $d++) {
            WorkHours::create(['staff_member_id' => $this->owner->id, 'weekday' => $d, 'starts' => '08:00', 'ends' => '17:00']);
        }
    });
    // The last number of the membership decides what the test switch answers.
    $this->patient = fn (string $member): Patient => ($this->in)(fn (): Patient => app(PatientBook::class)->register(new PatientDetails($member === '110' ? 'Willem' : 'Sipho', $member === '110' ? 'Zondo' : "Test{$member}", $member === '110' ? '1961-11-23' : '1980-05-01', 'male', 'none', null, null, 'medical_aid', ['scheme' => 'Test Scheme', 'plan' => '', 'member' => $member, 'dependant' => '00']), [], 40, $this->owner));
    $this->ready = function (string $member): string {
        $p = ($this->patient)($member);

        return ($this->in)(function () use ($p): string {
            $desk = app(ClaimDesk::class);
            $bill = app(BillMaker::class)->make(new BillDraft($p->id, 'medical_aid', $this->owner->id, [['service' => $this->visit->id, 'quantity' => 1]], '', '', '', 50000, (string) str()->uuid()), $this->centre, $this->owner);
            $claim = Claim::query()->where('bill_id', $bill instanceof Bill ? $bill->id : '')->sole();
            $desk->agree($p, true, 'here', $this->centre, $this->owner);
            // Straight to the state: what makes a claim ready stands in ClaimsTest.
            $claim->update(['state' => 'ready', 'codes' => [['code' => 'QX1.0', 'words' => 'SECRET illness']], 'confirmed_at' => now(), 'confirmed_by' => $this->owner->id, 'packet' => app(ClaimPacket::class)->make($claim, $this->centre)]);

            return $claim->id;
        });
    };
    $this->as = fn (string $who) => at($this, $who, $this->centre)->from('/centre/claims');
    $this->claim = fn (string $id): Claim => ($this->in)(fn (): Claim => Claim::query()->findOrFail($id));
    $this->calls = fn (): array => ($this->in)(fn (): array => LinkCall::query()->orderBy('id')->get()->map(fn (LinkCall $c): string => "{$c->what} {$c->result}")->all());
    $this->round = function (int $minutes): void {
        $this->travelTo(now()->addMinutes($minutes));
        app()->forgetScopedInstances();
        $this->artisan('claims:carry')->assertSuccessful();
    };
    $this->book = fn (Patient $p, string $day) => ($this->in)(fn () => app(Diary::class)->book(new BookingWish($this->visit->id, $this->owner->id, $day, '10:00', null, ''), $p->id, (string) str()->uuid(), $this->centre, $this->owner));
});

it('asks the medical aid by itself when somebody books, and gives every answer', function (string $member, string $active, string $left, ?int $cents): void {
    $p = ($this->patient)($member);
    ($this->book)($p, '2027-09-07');
    $check = ($this->in)(fn (): BenefitCheck => BenefitCheck::query()->sole());
    expect([$check->way, $check->active, $check->left_over, $check->cents])->toBe(['link', $active, $left, $cents]);
    // Known now: a second booking does not ask again.
    ($this->book)($p, '2027-09-08');
    expect(($this->in)(fn () => LinkJob::query()->count()))->toBe(1);
})->with([['100', 'yes', 'enough', 350000], ['101', 'no', 'unknown', null], ['102', 'yes', 'none', 0], ['103', 'yes', 'part', 20000]]);

it('asks about later visits in the morning, and never about somebody who pays or was not checked', function (): void {
    ($this->book)(($this->patient)('100'), '2027-09-20');
    expect(($this->in)(fn () => LinkJob::query()->count()))->toBe(0);
    $this->travelTo(now()->addDays(12));
    app()->forgetScopedInstances();
    $this->artisan('claims:carry', ['--morning' => true])->assertSuccessful();
    expect(($this->in)(fn () => [LinkJob::query()->sole()->why, BenefitCheck::query()->sole()->asked_by]))->toBe(['morning', null]);
    $new = ($this->patient)('110');
    ($this->in)(fn () => Patient::query()->whereKey($new->id)->update(['unchecked' => true]));
    ($this->book)($new, '2027-09-19');
    expect(($this->in)(fn () => LinkJob::query()->count()))->toBe(1);
});

it('sends a claim once, and the medical aid has it', function (): void {
    $id = ($this->ready)('100');
    ($this->as)(LK_CLERK)->post("/centre/claims/{$id}/send")->assertRedirect()->assertSessionMissing('message');
    $c = ($this->claim)($id);
    $given = ($this->in)(fn (): array => $c->given ?? []);
    expect($c->state)->toBe('given')->and($given['way'])->toBe('link')->and($given['reference'])->toStartWith('TEST ')->and(($this->calls)())->toBe(['send yes']);
    ($this->as)(LK_CLERK)->post("/centre/claims/{$id}/send")->assertSessionHas('message.kind', 'stopped');
    expect(($this->calls)())->toHaveCount(1);
});

it('opens a refused claim again with the reason and 60 days', function (): void {
    $id = ($this->ready)('105');
    ($this->as)(LK_CLERK)->post("/centre/claims/{$id}/send")->assertRedirect();
    $c = ($this->claim)($id);
    expect([$c->state, $c->back_until, $c->packet])->toBe(['open', '2027-11-05', null]);
    ($this->as)(LK_CLERK)->get("/centre/claims/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('claim.link.job.state', 'refused')->where('claim.link.job.reason', 'The dependant code does not belong to this member.'));
});

it('asks first what became of a claim when the line broke, and never sends it twice', function (): void {
    $id = ($this->ready)('106');
    ($this->as)(LK_CLERK)->post("/centre/claims/{$id}/send");
    expect(($this->claim)($id)->state)->toBe('going')->and(($this->calls)())->toBe(['send silent']);
    // Nobody changes it while it is out.
    ($this->as)(LK_CLERK)->post("/centre/claims/{$id}/close", ['reason' => 'self'])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(LK_CLERK)->post("/centre/claims/{$id}/stop", ['words' => 'By hand'])->assertSessionHas('message.kind', 'stopped');
    ($this->round)(2);
    expect(($this->claim)($id)->state)->toBe('given')->and(($this->calls)())->toBe(['send silent', 'status yes']);
});

it('sends again when it never arrived', function (): void {
    $id = ($this->ready)('104');
    ($this->as)(LK_CLERK)->post("/centre/claims/{$id}/send");
    ($this->round)(2);
    expect(($this->claim)($id)->state)->toBe('given')->and(($this->calls)())->toBe(['send silent', 'status new', 'send yes']);
});

it('gives up after some tries, says so, and goes on only by a person', function (): void {
    $id = ($this->ready)('109');
    ($this->as)(LK_CLERK)->post("/centre/claims/{$id}/send");

    foreach ([2, 6, 16, 61, 241] as $minutes) {
        ($this->round)($minutes);
    }

    $job = fn (): LinkJob => ($this->in)(fn (): LinkJob => LinkJob::query()->sole());
    expect([$job()->state, $job()->tries])->toBe(['lost', 6])->and(($this->claim)($id)->state)->toBe('going')->and(LinkState::query()->sole()->lost)->toBe(1);
    ($this->round)(600);
    expect($job()->tries)->toBe(6);
    ($this->as)(LK_CLERK)->post("/centre/claims/{$id}/again")->assertRedirect();
    expect($job()->state)->toBe('waiting')->and(($this->calls)())->toContain('status new');
    ($this->as)(LK_CLERK)->post("/centre/claims/{$id}/stop", ['words' => 'They do not have it'])->assertSessionHas('message.kind', 'done');
    expect([$job()->state, ($this->claim)($id)->state])->toBe(['stopped', 'ready']);
});

it('waits without losing anything when the keys are wrong or the link is off', function (): void {
    $id = ($this->ready)('100');
    ($this->in)(fn () => CentreConnection::query()->sole()->update(['keys' => ['word' => 'wrong']]));
    ($this->as)(LK_CLERK)->post("/centre/claims/{$id}/send");
    $job = fn (): LinkJob => ($this->in)(fn (): LinkJob => LinkJob::query()->sole());
    expect([$job()->state, $job()->tries])->toBe(['waiting', 0])->and(LinkState::query()->sole()->state)->toBe('down');
    ($this->in)(fn () => CentreConnection::query()->sole()->update(['active' => false]));
    ($this->round)(16);
    expect($job()->note)->toBe('The link is off.')->and(LinkState::query()->sole()->state)->toBe('off');
    ($this->in)(fn () => CentreConnection::query()->sole()->update(['active' => true, 'keys' => ['word' => 'yes']]));
    ($this->round)(16);
    expect(($this->claim)($id)->state)->toBe('given')->and(LinkState::query()->sole()->state)->toBe('works');
});

it('knows that something may have left when the program stops in the middle', function (): void {
    Queue::fake();
    $id = ($this->ready)('100');
    ($this->as)(LK_CLERK)->post("/centre/claims/{$id}/send");
    $job = ($this->in)(fn (): string => LinkJob::query()->sole()->id);
    Queue::assertPushed(CarryLinkJob::class, 1);
    // Only the first half ran.
    expect(($this->in)(fn (): bool => app(ClaimLink::class)->depart($job)))->toBeTrue()->and(($this->in)(fn (): bool => app(ClaimLink::class)->depart($job)))->toBeFalse();
    ($this->round)(4);
    expect(($this->calls)())->toBe(['status new', 'send yes']);
});

it('stops a claim when the patient says no before it arrived, or the bill is cancelled', function (): void {
    Queue::fake();
    $no = ($this->ready)('100');
    $gone = ($this->ready)('110');
    ($this->as)(LK_CLERK)->post("/centre/claims/{$no}/send");
    ($this->as)(LK_CLERK)->post("/centre/claims/{$gone}/send");
    ($this->in)(function () use ($no, $gone): void {
        app(ClaimDesk::class)->agree(Patient::query()->findOrFail(Claim::query()->findOrFail($no)->patient_id), false, 'here', $this->centre, $this->owner);
        app(BillMaker::class)->credit(Bill::query()->findOrFail(Claim::query()->findOrFail($gone)->bill_id), 'Wrong', $this->centre, $this->owner);
    });
    ($this->round)(1);
    expect([($this->claim)($no)->state, ($this->claim)($gone)->state])->toBe(['open', 'gone'])->and(($this->calls)())->toBe([])->and(($this->in)(fn () => LinkJob::query()->where('state', 'stopped')->count()))->toBe(2);
});

it('keeps no name, no membership and no illness in clear words', function (): void {
    $id = ($this->ready)('774411225');
    ($this->as)(LK_CLERK)->post("/centre/claims/{$id}/send");
    $raw = ($this->in)(fn (): string => json_encode([DB::table('link_jobs')->get(), DB::table('link_calls')->get(), DB::table('claims')->get(), DB::table('claim_links')->get(), DB::table('activities')->get()], JSON_THROW_ON_ERROR));

    foreach (['QX1.0', 'SECRET', '774411225', 'Sipho', 'dependant code'] as $word) {
        expect($raw)->not->toContain($word);
    }

    expect(fn () => ($this->in)(fn () => LinkCall::query()->delete()))->toThrow(QueryException::class);
});

it('shows HQ only which links work', function (): void {
    ($this->as)(LK_CLERK)->post('/centre/claims/'.($this->ready)('109').'/send');
    $page = at($this, '0820000001')->get('/hq/claims-links');
    $page->assertInertia(fn (AssertableInertia $p) => $p->component('hq/ClaimLinks')->where('page.rows.0.name', 'Sunrise')->where('page.rows.0.state', 'works')->where('page.rows.0.waiting', 1)->where('page.numbers.works', 1))->assertDontSee('Sipho')->assertDontSee('Test109');
});

it('opens the test switch only on a test system, and nothing in practice', function (): void {
    ($this->in)(fn () => expect(app(ClaimLink::class)->works($this->centre))->toBeTrue());
    config(['platform.demo' => false]);
    app()->forgetInstance(Catalogue::class);
    expect(fn () => app(Catalogue::class)->claims('test'))->toThrow(Refusal::class)->and(array_column(app(Catalogue::class)->kinds(false), 'kind'))->not->toContain('claims');
});

it('lets each role do its own part', function (): void {
    $p = ($this->patient)('100');
    ($this->as)(LK_DESK)->post("/centre/claims/patients/{$p->id}/ask-now")->assertRedirect();
    ($this->as)(LK_DESK)->get("/centre/claims/patients/{$p->id}")->assertInertia(fn (AssertableInertia $i) => $i->where('page.link.works', true)->where('page.checks.0.way', 'link'));
    ($this->as)(LK_DESK)->get('/centre/claims/link')->assertForbidden();
    ($this->as)(LK_NURSE)->post("/centre/claims/patients/{$p->id}/ask-now")->assertForbidden();
    ($this->as)(LK_CLERK)->get('/centre/claims/link')->assertInertia(fn (AssertableInertia $i) => $i->component('centre/ClaimLink')->where('page.numbers.asked', 1)->where('page.log.0.result', 'yes'));
    // Nobody types an answer of the link by hand.
    ($this->as)(LK_DESK)->post("/centre/claims/patients/{$p->id}/asked", ['way' => 'link', 'active' => 'yes', 'left' => 'enough', 'key' => (string) str()->uuid()])->assertSessionHasErrors('way');
});

it('goes back to by hand when the switch is off', function (): void {
    $id = ($this->ready)('100');
    ($this->turn)(['claims']);
    ($this->as)(LK_CLERK)->post("/centre/claims/{$id}/send")->assertNotFound();
    ($this->as)(LK_CLERK)->get('/centre/claims/link')->assertNotFound();
    ($this->as)(LK_CLERK)->get("/centre/claims/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('claim.link', null));
    ($this->book)(($this->patient)('110'), '2027-09-07');
    expect(($this->in)(fn () => LinkJob::query()->count()))->toBe(0);
    ($this->as)(LK_CLERK)->post("/centre/claims/{$id}/given", ['way' => 'paper', 'on' => '2027-09-06'])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn () => ClaimLine::query()->where('claim_id', $id)->count()))->toBeGreaterThan(1)->and(app(ClaimRules::class)->linkMinutes)->toHaveCount(5);
});
