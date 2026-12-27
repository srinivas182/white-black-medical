<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Bills\Payment;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Claims\BenefitCheck;
use App\Claims\Claim;
use App\Claims\ClaimLine;
use App\Claims\CodeBook;
use App\Claims\CodeList;
use App\Country\Country;
use App\Identity\Phone;
use App\Notes\Note;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Payer;
use App\Prices\PriceBook;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

const CL_OWNER = '0821644001';
const CL_DOCTOR = '0821644002';
const CL_OTHER = '0821644003';
const CL_CLERK = '0821644004';
const CL_DESK = '0821644005';
const CL_NURSE = '0821644006';
// Made up. These are no real codes.
const CL_LIST = "Code;Description;Valid_ICD10_ClinicalUse;Valid_ICD10_Primary\nQX1;Invented illness;N;N\nQX1.1;Invented illness of the ear;Y;Y\nQX1.2;Invented illness of the nose;Y;N\nSX9.1;Invented injury of the toe;Y;Y\nWX9.1;Invented fall from a chair;Y;N\nnot a code;Heading;Y;Y\n";

beforeEach(function (): void {
    Storage::fake(config('platform.papers_disk'));
    $this->travelTo(new DateTimeImmutable('2027-09-06 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', CL_OWNER);
    $this->turn = function (bool $on): void {
        Update::query()->delete();
        $on && Update::query()->create(['key' => 'claims', 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        app()->forgetScopedInstances();
    };
    ($this->turn)(true);
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $this->ids = [];
    ($this->in)(function (): void {
        $this->owner = StaffMember::query()->oldest()->firstOrFail();

        foreach ([[CL_DOCTOR, 'Dr Bongi', 'doctor-and-solo-gp'], [CL_OTHER, 'Dr Cele', 'doctor-and-solo-gp'], [CL_CLERK, 'Femi', 'billing-and-claims'], [CL_DESK, 'Eve', 'receptionist'], [CL_NURSE, 'Dora', 'nurse']] as [$phone, $name, $role]) {
            $this->ids[$phone] = app(Team::class)->invite(Phone::from($phone), $name, [$role], $this->owner)->id;
        }

        StaffMember::query()->update(['status' => 'active']);
        $book = app(PriceBook::class);
        $country = Country::of('ZA');
        $this->visit = $book->add(['name' => 'Doctor visit', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'standard'], $this->owner);
        $this->shot = $book->add(['name' => 'Injection', 'kind' => 'treatment', 'minutes' => 10, 'vat_kind' => 'standard'], $this->owner);
        $book->set($this->visit, Payer::MedicalAid, 50000, '2027-09-06', null, $country, $this->owner);
        $book->set($this->shot, Payer::MedicalAid, 10000, '2027-09-06', null, $country, $this->owner);
        $this->sipho = app(PatientBook::class)->register(new PatientDetails('Sipho', 'Khumalo', '1980-05-01', 'male', 'none', null, '+27821234567', 'medical_aid', ['scheme' => 'Test Scheme', 'plan' => 'Basic', 'member' => '12345', 'dependant' => '00']), [], 40, $this->owner)->id;
    });
    $this->bill = function (array $change = []): string {
        at($this, CL_DESK, $this->centre)->post("/centre/patients/{$this->sipho}/bill", ['key' => (string) str()->uuid(), 'payer' => 'medical_aid', 'doctor' => $this->ids[CL_DOCTOR], 'lines' => [['service' => $this->visit->id, 'quantity' => 1]], 'expected' => 50000, ...$change])->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn () => Bill::query()->latest('number')->firstOrFail()->id);
    };
    $this->claim = fn (string $bill): Claim => ($this->in)(fn () => Claim::query()->with('bill')->where('bill_id', $bill)->sole());
    $this->as = fn (string $who) => at($this, $who, $this->centre)->from('/centre/claims');
    $this->keys = function (string $id, string $who = CL_CLERK): array {
        $keys = [];
        ($this->as)($who)->get("/centre/claims/{$id}")->assertOk()->assertInertia(function (AssertableInertia $p) use (&$keys): void {
            $keys = array_column($p->toArray()['props']['claim']['problems'], 'key');
        });

        return $keys;
    };
    $this->list = function (): void {
        ($this->as)(CL_CLERK)->post('/centre/claims/setup/lists', ['title' => 'Test list', 'source' => 'Made up for this test', 'may' => true, 'file' => UploadedFile::fake()->createWithContent('codes.csv', CL_LIST)])->assertSessionHas('message.title', '5 codes are read');
        ($this->as)(CL_CLERK)->post('/centre/claims/setup/lists/'.($this->in)(fn () => CodeList::query()->sole()->id))->assertSessionHas('message.kind', 'done');
    };
    // Everything that a claim needs, once.
    $this->setUp = function (): void {
        ($this->list)();
        ($this->as)(CL_CLERK)->put('/centre/claims/setup/numbers', ['centre' => '1234567', 'people' => [$this->ids[CL_DOCTOR] => ['practice' => '7654321', 'registration' => 'MP 1']]])->assertSessionHas('message.kind', 'done');
        ($this->as)(CL_CLERK)->put("/centre/claims/setup/services/{$this->visit->id}", ['code' => 'x1'])->assertSessionHas('message.kind', 'done');
        ($this->as)(CL_DESK)->put("/centre/claims/patients/{$this->sipho}/member", ['member' => 'Khumalo S'])->assertSessionHas('message.kind', 'done');
        ($this->as)(CL_DESK)->post("/centre/claims/patients/{$this->sipho}/agree", ['yes' => true, 'way' => 'paper'])->assertSessionHas('message.kind', 'done');
        ($this->as)(CL_DESK)->post("/centre/claims/patients/{$this->sipho}/asked", ['way' => 'phone', 'active' => 'yes', 'left' => 'enough', 'amount' => '1 200', 'reference' => 'R1', 'key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'done');
    };
    $this->confirm = fn (string $id, array $codes = ['QX1.1'], string $who = CL_DOCTOR) => ($this->as)($who)->put("/centre/claims/{$id}/codes", ['codes' => array_map(fn (string $c): array => ['code' => $c, 'words' => 'Words'], $codes)]);
});

it('starts a claim with each bill of a medical aid, and shows everything that is missing', function (): void {
    $c = ($this->claim)(($this->bill)());
    expect([$c->state, $c->day, $c->until, $c->person_id])->toBe(['open', '2027-09-06', '2028-01-06', $this->ids[CL_DOCTOR]])
        ->and(($this->keys)($c->id))->toEqualCanonicalizing(['no_codes', 'service_code', 'centre_number', 'person_number', 'no_visit', 'member_name', 'agree', 'no_check']);
    ($this->as)(CL_CLERK)->post("/centre/claims/{$c->id}/ready", ['looked' => []])->assertSessionHas('message.kind', 'stopped');
    // A bill that the patient pays makes no claim.
    ($this->in)(fn () => app(PriceBook::class)->set($this->visit, Payer::Cash, 40000, '2027-09-06', null, Country::of('ZA'), $this->owner));
    ($this->bill)(['payer' => 'cash', 'expected' => 40000]);
    expect(($this->in)(fn () => Claim::query()->count()))->toBe(1);
});

it('goes from the bill to a finished claim with everything that the law asks', function (): void {
    ($this->setUp)();
    $id = ($this->claim)(($this->bill)())->id;
    ($this->confirm)($id)->assertSessionHas('message.title', 'Confirmed');
    expect(($this->keys)($id))->toBe(['no_visit']);
    ($this->as)(CL_CLERK)->post("/centre/claims/{$id}/ready", ['looked' => []])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(CL_CLERK)->post("/centre/claims/{$id}/ready", ['looked' => ['no_visit']])->assertSessionHas('message.title', 'The claim is ready');
    ($this->as)(CL_CLERK)->get("/centre/claims/{$id}/paper")->assertInertia(fn (AssertableInertia $p) => $p->component('centre/ClaimPaper')->where('claim.member', 'Khumalo S')->where('claim.patient.name', 'Sipho Khumalo')->where('claim.aid.scheme', 'Test Scheme')->where('claim.aid.member', '12345')
        ->where('claim.centre.practice', '1234567')->where('claim.person', ['name' => 'Dr Bongi', 'practice' => '7654321', 'registration' => 'MP 1'])->where('claim.codes', ['QX1.1'])->where('claim.lines.0.code', 'X1')->where('claim.day', '2027-09-06')->where('claim.total', 50000));
    // Finished: nobody changes it without opening it again.
    ($this->confirm)($id, ['QX1.2'])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(CL_CLERK)->post("/centre/claims/{$id}/given", ['way' => 'site', 'on' => '2027-09-07'])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(CL_CLERK)->post("/centre/claims/{$id}/given", ['way' => 'site', 'on' => '2027-09-06', 'reference' => 'AB 9'])->assertSessionHas('message.kind', 'done');
    ($this->as)(CL_CLERK)->post("/centre/claims/{$id}/back", ['words' => 'Wrong dependant', 'theirs' => true])->assertSessionHas('message.title', 'It is open again');
    $c = ($this->in)(fn () => Claim::query()->sole());
    expect([$c->state, $c->back_until, $c->packet, $c->looked])->toBe(['open', '2027-11-05', null, []]);
});

it('lets only the person who treated confirm the codes', function (): void {
    ($this->setUp)();
    $id = ($this->claim)(($this->bill)())->id;

    foreach ([CL_OTHER, CL_NURSE, CL_DESK] as $who) {
        ($this->confirm)($id, ['QX1.1'], $who)->assertForbidden();
    }

    foreach ([CL_CLERK, CL_OWNER] as $who) {
        ($this->confirm)($id, ['QX1.1'], $who)->assertSessionHas('message.kind', 'stopped');
    }

    ($this->confirm)($id, [])->assertSessionHasErrors('codes');
    ($this->confirm)($id, ['12'])->assertSessionHasErrors('codes.0.code');
    ($this->confirm)($id)->assertSessionHas('message.kind', 'done');
    // A question of the clerk: the codes wait for the doctor again.
    ($this->as)(CL_CLERK)->post("/centre/claims/{$id}/ask", ['words' => 'Left or right ear?'])->assertSessionHas('message.kind', 'done');
    expect(($this->keys)($id))->toContain('no_codes');
    ($this->as)(CL_DOCTOR)->get('/centre/claims')->assertInertia(fn (AssertableInertia $p) => $p->where('claims', 1)->where('board.rows.0.asked', true)->where('board.may.work', false)->where('board.toCheck', []));
    // Gone: another doctor may do it.
    ($this->in)(fn () => StaffMember::query()->find($this->ids[CL_DOCTOR])->update(['status' => 'stopped']));
    ($this->confirm)($id, ['QX1.1'], CL_OTHER)->assertSessionHas('message.kind', 'done');
});

it('shows the note only to who wrote it, and codes never to the desk', function (): void {
    ($this->setUp)();
    $id = ($this->claim)(($this->bill)())->id;
    ($this->in)(fn () => Note::create(['patient_id' => $this->sipho, 'written_by' => $this->ids[CL_DOCTOR], 'body' => ['think' => 'Secret thought'], 'closed' => false, 'about_day' => '2027-09-06', 'key' => (string) str()->uuid()]));
    ($this->as)(CL_DOCTOR)->get("/centre/claims/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('claim.note', 'Secret thought')->where('claim.may.confirm', true));
    ($this->as)(CL_CLERK)->get("/centre/claims/{$id}")->assertDontSee('Secret thought');
    ($this->as)(CL_DESK)->get("/centre/claims/{$id}")->assertForbidden();
    ($this->as)(CL_DESK)->get('/centre/claims')->assertInertia(fn (AssertableInertia $p) => $p->where('board.rows', [])->where('board.may.check', true));
    ($this->as)(CL_DESK)->get('/centre/claims/setup')->assertForbidden();
    ($this->as)(CL_DESK)->get('/centre/claims/codes?q=ear')->assertForbidden();
});

it('checks each code against the list of the centre', function (): void {
    ($this->setUp)();
    $id = ($this->claim)(($this->bill)())->id;
    $after = function (array $codes) use ($id): array {
        ($this->confirm)($id, $codes)->assertSessionHas('message.kind', 'done');

        return array_values(array_diff(($this->keys)($id), ['no_visit']));
    };
    expect($after(['QX2']))->toBe(['code_unknown'])->and($after(['QX1']))->toBe(['code_use'])->and($after(['QX1.2', 'QX1.1']))->toBe(['code_first'])->and($after(['SX9.1']))->toBe(['code_cause'])->and($after(['SX9.1', 'WX9.1']))->toBe([]);
    $find = fn (string $q): array => array_column(($this->as)(CL_DOCTOR)->getJson('/centre/claims/codes?q='.urlencode($q))->assertOk()->json('codes'), 'code');
    expect($find('qx1'))->toBe(['QX1.1', 'QX1.2'])->and($find('illness NOSE'))->toBe(['QX1.2'])->and($find('x'))->toBe([])->and($find('(.*'))->toBe([]);
});

it('reads a list only with its source, and never without the columns', function (): void {
    $load = fn (array $change) => ($this->as)(CL_CLERK)->post('/centre/claims/setup/lists', ['title' => 'Test list', 'source' => 'Made up for this test', 'may' => true, 'file' => UploadedFile::fake()->createWithContent('codes.csv', CL_LIST), ...$change]);
    $load(['may' => false])->assertSessionHasErrors('may');
    $load(['source' => ''])->assertSessionHasErrors('source');
    $load(['file' => UploadedFile::fake()->createWithContent('codes.csv', "A;B\n1;2\n")])->assertSessionHas('message.kind', 'stopped');
    $load([])->assertSessionHas('message.kind', 'done');
    // Not used before somebody has looked at it.
    expect(($this->in)(fn () => app(CodeBook::class)->now()))->toBeNull();
});

it('stops when the patient did not agree or is not a member now', function (): void {
    ($this->setUp)();
    $id = ($this->claim)(($this->bill)())->id;
    ($this->confirm)($id);
    ($this->as)(CL_CLERK)->post("/centre/claims/{$id}/ready", ['looked' => ['no_visit']])->assertSessionHas('message.kind', 'done');
    ($this->as)(CL_DESK)->post("/centre/claims/patients/{$this->sipho}/agree", ['yes' => false, 'way' => 'here'])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn () => Claim::query()->sole()->state))->toBe('open')->and(($this->keys)($id))->toContain('said_no');
    $asked = fn (array $say) => ($this->as)(CL_DESK)->post("/centre/claims/patients/{$this->sipho}/asked", ['way' => 'phone', 'active' => 'yes', 'left' => 'enough', 'key' => (string) str()->uuid(), ...$say])->assertSessionHas('message.kind', 'done');
    $asked(['active' => 'no']);
    expect(($this->keys)($id))->toContain('not_active');
    $asked(['amount' => '200']);
    ($this->as)(CL_CLERK)->get("/centre/claims/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('claim.share', ['aid' => 20000, 'patient' => 30000]));
    expect(($this->keys)($id))->toContain('low')->and(fn () => ($this->in)(fn () => BenefitCheck::query()->update(['active' => 'yes'])))->toThrow(QueryException::class);
});

it('asks for the yes, the referral, a double, a payment, and the day', function (): void {
    ($this->setUp)();
    ($this->as)(CL_CLERK)->put("/centre/claims/setup/services/{$this->visit->id}", ['code' => 'X1', 'auth' => true, 'referral' => true]);
    $bill = ($this->bill)();
    $id = ($this->claim)($bill)->id;
    ($this->bill)();
    ($this->confirm)($id);
    at($this, CL_DESK, $this->centre)->post("/centre/bills/{$bill}/payments", ['key' => (string) str()->uuid(), 'way' => 'cash', 'amount' => '100']);
    expect(($this->in)(fn () => Payment::query()->count()))->toBe(1)->and(($this->keys)($id))->toEqualCanonicalizing(['auth', 'referral', 'double', 'paid', 'no_visit']);
    ($this->as)(CL_CLERK)->put("/centre/claims/{$id}/extra", ['auth' => 'PA 1', 'authUntil' => '2027-09-01', 'referral' => 'Dr X, 1112223'])->assertSessionHas('message.kind', 'done');
    expect(($this->keys)($id))->toContain('auth_late')->not->toContain('referral');
    $this->travelTo(now()->addMonths(4)->subDays(5));
    expect(($this->keys)($id))->toContain('soon');
    $this->travelTo(now()->addDays(9));
    expect(($this->keys)($id))->toContain('late');
});

it('ends with the bill, brings in older bills, and keeps every step', function (): void {
    $id = ($this->claim)($bill = ($this->bill)())->id;
    at($this, CL_OWNER, $this->centre)->post("/centre/bills/{$bill}/cancel", ['reason' => 'Wrong price'])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn () => Claim::query()->sole()->state))->toBe('gone');
    ($this->as)(CL_CLERK)->post("/centre/claims/{$id}/close", ['reason' => 'self'])->assertSessionHas('message.kind', 'stopped');
    ($this->turn)(false);
    ($this->bill)();
    expect(($this->in)(fn () => Claim::query()->count()))->toBe(1);
    ($this->turn)(true);
    ($this->as)(CL_CLERK)->get('/centre/claims')->assertInertia(fn (AssertableInertia $p) => $p->where('board.older', 1));
    ($this->as)(CL_CLERK)->post('/centre/claims/older')->assertSessionHas('message.title', '1 older bills are here now');
    $open = ($this->in)(fn () => Claim::query()->where('state', 'open')->sole()->id);
    ($this->as)(CL_CLERK)->post("/centre/claims/{$open}/close", ['reason' => 'other'])->assertSessionHasErrors('words');
    ($this->as)(CL_CLERK)->post("/centre/claims/{$open}/close", ['reason' => 'self'])->assertSessionHas('message.kind', 'done');
    expect(fn () => ($this->in)(fn () => ClaimLine::query()->delete()))->toThrow(QueryException::class);
});

it('is closed when the switch is off, and bills go on', function (): void {
    $id = ($this->claim)(($this->bill)())->id;
    ($this->turn)(false);

    foreach (['/centre/claims', '/centre/claims/setup', "/centre/claims/{$id}", "/centre/claims/patients/{$this->sipho}"] as $page) {
        ($this->as)(CL_OWNER)->get($page)->assertNotFound();
    }

    ($this->as)(CL_OWNER)->get('/centre')->assertInertia(fn (AssertableInertia $p) => $p->where('claims', null));
    ($this->bill)();
});
