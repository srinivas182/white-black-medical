<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Bills\Drawer;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Booking\CareLink;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Claims\Claim;
use App\Identity\Account;
use App\Identity\Phone;
use App\MoneyDay\BillLook;
use App\MoneyDay\MoneyBegin;
use App\MoneyDay\MoneyClose;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\StayFinal\StayFinal;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Admission;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\StayItem;
use App\Wards\StayList;
use App\Wards\StayListPrice;
use App\Wards\StayPermission;
use App\Wards\Ward;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const MD_OWNER = '0821960001';
const MD_CASES = '0821960002';
const MD_BILLS = '0821960003';
const MD_NURSE = '0821960004';
const MD_PATIENT = '0821960005';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-20 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', MD_OWNER, 'hospital');

    foreach (['wards', 'stay-ahead', 'admissions', 'stay-prices', 'stay-cases', 'stay-final', 'money-day', 'patient-money', 'match-payments', 'finance', 'claims'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[MD_CASES, 'Carl', ['case-manager']], [MD_BILLS, 'Bella', ['billing-and-claims']], [MD_NURSE, 'Grace', ['ward-nurse']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        [$this->wardA, $this->wardB] = [Ward::create(['name' => 'Ward A'])->id, Ward::create(['name' => 'Ward B'])->id];
        [$bedA, $bedB] = [Bed::create(['ward_id' => $this->wardA, 'name' => '1'])->id, Bed::create(['ward_id' => $this->wardB, 'name' => '1'])->id];
        $this->patient = app(PatientBook::class)->register(new PatientDetails('Nomvula', 'Sibiya', '1983-02-25', 'female', 'none', null, (string) Phone::from(MD_PATIENT), 'cash', null, 'yes'), [], 40, $owner)->id;
        // Two nights in Ward A and one in Ward B. Went home this morning.
        [$in, $out] = [now()->subDays(3)->addHours(2), now()->subHour()];
        $this->stay = Stay::create(['number' => 7, 'patient_id' => $this->patient, 'why' => 'A secret reason', 'state' => 'gone', 'way' => 'home', 'asked_by' => $owner->id, 'asked_at' => $in, 'in_at' => $in, 'ended_at' => $out, 'ended_by' => $owner->id, 'key' => (string) str()->uuid()])->id;
        $time = fn (string $bed, $from, $until) => BedTime::create(['stay_id' => $this->stay, 'patient_id' => $this->patient, 'bed_id' => $bed, 'from_at' => $from, 'until_at' => $until, 'given_by' => $owner->id, 'freed_by' => $owner->id]);
        $time($bedA, $in, $in->copy()->addDays(2));
        $time($bedB, $in->copy()->addDays(2), $out);
        $item = fn (string $name, string $unit, ?string $ward): string => StayItem::create(['name' => $name, 'unit' => $unit, 'ward_id' => $ward, 'made_by' => $owner->id])->id;
        [$this->nightA, $this->nightB, $this->theatre, $this->pack] = [$item('Night A', 'night', $this->wardA), $item('Night B', 'night', $this->wardB), $item('Theatre', 'minute', null), $item('Pack', 'once', null)];
        $this->list = StayList::create(['scheme' => null, 'plan' => null, 'starts_on' => '2027-09-01', 'made_by' => $owner->id])->id;

        foreach ([[$this->nightA, 200_000], [$this->nightB, 300_000], [$this->pack, 50_000]] as [$i, $cents]) {
            StayListPrice::create(['list_id' => $this->list, 'item_id' => $i, 'cents' => $cents]);
        }

        StayList::query()->whereKey($this->list)->update(['state' => 'agreed', 'sent_by' => $owner->id, 'sent_at' => now(), 'agreed_by' => StaffMember::query()->get()->firstWhere('name', 'Bella')->id, 'agreed_at' => now()]);
    });
    $this->base = "/centre/stay-bills/{$this->stay}";
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from($this->base);
    $this->file = fn (string $by = MD_CASES): array => ($this->as)($by)->get($this->base)->assertOk()->viewData('page')['props']['file'];
    $this->line = fn (string $item, int $count, string $why = ''): array => ['item' => $item, 'count' => $count, 'why' => $why];
    $this->write = fn (array $more = [], string $by = MD_CASES) => ($this->as)($by)->post($this->base, ['list' => $this->list, 'lines' => [($this->line)($this->nightA, 2), ($this->line)($this->nightB, 1)], 'left' => [], 'words' => '', 'key' => (string) str()->uuid(), ...$more]);
    $this->close = fn (array $more = [], string $by = MD_BILLS) => ($this->as)($by)->post("{$this->base}/close", ['draft' => ($this->in)(fn (): string => StayFinal::query()->whereNull('off_at')->sole()->id), 'read' => true, 'others' => true, 'billTo' => '', ...$more]);
    $this->bill = fn (): Bill => ($this->in)(fn (): Bill => Bill::query()->with(['lines', 'payments', 'creditNote'])->latest('number')->firstOrFail());
    $this->lines = fn (string $what): array => ($this->in)(fn (): array => Bill::query()->latest('number')->firstOrFail()->lines->pluck($what, 'name')->all());
    $this->aid = fn () => ($this->in)(fn () => Patient::query()->whereKey($this->patient)->sole()->update(['payer' => 'medical_aid', 'medical_aid' => ['scheme' => 'Test Aid', 'plan' => 'Gold', 'member' => 'M123', 'dependant' => '01']]));
    $this->set = fn (array $more) => ($this->in)(fn () => Stay::query()->whereKey($this->stay)->update($more));
    $this->me = fn (): CareLink => ($this->in)(function (): CareLink {
        $person = Account::forPhone(Phone::from(MD_PATIENT))->people()->firstOrCreate(['relation' => 'self'], ['first_name' => 'Nomvula', 'last_name' => 'Sibiya', 'birth_date' => '1983-02-25']);

        return CareLink::query()->firstOrCreate(['person_id' => $person->id, 'for_centre_id' => $this->centre->id], ['patient_id' => $this->patient, 'checked_at' => now(), 'sees_all' => true]);
    });
    $this->post = fn (string $path, array $said = [], string $by = MD_OWNER) => ($this->as)($by)->post("/centre/money-today{$path}", $said);
    $this->board = fn (string $by = MD_OWNER): array => ($this->as)($by)->get('/centre/money-today')->assertOk()->viewData('page')['props']['board'];
    $this->day = fn (string $day, string $by = MD_OWNER): array => ($this->as)($by)->get("/centre/money-today/days/{$day}")->assertOk()->viewData('page')['props']['file'];
    $this->read = fn (string $day, string $way, string $amount) => ($this->post)("/days/{$day}/read", ['way' => $way, 'amount' => $amount]);
    $this->shut = fn (string $day, ?string $why = null, string $by = MD_OWNER) => ($this->post)("/days/{$day}/close", ['print' => ($this->day)($day, $by)['print'], 'why' => $why], $by);
    $this->plan = fn (int $looks) => ($this->post)('/plan', ['lines' => [['key' => null, 'words' => 'The price lists are right']], 'looks' => $looks]);
    $this->sign = fn (string $by) => ($this->post)('/sign', ['print' => ($this->board)($by)['start']['print'], 'words' => 'I looked at everything'], $by);
    $this->begun = function (int $looks): void {
        ($this->plan)($looks);
        ($this->post)('/tick', ['ready' => ($this->board)()['start']['lines'][0]['key'], 'done' => true]);
        ($this->sign)(MD_OWNER);
        ($this->sign)(MD_BILLS);
        ($this->post)('/begin')->assertSessionHas('message.kind', 'done');
    };
    $this->paid = function (string $day, PayWay $way, int $cents): void {
        if (($this->in)(fn (): bool => Bill::query()->doesntExist())) {
            ($this->begun)(0);
            ($this->write)();
            ($this->close)()->assertSessionHas('message.kind', 'done');
        }

        ($this->in)(fn () => Payment::create(['bill_id' => Bill::query()->sole()->id, 'number' => ((int) Payment::query()->max('number')) + 1, 'way' => $way, 'amount_cents' => $cents, 'day' => $day, 'received_by' => StaffMember::query()->oldest()->firstOrFail()->id, 'key' => (string) str()->uuid()]));
    };
});

