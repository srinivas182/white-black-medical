<?php

declare(strict_types=1);

use App\AfterCare\AfterCare;
use App\AfterCare\AfterCareLine;
use App\Bills\Bill;
use App\Bills\CashDesk;
use App\Bills\PayWay;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\FirstHour\Arrival;
use App\FirstHour\ArrivalBook;
use App\FirstHour\ArrivalTask;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Service;
use App\Prices\ServicePrice;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const AFTER_OWNER = '0821970001';
const AFTER_NURSE = '0821970002';
const AFTER_CLERK = '0821970003';
const AFTER_LAB = '0821970004';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-20 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', AFTER_OWNER, 'hospital');

    foreach (['first-hour', 'after-care', 'claims', 'own-part'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $this->key = fn (): string => (string) str()->uuid();
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[AFTER_NURSE, 'Grace', 'emergency-nurse-and-doctor'], [AFTER_CLERK, 'Busi', 'billing-and-claims'], [AFTER_LAB, 'Lab', 'lab-technologist']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $book = app(PatientBook::class);
        $this->patient = $book->register(new PatientDetails('Nomvula', 'Dube', '1983-02-25', 'female', 'none', null, (string) Phone::from('0821970009'), 'cash', null, 'yes'), [], 40, $owner);
        $this->other = $book->register(new PatientDetails('Peter', 'Naidoo', '1970-01-05', 'male', 'none', null, null, 'cash', null, null), [], 40, $owner);
        $this->service = Service::create(['name' => 'Doctor visit', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'exempt', 'offered' => true]);
        ServicePrice::create(['service_id' => $this->service->id, 'payer' => 'cash', 'starts_on' => '2027-01-01', 'amount_cents' => 50_000]);
        ServicePrice::create(['service_id' => $this->service->id, 'payer' => 'medical_aid', 'starts_on' => '2027-01-01', 'amount_cents' => 56_000]);
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/after-care');
    $this->arrive = fn (?Patient $of = null): string => ($this->in)(function () use ($of): string {
        $me = StaffMember::query()->get()->firstWhere('name', 'Grace');
        $a = app(ArrivalBook::class)->come(($this->key)(), ['name' => '', 'age' => '40', 'sex' => 'female'], 'A secret illness', 'car', 0, $me);
        $of === null || app(ArrivalBook::class)->file($a->id, $of->file_number, $of->birth_date, $me);

        return $a->id;
    });
    $this->leave = fn (string $id, string $why = 'home') => ($this->in)(fn () => app(ArrivalBook::class)->off($id, $why, null, true, StaffMember::query()->get()->firstWhere('name', 'Grace')));
    $this->do = fn (string $id, string $to, array $said = [], string $by = AFTER_CLERK) => ($this->as)($by)->post("/centre/after-care/{$id}/{$to}", $said);
    $this->done = fn (string $id) => ($this->do)($id, 'done', ['services' => [['id' => $this->service->id, 'many' => 1]], 'emergency' => true], AFTER_NURSE)->assertSessionHas('message.kind', 'done');
    $this->page = fn (string $id, string $by = AFTER_CLERK): array => ($this->as)($by)->get("/centre/after-care/{$id}")->assertOk()->viewData('page')['props']['page'];
    $this->board = fn (string $by = AFTER_CLERK): array => ($this->as)($by)->get('/centre/after-care')->assertOk()->viewData('page')['props']['board'];
    $this->bill = fn (array $more = [], ?Patient $of = null) => ($this->as)(AFTER_CLERK)->post('/centre/patients/'.($of ?? $this->patient)->id.'/bill', ['key' => ($this->key)(), 'payer' => 'cash', 'lines' => [['service' => $this->service->id, 'quantity' => 1]], 'expected' => 50_000, ...$more]);
    // Gone home, written down, and the patient pays.
    $this->ready = function (?Patient $of = null): string {
        $id = ($this->arrive)($of ?? $this->patient);
        ($this->leave)($id);
        ($this->done)($id);
        ($this->do)($id, 'payer', ['payer' => 'self'])->assertSessionHas('message.kind', 'done');

        return $id;
    };
});

it('is gone when it is off, and then it stops nothing', function (): void {
    $id = ($this->arrive)($this->patient);
    Update::query()->whereKey('after-care')->delete();
    app()->forgetScopedInstances();
    ($this->as)(AFTER_CLERK)->get('/centre/after-care')->assertNotFound();
    ($this->do)($id, 'calm', [], AFTER_NURSE)->assertNotFound();
    ($this->bill)()->assertSessionHas('message.kind', 'done');
});

