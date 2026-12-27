<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Bills\BillDraft;
use App\Bills\BillMaker;
use App\Bills\Payment;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Claims\Claim;
use App\Claims\ClaimAnswer;
use App\Claims\ClaimBatch;
use App\Claims\ClaimDesk;
use App\Claims\ClaimNumbers;
use App\Claims\ClaimPacket;
use App\Claims\ClaimRules;
use App\Claims\ClaimService;
use App\Claims\CodeBook;
use App\Claims\LinkCall;
use App\Connections\CentreConnection;
use App\Country\Country;
use App\Diary\WorkHours;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\OwnPart\OwnPart;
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

const CA_OWNER = '0821646001';
const CA_CLERK = '0821646002';
const CA_DESK = '0821646003';
const CA_NURSE = '0821646004';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-06 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', CA_OWNER);
    $this->turn = function (array $keys = ['claims', 'claims-link', 'claims-answers']): void {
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

        foreach ([[CA_CLERK, 'Femi', 'billing-and-claims'], [CA_DESK, 'Eve', 'receptionist'], [CA_NURSE, 'Dora', 'nurse']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $this->owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->visit = app(PriceBook::class)->add(['name' => 'Doctor visit', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'standard'], $this->owner);
        app(PriceBook::class)->set($this->visit, Payer::MedicalAid, 50000, '2027-09-06', null, Country::of('ZA'), $this->owner);
        ClaimService::create(['service_id' => $this->visit->id, 'code' => 'X1']);
        app(ClaimNumbers::class)->save(['centre' => '1234567', 'people' => [$this->owner->id => ['practice' => '7654321', 'registration' => 'MP 1']]]);
        app(CodeBook::class)->use(app(CodeBook::class)->load("Code;Description;Valid_ICD10_ClinicalUse;Valid_ICD10_Primary\nQX1.0;Demo;Y;Y\n", 'Invented', 'Made up', $this->owner)->id, $this->owner);
        CentreConnection::create(['kind' => 'claims', 'service' => 'test', 'keys' => ['word' => 'yes'], 'test_ok' => true, 'tested_at' => now()]);

        for ($d = 1; $d <= 7; $d++) {
            WorkHours::create(['staff_member_id' => $this->owner->id, 'weekday' => $d, 'starts' => '08:00', 'ends' => '17:00']);
        }
    });
    // The last number of the membership decides what the test switch answers.
    $this->patient = fn (string $member): Patient => ($this->in)(fn (): Patient => app(PatientBook::class)->register(new PatientDetails(['Anna', 'Bongani', 'Carl', 'Dineo', 'Elsa', 'Farouk', 'Gugu', 'Henk', 'Imke', 'Jabu', 'Kabelo', 'Lwazi', 'Mpho', 'Nils', 'Olga', 'Palesa', 'Quinton', 'Rethabile', 'Suzette', 'Thabang'][(int) $member % 100], ['Abrahams', 'Baloyi', 'Coetzee', 'Dlamini', 'Erasmus', 'Fakir', 'Gumede', 'Hugo', 'Isaacs', 'Joubert', 'Kunene', 'Lubbe', 'Maseko', 'Norton', 'Olivier', 'Phiri', 'Quvane', 'Roux', 'Sibiya', 'Tshabalala'][(int) $member % 100], '19'.(40 + (int) $member % 60).'-05-01', 'male', 'none', null, null, 'medical_aid', ['scheme' => 'Test Scheme', 'plan' => '', 'member' => $member, 'dependant' => '00']), [], 40, $this->owner));
    $this->ready = function (string $member): string {
        $p = ($this->patient)($member);

        return ($this->in)(function () use ($p): string {
            $desk = app(ClaimDesk::class);
            $bill = app(BillMaker::class)->make(new BillDraft($p->id, 'medical_aid', $this->owner->id, [['service' => $this->visit->id, 'quantity' => 1]], '', '', '', 50000, (string) str()->uuid()), $this->centre, $this->owner);
            $claim = Claim::query()->where('bill_id', $bill instanceof Bill ? $bill->id : '')->sole();
            $desk->agree($p, true, 'here', $this->centre, $this->owner);
            $desk->member($p, 'Main Member');
            // Straight to the state: what makes a claim ready stands in ClaimsTest.
            $claim->update(['looked' => array_keys(app(ClaimRules::class)->problems), 'state' => 'ready', 'codes' => [['code' => 'QX1.0', 'words' => 'SECRET illness']], 'confirmed_at' => now(), 'confirmed_by' => $this->owner->id, 'packet' => app(ClaimPacket::class)->make($claim, $this->centre)]);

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
});

it('sends a group with one tap, each claim once, and names what is not ready', function (): void {
    $ids = array_map($this->ready, ['100', '107', '102']);
    // One is changed after it was finished: the patient says no.
    $no = ($this->ready)('103');
    ($this->in)(fn () => app(ClaimDesk::class)->agree(Patient::query()->findOrFail(Claim::query()->findOrFail($no)->patient_id), false, 'here', $this->centre, $this->owner));
    $first = ($this->as)(CA_CLERK)->post('/centre/claims/send', ['ids' => [...$ids, $no]]);
    $first->assertRedirect('/centre/claims/answers')->assertSessionHas('message.kind', 'done')->assertSessionHas('claims_left', fn (array $l): bool => count($l) === 1 && $l[0]['id'] === $no);
    expect(array_map(fn (string $id): string => ($this->claim)($id)->state, $ids))->toBe(['given', 'given', 'given'])->and(($this->claim)($no)->state)->not->toBe('given');
    // The same tap again: nothing goes out twice.
    ($this->as)(CA_CLERK)->post('/centre/claims/send', ['ids' => $ids])->assertSessionHas('message.kind', 'stopped');
    expect(($this->calls)())->toBe(['send yes', 'send yes', 'send yes'])->and(($this->in)(fn () => ClaimBatch::query()->get(['number', 'many', 'cents'])->toArray()))->toBe([['number' => 1, 'many' => 3, 'cents' => 150000]]);
});

it('reads each answer in plain words, and books nothing by itself', function (string $member, string $kind, int $cents, ?string $until): void {
    $id = ($this->ready)($member);
    ($this->as)(CA_CLERK)->post('/centre/claims/send', ['ids' => [$id]]);
    ($this->round)(5);
    ($this->round)(70);
    $answer = ($this->in)(fn (): ClaimAnswer => ClaimAnswer::query()->sole());
    expect([$answer->kind, $answer->cents, $answer->until, $answer->confirmed_at])->toBe([$kind, $cents, $until, null])->and(($this->claim)($id)->answer_kind)->toBe($kind);
    expect(($this->in)(fn (): array => [Payment::query()->count(), OwnPart::query()->count()]))->toBe([0, 0]);
    ($this->as)(CA_CLERK)->get('/centre/claims/answers')->assertInertia(fn (AssertableInertia $p) => $p->component('centre/ClaimAnswers')->has('page.work', 1)->where('page.work.0.said', $cents)->where('page.numbers.waiting', 0));
})->with([['100', 'paid', 50000, null], ['107', 'less', 40000, '2027-11-05'], ['103', 'less', 20000, '2027-11-05'], ['102', 'none', 0, '2027-11-05'], ['108', 'needs', 0, '2027-11-05']]);

it('writes money down only after a person has seen it, and only once', function (): void {
    $id = ($this->ready)('107');
    ($this->as)(CA_CLERK)->post("/centre/claims/{$id}/send");
    ($this->round)(5);
    $answer = ($this->claim)($id)->answer_id;
    ($this->as)(CA_CLERK)->post("/centre/claims/{$id}/answer/book", ['answer' => $answer, 'amount' => '400', 'seen' => false])->assertSessionHasErrors('seen');
    ($this->as)(CA_CLERK)->post("/centre/claims/{$id}/answer/book", ['answer' => $answer, 'amount' => '600', 'seen' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(CA_CLERK)->post("/centre/claims/{$id}/answer/book", ['answer' => $answer, 'amount' => '400', 'seen' => true])->assertSessionHas('message.kind', 'done');
    ($this->as)(CA_CLERK)->post("/centre/claims/{$id}/answer/book", ['answer' => $answer, 'amount' => '400', 'seen' => true])->assertSessionHas('message.kind', 'stopped');
    expect(($this->in)(fn (): array => Payment::query()->get()->map(fn (Payment $p): array => [$p->way->value, $p->amount_cents])->all()))->toBe([['medical_aid', 40000]])->and(($this->in)(fn () => OwnPart::query()->count()))->toBe(0);
    // Now somebody decides about the rest.
    ($this->as)(CA_CLERK)->get("/centre/claims/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('claim.answer.open', 10000)->where('claim.answer.now.confirmed.cents', 40000)->where('claim.answer.now.lines.0.words', 'TEST: We pay less for this service than you ask.'));
    ($this->as)(CA_CLERK)->get('/centre/claims/answers')->assertInertia(fn (AssertableInertia $p) => $p->where('page.work.0.step', 'rest'));
});

it('takes an answer by hand, asks why less, and never more than was asked for', function (): void {
    $id = ($this->ready)('100');
    ($this->in)(fn () => app(ClaimDesk::class)->given($id, 'site', '2027-09-06', 'WEB 1', $this->centre, $this->owner));
    $say = fn (array $line, array $more = []) => ($this->as)(CA_CLERK)->post("/centre/claims/{$id}/answer", ['key' => (string) str()->uuid(), 'day' => '2027-09-06', 'reference' => '', 'needs' => false, 'words' => '', 'lines' => [$line], ...$more]);
    $say(['amount' => '501', 'words' => ''])->assertSessionHasErrors('lines.0.amount');
    $say(['amount' => '300', 'words' => ''])->assertSessionHasErrors('lines.0.words');
    $say(['amount' => '300', 'words' => 'Limit'], ['day' => '2027-09-07'])->assertSessionHas('message.kind', 'stopped');
    $say(['amount' => '300', 'words' => 'Limit'])->assertSessionHas('message.kind', 'done');
    expect(($this->claim)($id)->answer_kind)->toBe('less');
    // The money of the first answer first, or it is forgotten.
    $say(['amount' => '200', 'words' => 'Rest'])->assertSessionHas('message.kind', 'stopped');
});

it('starts the days again when more was sent, and counts 60 days from the answer when it is corrected', function (): void {
    $id = ($this->ready)('108');
    ($this->as)(CA_CLERK)->post("/centre/claims/{$id}/send");
    ($this->round)(5);
    ($this->round)(60 * 24 * 10);
    ($this->as)(CA_CLERK)->post("/centre/claims/{$id}/answer/more", ['words' => 'Sent the report'])->assertSessionHas('message.kind', 'done');
    expect(($this->claim)($id)->answer_id)->toBeNull();
    // The old answer does not come back when the program asks again.
    ($this->round)(70);
    expect(($this->claim)($id)->answer_id)->toBeNull()->and(($this->in)(fn () => ClaimAnswer::query()->count()))->toBe(1);

    $none = ($this->ready)('102');
    ($this->as)(CA_CLERK)->post("/centre/claims/{$none}/send");
    ($this->round)(5);
    $until = ($this->in)(fn () => ClaimAnswer::query()->findOrFail(Claim::query()->findOrFail($none)->answer_id)->until);
    ($this->round)(60 * 24 * 5);
    ($this->as)(CA_CLERK)->post("/centre/claims/{$none}/back", ['words' => 'Wrong plan', 'theirs' => true])->assertRedirect();
    expect([($this->claim)($none)->state, ($this->claim)($none)->back_until, ($this->claim)($none)->answer_id])->toBe(['open', $until, null]);
});

it('shows every last day, the soonest first, and warns once', function (): void {
    [$open, $sent] = [($this->ready)('100'), ($this->ready)('102')];
    ($this->as)(CA_CLERK)->post("/centre/claims/{$sent}/send");
    ($this->round)(5);
    ($this->in)(fn () => Claim::query()->findOrFail($open)->update(['until' => '2027-09-20']));
    ($this->as)(CA_CLERK)->get('/centre/claims/answers')->assertInertia(fn (AssertableInertia $p) => $p->has('page.last', 1)->where('page.last.0.kind', 'send')->where('page.last.0.days', 14));
    app()->forgetScopedInstances();
    $this->artisan('claims:carry', ['--morning' => true])->assertSuccessful();
    app()->forgetScopedInstances();
    $this->artisan('claims:carry', ['--morning' => true])->assertSuccessful();
    expect(($this->in)(fn () => CentreMessage::query()->where('template', 'claims_last')->count()))->toBe(1);
    // Six weeks later the refused one is close too, and the other one is over.
    $this->travelTo(now()->addDays(43));
    ($this->as)(CA_CLERK)->get('/centre/claims/answers')->assertInertia(fn (AssertableInertia $p) => $p->has('page.last', 2)->where('page.last.0.kind', 'send')->where('page.last.1.kind', 'object'));
});

it('sends 20 test claims and answers every one', function (): void {
    $ids = array_map(fn (int $i): string => ($this->ready)((string) (200 + $i)), range(0, 19));
    ($this->as)(CA_CLERK)->post('/centre/claims/send', ['ids' => $ids])->assertSessionHas('message.kind', 'done');

    foreach ([2, 5, 16, 61, 241, 65] as $minutes) {
        ($this->round)($minutes);
    }

    $states = ($this->in)(fn (): array => Claim::query()->get()->countBy(fn (Claim $c): string => $c->state.($c->answer_kind === null ? '' : " {$c->answer_kind}"))->sortKeys()->all());
    // Two of each last number. 1 is no member for a question only, 5 is refused at once, 9 never answers.
    expect($states)->toBe(['given less' => 4, 'given needs' => 2, 'given none' => 2, 'given paid' => 8, 'going' => 2, 'open' => 2]);
});

it('stays closed for others and without the switch, and keeps what was written', function (): void {
    $id = ($this->ready)('107');
    ($this->as)(CA_CLERK)->post("/centre/claims/{$id}/send");

    foreach ([CA_DESK, CA_NURSE] as $who) {
        ($this->as)($who)->get('/centre/claims/answers')->assertForbidden();
        ($this->as)($who)->post('/centre/claims/send', ['ids' => [$id]])->assertForbidden();
    }

    ($this->turn)(['claims', 'claims-link']);
    ($this->round)(5);
    expect(($this->in)(fn () => ClaimAnswer::query()->count()))->toBe(0);
    ($this->as)(CA_CLERK)->get('/centre/claims/answers')->assertNotFound();
    ($this->as)(CA_CLERK)->get("/centre/claims/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('claim.answer', null));
    ($this->as)(CA_CLERK)->get('/centre/claims')->assertInertia(fn (AssertableInertia $p) => $p->where('board.answers', null));
});

it('lets nobody change what a medical aid said', function (string $column, mixed $value): void {
    $id = ($this->ready)('107');
    ($this->as)(CA_CLERK)->post("/centre/claims/{$id}/send");
    ($this->round)(5);
    ($this->in)(fn () => DB::table('claim_answers')->update([$column => $value]));
})->with([['cents', 1], ['body', 'x'], ['until', null]])->throws(QueryException::class, 'permission denied');