it('stops the first real bill until the list is ready and two people have signed', function (): void {
    ($this->write)();
    expect(($this->file)()['draft']['stops'])->toContain('has not begun with real bills');
    ($this->close)()->assertSessionHas('message.kind', 'stopped');
    ($this->post)('/plan', ['lines' => [['key' => null, 'words' => 'x']], 'looks' => 500])->assertSessionHasErrors(['lines.0.words', 'looks']);
    ($this->post)('/plan', ['lines' => [['key' => null, 'words' => 'The price lists are right']], 'looks' => 1], MD_BILLS)->assertForbidden();
    ($this->plan)(1);
    $start = ($this->board)()['start'];
    expect($start)->toMatchArray(['looks' => 1, 'ready' => false, 'signed' => false]);
    ($this->post)('/sign', ['print' => $start['print'], 'words' => 'I looked at everything'])->assertSessionHas('message.kind', 'stopped');
    ($this->post)('/tick', ['ready' => $start['lines'][0]['key'], 'done' => true]);
    // The page was opened before the tick.
    ($this->post)('/sign', ['print' => $start['print'], 'words' => 'I looked at everything'])->assertSessionHas('message.kind', 'stopped');
    ($this->sign)(MD_OWNER)->assertSessionHas('message.kind', 'done');
    ($this->sign)(MD_OWNER)->assertSessionHas('message.kind', 'stopped');
    ($this->post)('/begin')->assertSessionHas('message.kind', 'stopped');
    ($this->sign)(MD_BILLS)->assertSessionHas('message.kind', 'done');
    ($this->post)('/begin', [], MD_BILLS)->assertForbidden();
    ($this->post)('/begin')->assertSessionHas('message.kind', 'done');
    expect(($this->board)())->toMatchArray(['begun' => true, 'start' => null, 'first' => ['done' => 0, 'of' => 1]]);
    ($this->plan)(3)->assertSessionHas('message.kind', 'stopped');
});