it('gives the desk and the care team each the own part', function (): void {
    $id = ($this->ready)();
    ($this->as)(AFTER_LAB)->get('/centre/after-care')->assertForbidden();
    ($this->do)($id, 'done', [], AFTER_CLERK)->assertForbidden();
    ($this->do)($id, 'payer', ['payer' => 'self'], AFTER_NURSE)->assertForbidden();
    ($this->do)($id, 'let-go/answer', ['yes' => true], AFTER_CLERK)->assertForbidden();
});

describe('care first', function (): void {
    it('stops every question about money while somebody is there', function (): void {
        ($this->bill)()->assertSessionHas('message.kind', 'done');
        $old = ($this->in)(fn (): string => Bill::query()->sole()->id);
        $id = ($this->arrive)($this->patient);
        ($this->bill)()->assertSessionHas('message.kind', 'stopped');
        expect(session('message.text'))->toContain('Care comes first');
        ($this->as)(AFTER_CLERK)->get("/centre/patients/{$this->patient->id}/bill")->assertSessionHas('message.kind', 'stopped');
        ($this->as)(AFTER_CLERK)->post("/centre/bills/{$old}/send")->assertSessionHas('message.kind', 'stopped');
        ($this->as)(AFTER_CLERK)->post("/centre/bills/{$old}/pay-link")->assertSessionHas('message.kind', 'stopped');
        expect(fn () => ($this->in)(fn () => app(CashDesk::class)->receive(Bill::query()->findOrFail($old), PayWay::Card, 1000, ($this->key)(), Country::here(), StaffMember::query()->get()->firstWhere('name', 'Busi'))))->toThrow(Refusal::class, 'Care comes first');
        // Nobody else is held up.
        ($this->bill)([], $this->other)->assertSessionHas('message.kind', 'done');
        expect(($this->in)(fn (): int => CentreMessage::query()->where('template', 'like', 'bill%')->count()))->toBe(0);
        ($this->leave)($id);
        ($this->bill)()->assertSessionHas('message.kind', 'done');
    });

    it('goes on after a handover inside the house, until the care team says that it is over', function (): void {
        $id = ($this->arrive)($this->patient);
        ($this->in)(function () use ($id): void {
            $staff = StaffMember::query()->get();
            $book = app(ArrivalBook::class);
            $book->hand($id, null, [['title' => 'x', 'words' => 'y']], 'Theatre 2', ($this->key)(), $staff->firstWhere('name', 'Grace'));
            $book->take($id, $book->newest(Arrival::query()->findOrFail($id)), $staff->firstWhere('name', 'Lab'));
        });
        expect(($this->page)($id)['state'])->toBe('care');
        ($this->bill)()->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'payer', ['payer' => 'self'])->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'calm', [], AFTER_CLERK)->assertForbidden();
        ($this->do)($id, 'calm', [], AFTER_NURSE)->assertSessionHas('message.kind', 'done');
        expect(($this->page)($id)['state'])->toBe('team');
        ($this->bill)()->assertSessionHas('message.kind', 'done');
    });

    it('has no page and no step while somebody is there', function (): void {
        $id = ($this->arrive)($this->patient);
        ($this->as)(AFTER_CLERK)->get("/centre/after-care/{$id}")->assertNotFound();
        ($this->do)($id, 'done', ['services' => [], 'nothing' => true, 'emergency' => true], AFTER_NURSE)->assertSessionHas('message.kind', 'stopped');
        expect(($this->board)())->toMatchArray(['here' => 1, 'unnamed' => 0, 'open' => []]);
        // Somebody without a file: the program cannot stop a bill, so the desk is told.
        ($this->arrive)();
        expect(($this->board)()['unnamed'])->toBe(1)->and(($this->as)(AFTER_CLERK)->get("/centre/patients/{$this->other->id}/bill")->viewData('page')['props']['unnamed'])->toBe(1);
    });
});

describe('what was done', function (): void {
    it('comes from the care team and the own price list, and the desk reads no illness', function (): void {
        $id = ($this->arrive)($this->patient);
        ($this->in)(function () use ($id): void {
            $me = StaffMember::query()->get()->firstWhere('name', 'Grace');
            app(ArrivalBook::class)->task($id, 'A secret task', ($this->key)(), $me);
            app(ArrivalBook::class)->end($id, ArrivalTask::query()->sole()->id, true, null, $me);
        });
        ($this->leave)($id);
        ($this->do)($id, 'done', ['services' => [], 'emergency' => true], AFTER_NURSE)->assertSessionHasErrors('services');
        ($this->do)($id, 'done', ['services' => [['id' => $this->service->id, 'many' => 1]]], AFTER_NURSE)->assertSessionHasErrors('emergency');
        ($this->do)($id, 'done', ['services' => [['id' => ($this->key)(), 'many' => 1]], 'emergency' => true], AFTER_NURSE)->assertSessionHas('message.kind', 'stopped');
        ($this->done)($id);
        expect(($this->page)($id, AFTER_NURSE)['did'])->toBe(['A secret task']);
        $all = json_encode([($this->page)($id), ($this->board)(), ($this->as)(AFTER_CLERK)->get("/centre/after-care/{$id}/paper")->assertOk()->viewData('page')['props']]);
        expect($all)->toContain('Doctor visit')->not->toContain('secret');
        $paper = ($this->as)(AFTER_CLERK)->get("/centre/after-care/{$id}/paper")->viewData('page')['props']['paper'];
        expect($paper['emergency'])->toBeTrue()->and($paper['by']['name'])->toBe('Grace')->and($paper['times'][0])->toBe(['what' => 'At our door', 'at' => '2027-09-20 10:00']);
    });
});

describe('the bill', function (): void {
    it('is made by a person, once, and only after everything is written', function (): void {
        $id = ($this->arrive)($this->patient);
        ($this->leave)($id);
        ($this->bill)(['after' => $id])->assertSessionHas('message.kind', 'stopped');
        ($this->done)($id);
        ($this->do)($id, 'payer', ['payer' => 'aid'])->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'payer', ['payer' => 'self'])->assertSessionHas('message.kind', 'done');
        $after = ($this->as)(AFTER_CLERK)->get("/centre/patients/{$this->patient->id}/bill?after={$id}")->assertOk()->viewData('page')['props']['after'];
        expect((array) $after['done'])->toBe([$this->service->id => 1]);
        // Not into the file of somebody else.
        ($this->bill)(['after' => $id], $this->other)->assertSessionHas('message.kind', 'stopped');
        ($this->as)(AFTER_CLERK)->get("/centre/patients/{$this->other->id}/bill?after={$id}")->assertNotFound();
        ($this->bill)(['after' => $id])->assertSessionHas('message.kind', 'done');
        ($this->bill)(['after' => $id])->assertSessionHas('message.kind', 'stopped');
        expect(($this->page)($id)['state'])->toBe('billed')->and(($this->in)(fn (): int => Bill::query()->count()))->toBe(1)->and(($this->board)()['open'])->toBe([]);
        ($this->do)($id, 'let-go', ['why' => 'Too late now'])->assertSessionHas('message.kind', 'stopped');
    });

    it('comes back to the list when it is cancelled', function (): void {
        $id = ($this->ready)();
        ($this->bill)(['after' => $id]);
        $bill = ($this->in)(fn (): string => Bill::query()->sole()->id);
        ($this->as)(AFTER_OWNER)->post("/centre/bills/{$bill}/cancel", ['reason' => 'Wrong price'])->assertSessionHas('message.kind', 'done');
        expect(($this->board)()['open'][0]['state'])->toBe('bill');
        ($this->bill)(['after' => $id])->assertSessionHas('message.kind', 'done');
        expect(($this->page)($id)['state'])->toBe('billed');
    });

    it('sends one kind message without an amount, never to somebody who has died', function (): void {
        $id = ($this->ready)();
        ($this->do)($id, 'tell')->assertSessionHas('message.kind', 'stopped');
        ($this->bill)(['after' => $id]);
        // Back in an emergency: then not today.
        $again = ($this->arrive)($this->patient);
        ($this->do)($id, 'tell')->assertSessionHas('message.kind', 'stopped');
        ($this->leave)($again, 'wrong');
        ($this->do)($id, 'tell')->assertSessionHas('message.kind', 'done');
        ($this->do)($id, 'tell')->assertSessionHas('message.kind', 'stopped');
        ($this->in)(fn () => expect(CentreMessage::query()->where('template', 'after_care_bill')->sole()->values)->toHaveKeys(['centre', 'link'])->not->toHaveKeys(['total', 'open']));
        $died = ($this->arrive)($this->other);
        ($this->leave)($died, 'died');
        ($this->done)($died);
        ($this->do)($died, 'payer', ['payer' => 'self']);
        ($this->bill)(['after' => $died], $this->other)->assertSessionHas('message.kind', 'done');
        ($this->do)($died, 'tell')->assertSessionHas('message.kind', 'stopped');
    });
});