it('needs a second person for the first bills, and exactly for this draft', function (): void {
    ($this->begun)(1);
    ($this->write)();
    ($this->close)()->assertSessionHas('message.kind', 'stopped');
    expect(($this->board)()['jobs'][0]['kind'])->toBe('look')->and(($this->file)()['look'])->toMatchArray(['state' => 'none', 'mine' => true]);
    $look = fn (bool $fine, string $by, ?string $words = null) => ($this->post)('/looks/'.($this->in)(fn (): string => StayFinal::query()->whereNull('off_at')->sole()->id), ['fine' => $fine, 'words' => $words], $by);
    $look(true, MD_CASES)->assertSessionHas('message.kind', 'stopped');
    $look(false, MD_BILLS)->assertSessionHasErrors('words');
    $look(false, MD_BILLS, 'A night is missing')->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['jobs'][0]['kind'])->toBe('repair');
    ($this->close)()->assertSessionHas('message.kind', 'stopped');
    // A new draft is another draft: it needs a new look.
    ($this->write)();
    expect(($this->board)()['jobs'][0]['kind'])->toBe('look');
    $look(true, MD_BILLS)->assertSessionHas('message.kind', 'done');
    ($this->close)()->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['jobs'])->toBe([])->and(($this->board)()['first'])->toBeNull();
});