describe('somebody without a name', function (): void {
    it('waits, and moves into the file with everything when the name comes', function (): void {
        $id = ($this->arrive)();
        ($this->leave)($id);
        ($this->done)($id);
        expect(($this->page)($id)['state'])->toBe('unknown');
        ($this->do)($id, 'payer', ['payer' => 'self'])->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'file', ['number' => $this->patient->file_number, 'born' => '1983-02-26'])->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'file', ['number' => $this->patient->file_number, 'born' => '1983-02-25'])->assertSessionHas('message.kind', 'done');
        // Once in a file it never goes to another one.
        ($this->do)($id, 'file', ['number' => $this->other->file_number, 'born' => '1970-01-05'])->assertSessionHas('message.kind', 'stopped');
        $p = ($this->page)($id);
        expect($p['state'])->toBe('payer')->and($p['name'])->toBe('Nomvula Dube')->and($p['done']['names'][0]['name'])->toBe('Doctor visit');
    });
});

describe('somebody outside pays', function (): void {
    it('is written down with a day of the hospital, and makes no bill beside it', function (): void {
        $id = ($this->ready)();
        ($this->do)($id, 'payer', ['payer' => 'road'])->assertSessionHas('message.kind', 'done');
        ($this->bill)(['after' => $id])->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'given', ['on' => '2027-09-21'])->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'given', ['on' => '2027-09-20', 'reference' => 'R 12'])->assertSessionHas('message.kind', 'done');
        ($this->do)($id, 'payer', ['payer' => 'self'])->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'watch', ['on' => '2027-09-19', 'words' => 'Call them'])->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'watch', ['on' => '2027-09-25', 'words' => 'Call them'])->assertSessionHas('message.kind', 'done');
        expect(($this->page)($id))->toMatchArray(['state' => 'waits', 'watch' => ['on' => '2027-09-25', 'now' => false]]);
        $this->travel(5)->days();
        expect(($this->board)()['open'][0]['watch']['now'])->toBeTrue();
        ($this->do)($id, 'answered', ['paid' => false, 'words' => 'Not a road accident'])->assertSessionHas('message.kind', 'done');
        expect(($this->page)($id)['state'])->toBe('payer');
        ($this->do)($id, 'payer', ['payer' => 'self']);
        ($this->bill)(['after' => $id])->assertSessionHas('message.kind', 'done');
    });

    it('ends when it is paid', function (): void {
        $id = ($this->ready)();
        ($this->do)($id, 'payer', ['payer' => 'work']);
        ($this->do)($id, 'given', ['on' => '2027-09-20']);
        ($this->do)($id, 'answered', ['paid' => true, 'words' => 'In the bank'])->assertSessionHas('message.kind', 'done');
        expect(($this->page)($id)['state'])->toBe('settled');
        ($this->bill)(['after' => $id])->assertSessionHas('message.kind', 'stopped');
    });
});

describe('not to charge', function (): void {
    it('needs a second person, on the page and in the database', function (): void {
        $id = ($this->ready)();
        ($this->do)($id, 'let-go', ['why' => ''], AFTER_OWNER)->assertSessionHasErrors('why');
        ($this->do)($id, 'let-go', ['why' => 'Cannot pay'])->assertSessionHas('message.kind', 'done');
        ($this->bill)(['after' => $id])->assertSessionHas('message.kind', 'stopped');
        expect(fn () => ($this->in)(fn () => DB::table('after_cares')->update(['off_by' => DB::raw('off_asked_by'), 'off_at' => now()])))->toThrow(QueryException::class);
        ($this->do)($id, 'let-go/answer', ['yes' => false], AFTER_OWNER)->assertSessionHas('message.kind', 'done');
        expect(($this->page)($id)['state'])->toBe('bill');
        ($this->do)($id, 'let-go', ['why' => 'Cannot pay']);
        ($this->do)($id, 'let-go/answer', ['yes' => true], AFTER_OWNER)->assertSessionHas('message.kind', 'done');
        expect(($this->page)($id)['state'])->toBe('off')->and(($this->page)($id)['off']['said']['by'])->toBe('Owner of Hillside');
        ($this->bill)(['after' => $id])->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'payer', ['payer' => 'self'])->assertSessionHas('message.kind', 'stopped');
    });

    it('keeps every step, locked', function (): void {
        $id = ($this->ready)();
        ($this->do)($id, 'let-go', ['why' => 'A secret reason']);
        ($this->in)(fn () => expect((string) json_encode([DB::table('after_cares')->get(), DB::table('after_care_lines')->get()]))->not->toContain('secret')->and(AfterCareLine::query()->count())->toBe(3)->and(AfterCare::query()->count())->toBe(1));
        expect(fn () => ($this->in)(fn () => DB::table('after_care_lines')->delete()))->toThrow(QueryException::class);
        expect(fn () => ($this->in)(fn () => DB::table('after_cares')->update(['arrival_id' => ($this->key)()])))->toThrow(QueryException::class);
    });
});