it('does not stop a hospital that made bills of stays before', function (): void {
    Update::query()->where('key', 'money-day')->delete();
    app()->forgetScopedInstances();
    ($this->write)();
    ($this->close)()->assertSessionHas('message.kind', 'done');
    Update::query()->create(['key' => 'money-day', 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    app()->forgetScopedInstances();
    expect(($this->board)())->toMatchArray(['begun' => true, 'start' => null, 'first' => null]);
});

it('says why a bill waits, and brings it back on its day', function (): void {
    expect(($this->board)()['jobs'][0])->toMatchArray(['kind' => 'write', 'note' => null]);
    $wait = fn (array $more = []) => ($this->post)("/waits/{$this->stay}", ['why' => 'The paper of the theatre is missing', 'who' => null, 'until' => null, ...$more], MD_BILLS);
    $wait(['why' => ''])->assertSessionHasErrors('why');
    $wait(['until' => '2027-09-01'])->assertSessionHasErrors('until');
    $wait(['who' => (string) str()->uuid()])->assertSessionHasErrors('who');
    $wait(['until' => '2027-09-22'])->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['jobs'][0])->toMatchArray(['note' => 'The paper of the theatre is missing', 'again' => '2027-09-22'])
        ->and(json_encode(DB::connection('pgsql_owner')->table('bill_waits')->get(['why'])))->not->toContain('theatre');
    ($this->post)("/waits/{$this->stay}", ['why' => 'Something'], MD_NURSE)->assertForbidden();
});

it('closes a day only when everything agrees, or two people say why', function (): void {
    $day = '2027-09-19';
    expect(($this->day)($day))->toMatchArray(['state' => 'empty', 'waits' => []]);
    ($this->paid)($day, PayWay::Card, 10_000);
    ($this->paid)($day, PayWay::BankTransfer, 20_050);
    $f = ($this->day)($day);
    // Ours is not told before somebody has typed what stands there.
    expect($f)->toMatchArray(['state' => 'open', 'waits' => ['card', 'bank'], 'off' => null])->and($f['card'])->toBe(['read' => null, 'ours' => null, 'waits' => true])->and(json_encode($f))->not->toContain('10000')->not->toContain('20050');
    ($this->shut)($day)->assertSessionHas('message.kind', 'stopped');
    ($this->read)($day, 'card', '1,000')->assertSessionHasErrors('amount');
    ($this->read)($day, 'card', '100');
    ($this->read)($day, 'bank', '200,49');
    expect(($this->day)($day))->toMatchArray(['off' => 1, 'waits' => []]);
    ($this->shut)($day)->assertSessionHasErrors('why');
    ($this->shut)($day, 'One cent of the bank')->assertSessionHas('message.kind', 'done');
    expect(($this->day)($day)['state'])->toBe('why');
    ($this->shut)($day)->assertSessionHas('message.kind', 'stopped');
    ($this->shut)($day, null, MD_BILLS)->assertSessionHas('message.kind', 'done');
    expect(($this->day)($day)['state'])->toBe('closed');
    // Something is written for this day later.
    ($this->paid)($day, PayWay::Card, 500);
    expect(($this->day)($day))->toMatchArray(['state' => 'new', 'off' => 501]);
    ($this->read)($day, 'card', '105');
    ($this->read)($day, 'bank', '200,50');
    ($this->shut)($day)->assertSessionHas('message.kind', 'done');
    expect(($this->day)($day)['state'])->toBe('closed')->and(($this->day)($day)['story'])->toHaveCount(3);
    ($this->read)('2027-09-25', 'card', '1')->assertSessionHas('message.kind', 'stopped');
    ($this->as)(MD_OWNER)->get('/centre/money-today/days/2027-13-40')->assertNotFound();
});

it('waits for every drawer', function (): void {
    ($this->in)(fn () => Drawer::create(['staff_member_id' => StaffMember::query()->oldest()->firstOrFail()->id, 'state' => 'open', 'float_cents' => 5_000, 'by_itself' => false, 'opened_at' => now()->subDay()]));
    expect(($this->day)('2027-09-19')['waits'])->toBe(['drawers']);
    ($this->in)(fn () => Drawer::query()->sole()->update(['state' => 'agreed', 'counted_cents' => 4_000, 'expected_cents' => 5_000, 'closed_day' => '2027-09-19']));
    expect(($this->day)('2027-09-19'))->toMatchArray(['waits' => [], 'off' => 0])->and(($this->day)('2027-09-19')['drawers'][0]['off'])->toBe(-1_000);
});

it('shows what a medical aid has not paid, and a yes that ends', function (): void {
    ($this->aid)();
    ($this->begun)(0);
    ($this->write)();
    ($this->close)()->assertSessionHas('message.kind', 'done');
    expect(array_column(($this->board)()['jobs'], 'kind'))->toBe(['send']);
    ($this->in)(fn () => Claim::query()->sole()->update(['state' => 'given', 'answer_kind' => 'none', 'given' => ['way' => 'site', 'on' => '2027-09-20', 'reference' => 'x', 'by' => 'x']]));
    expect(($this->board)()['jobs'][0]['kind'])->toBe('refused');
    // The person comes back, and the yes ends tomorrow.
    ($this->set)(['state' => 'in', 'ended_at' => null, 'way' => null]);
    ($this->in)(function (): void {
        $of = Admission::query()->firstOrCreate(['stay_id' => $this->stay]);
        StayPermission::create(['admission_id' => $of->id, 'state' => 'yes', 'number' => 'T1', 'until_day' => '2027-09-21', 'made_by' => StaffMember::query()->oldest()->firstOrFail()->id, 'key' => (string) str()->uuid()]);
    });
    expect(array_column(($this->board)()['jobs'], 'kind'))->toContain('ends');
    $this->travel(3)->days();
    expect(array_column(($this->board)()['jobs'], 'kind'))->toContain('over');
});

it('refuses in the database what the page refuses', function (): void {
    ($this->begun)(1);
    ($this->write)();

    foreach (['update money_plans set looks = 0', 'delete from money_signs', 'delete from bill_looks', 'update money_days set agrees = true', 'delete from money_reads', 'delete from bill_waits', 'delete from money_begins'] as $sql) {
        expect(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::statement($sql))))->toThrow(QueryException::class, 'permission denied');
    }

    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => BillLook::create(['final_id' => StayFinal::query()->sole()->id, 'fine' => true, 'made_by' => StayFinal::query()->sole()->made_by]))))->toThrow(QueryException::class, 'does not look at it alone')
        ->and(fn () => ($this->in)(fn () => DB::transaction(fn () => MoneyClose::create(['day' => '2027-09-19', 'print' => str_repeat('a', 64), 'off_cents' => 5, 'agrees' => true, 'made_by' => StaffMember::query()->oldest()->firstOrFail()->id]))))->toThrow(QueryException::class, 'needs two people')
        ->and(fn () => ($this->in)(fn () => DB::transaction(fn () => MoneyBegin::create(['print' => str_repeat('b', 64), 'made_by' => StaffMember::query()->oldest()->firstOrFail()->id]))))->toThrow(QueryException::class, 'Two people');
});

it('is gone when it is off, and closed for everybody else', function (): void {
    ($this->as)(MD_NURSE)->get('/centre/money-today')->assertForbidden();
    ($this->as)(MD_NURSE)->get('/centre/money-today/days/2027-09-19')->assertForbidden();
    $theirs = openCentre('Other', '0821960099', 'hospital');
    at($this, '0821960099', $theirs)->post("/centre/money-today/waits/{$this->stay}", ['why' => 'Something'])->assertNotFound();
    Update::query()->where('key', 'money-day')->delete();
    app()->forgetScopedInstances();
    ($this->as)(MD_OWNER)->get('/centre/money-today')->assertNotFound();
    ($this->write)();
    expect(($this->file)())->toMatchArray(['look' => null])->and(($this->file)()['draft']['stops'])->toBeNull();
});
