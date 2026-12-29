<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Bills\Bill;
use App\Bills\Drawer;
use App\Bills\Payment;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Admission;
use App\Wards\Bed;
use App\Wards\Stay;
use App\Wards\StayBand;
use App\Wards\StayCheck;
use App\Wards\StayMoney;
use App\Wards\StayPlan;
use App\Wards\StayValuable;
use App\Wards\Ward;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const ADMIT_OWNER = '0821890001';
const ADMIT_CLERK = '0821890002';
const ADMIT_NURSE = '0821890003';
const ADMIT_PORTER = '0821890004';
const ADMIT_CASES = '0821890005';
const ADMIT_PATIENT = '0821890006';

beforeEach(function (): void {
    config(['platform.demo' => true]);
    $this->travelTo(new DateTimeImmutable('2027-09-06 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', ADMIT_OWNER, 'hospital');

    foreach (['wards', 'stay-ahead', 'admissions'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    [$this->patient, $this->staff] = ($this->in)(function (): array {
        $owner = StaffMember::query()->sole();
        $owner->update(['roles' => ['centre-owner', 'doctor-and-solo-gp']]);

        foreach ([[ADMIT_CLERK, 'Busi', ['admissions-clerk']], [ADMIT_NURSE, 'Grace', ['ward-nurse']], [ADMIT_PORTER, 'Pam', ['porter-cleaning-and-kitchen']], [ADMIT_CASES, 'Carl', ['case-manager']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        Bed::create(['ward_id' => Ward::create(['name' => 'Ward A'])->id, 'name' => '1']);

        return [app(PatientBook::class)->register(new PatientDetails('Nomvula', 'Sibiya', '1983-02-25', 'female', 'none', null, (string) Phone::from(ADMIT_PATIENT), 'cash', null, 'yes'), [], 40, $owner)->id, StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->name => $m->id])->all()];
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/beds/admissions');
    $this->stay = fn (): string => ($this->in)(fn (): string => Stay::create(['number' => (int) Stay::query()->max('number') + 1, 'patient_id' => $this->patient, 'why' => 'A secret reason', 'asked_by' => $this->staff['Grace'], 'asked_at' => now(), 'key' => (string) str()->uuid()])->id);
    $this->open = function (array $of, string $by = ADMIT_CLERK): string {
        ($this->as)($by)->post('/centre/beds/admissions', $of)->assertRedirect();

        return ($this->in)(fn (): string => Admission::query()->latest()->orderByDesc('id')->firstOrFail()->id);
    };
    $this->do = fn (string $id, string $step, array $said = [], string $by = ADMIT_CLERK) => ($this->as)($by)->post("/centre/admissions/{$id}/{$step}", $said);
    $this->check = fn (string $id, array $more = [], string $by = ADMIT_CLERK) => ($this->do)($id, 'band', ['unknown' => false, 'name' => true, 'born' => '1983-02-25', 'document' => null, 'told' => 'patient', 'words' => '', 'why' => '', 'key' => (string) str()->uuid(), ...$more], $by);
    $this->file = fn (string $id, string $by = ADMIT_CLERK): array => ($this->as)($by)->get("/centre/admissions/{$id}")->assertOk()->viewData('page')['props']['admission'];
    $this->board = fn (string $by = ADMIT_CLERK): array => ($this->as)($by)->get('/centre/beds/admissions')->assertOk()->viewData('page')['props']['board'];
    $this->pay = fn (string $id, string $amount, string $way = 'card', string $by = ADMIT_CLERK, array $more = []) => ($this->do)($id, 'deposit', ['amount' => $amount, 'way' => $way, 'key' => (string) str()->uuid(), ...$more], $by);
    $this->bill = fn (int $cents, ?string $patient = null): string => ($this->in)(fn (): string => Bill::create(['number' => (int) Bill::query()->max('number') + 1, 'patient_id' => $patient ?? $this->patient, 'staff_member_id' => null, 'payer' => 'cash', 'day' => '2027-09-06', 'total_cents' => $cents, 'vat_cents' => 0, 'discount_cents' => 0, 'details' => ['patient' => 'x'], 'key' => (string) str()->uuid(), 'made_by' => $this->staff['Busi']])->id);
});

it('is gone when it is off, or when the beds are off', function (string $key): void {
    $id = ($this->open)(['stay' => ($this->stay)()]);
    Update::query()->where('key', $key)->delete();
    app()->forgetScopedInstances();

    foreach (['beds/admissions', "admissions/{$id}", "admissions/{$id}/paper"] as $path) {
        ($this->as)(ADMIT_OWNER)->get("/centre/{$path}")->assertNotFound();
    }

    ($this->check)($id)->assertNotFound();
})->with(['wards', 'admissions']);

it('is one paper trail from the planned day to the stay', function (): void {
    ($this->as)(ADMIT_OWNER)->post('/centre/beds/coming', ['patient' => $this->patient, 'day' => '2027-09-06', 'why' => 'A secret reason', 'key' => (string) str()->uuid()]);
    $plan = ($this->in)(fn (): string => StayPlan::query()->sole()->id);
    $id = ($this->open)(['plan' => $plan]);
    expect(($this->open)(['plan' => $plan]))->toBe($id)->and(($this->file)($id)['state'])->toBe('comes');
    ($this->check)($id)->assertSessionHas('message.kind', 'stopped');
    ($this->pay)($id, '500')->assertSessionHas('message.kind', 'done');
    ($this->as)(ADMIT_CLERK)->post("/centre/coming/{$plan}/here");
    $stay = ($this->in)(fn (): string => Stay::query()->sole()->id);
    expect(($this->open)(['stay' => $stay]))->toBe($id)->and(($this->file)($id))->toMatchArray(['state' => 'here', 'held' => (object) ['card' => 50_000]])->and(json_encode(($this->file)($id)))->not->toContain('secret');
});

describe('the band', function (): void {
    it('is made only when two things fit', function (): void {
        $id = ($this->open)(['stay' => ($this->stay)()]);
        ($this->check)($id, ['born' => null])->assertSessionHas('message.kind', 'stopped');
        ($this->check)($id, ['born' => '1983-02-26'])->assertSessionHas('message.kind', 'stopped');
        ($this->check)($id, ['told' => 'other'])->assertSessionHas('message.kind', 'stopped');
        ($this->check)($id, by: ADMIT_PORTER)->assertForbidden();
        ($this->check)($id, by: ADMIT_CASES)->assertForbidden();
        expect(($this->in)(fn (): int => StayBand::query()->count()))->toBe(0)->and(($this->in)(fn (): int => Activity::query()->where('action', 'admission.not_fitting')->count()))->toBe(1);
        $key = (string) str()->uuid();
        ($this->check)($id, ['key' => $key])->assertRedirect("/centre/admissions/{$id}/band");
        ($this->check)($id, ['key' => $key]);
        $file = ($this->file)($id);
        expect($file['bands'])->toHaveCount(1)->and($file['bands'][0])->toMatchArray(['known' => true, 'fits' => ['Name', 'Birth date'], 'by' => 'Busi'])->and($file['bands'][0]['code'])->toMatch('/^[1-9]\d{9}$/');
        // Nothing about health is on the sheet.
        $band = ($this->as)(ADMIT_NURSE)->get("/centre/admissions/{$id}/band")->assertOk()->viewData('page')['props']['band'];
        expect(array_keys($band))->toBe(['id', 'centre', 'known', 'name', 'born', 'file', 'code', 'picture', 'size']);
    });

    it('cannot be written without a check, also not past the program', function (): void {
        $stay = ($this->stay)();
        $band = fn (string $check, bool $known) => ($this->in)(fn () => DB::transaction(fn () => StayBand::create(['stay_id' => $stay, 'check_id' => $check, 'known' => $known, 'code' => '1234567890', 'made_by' => $this->staff['Busi']])));
        $check = fn (bool $known, bool $name, string $of) => ($this->in)(fn () => DB::transaction(fn () => StayCheck::create(['stay_id' => $of, 'known' => $known, 'name_said' => $name, 'born_said' => false, 'document' => null, 'told_by' => 'patient', 'checked_by' => $this->staff['Busi'], 'key' => (string) str()->uuid()])));
        expect(fn () => $band((string) str()->uuid(), true))->toThrow(QueryException::class)->and(fn () => $check(true, true, $stay))->toThrow(QueryException::class);
        // A check of somebody unknown makes no band of somebody known.
        $unknown = $check(false, false, $stay);
        expect(fn () => $band($unknown->id, true))->toThrow(QueryException::class);
        $band($unknown->id, false);
        // Nobody changes a band, but it can end.
        expect(fn () => ($this->in)(fn () => DB::transaction(fn () => StayBand::query()->update(['known' => true]))))->toThrow(QueryException::class)->and(fn () => ($this->in)(fn () => DB::transaction(fn () => StayCheck::query()->update(['known' => true]))))->toThrow(QueryException::class);
        expect(($this->in)(fn (): int => StayBand::query()->update(['ended_at' => now()])))->toBe(1);
    });

    it('ends when there is a new one, and an old one is a warning', function (): void {
        $id = ($this->open)(['stay' => ($this->stay)()]);
        ($this->check)($id, ['unknown' => true, 'name' => false, 'born' => null, 'told' => 'nobody'])->assertSessionHas('message.kind', 'stopped');
        ($this->check)($id, ['unknown' => true, 'name' => false, 'born' => null, 'told' => 'nobody', 'words' => 'Blue shirt']);
        expect(($this->board)()['rows'][0]['band'])->toBe('unknown');
        ($this->check)($id, ['document' => 'id'])->assertSessionHas('message.kind', 'stopped');
        ($this->check)($id, ['document' => 'id', 'why' => 'Now we know'])->assertRedirect("/centre/admissions/{$id}/band");
        [$new, $old] = array_column(($this->file)($id)['bands'], 'code');
        $find = fn (string $code) => ($this->as)(ADMIT_NURSE)->post('/centre/beds/bands', ['code' => $code]);
        $find(substr($new, 0, 3).' '.substr($new, 3))->assertRedirect("/centre/admissions/{$id}");
        $find($old)->assertSessionHas('message.title', 'This is an old band');
        expect(($this->in)(fn (): int => Activity::query()->where('action', 'admission.old_band')->count()))->toBe(1);
        $find('1')->assertSessionHas('message.text', 'No band has this code. Type all ten numbers, or look for the name.');
        ($this->in)(fn () => Stay::query()->update(['state' => 'gone', 'ended_at' => now()]));
        $find($new)->assertSessionHas('message.kind', 'stopped');
        ($this->check)($id, ['why' => 'Lost'])->assertSessionHas('message.kind', 'stopped');
    });
});

it('writes down what the medical aid said, and sees when the days are over', function (): void {
    $id = ($this->open)(['stay' => ($this->stay)()]);
    $say = fn (array $said, string $by = ADMIT_CASES) => ($this->do)($id, 'permission', ['state' => 'yes', 'number' => 'A-77', 'days' => 2, 'key' => (string) str()->uuid(), ...$said], $by);
    $say([], ADMIT_NURSE)->assertForbidden();
    $say(['state' => 'yes', 'number' => null])->assertSessionHas('message.kind', 'stopped');
    $say(['state' => 'maybe'])->assertSessionHasErrors('state');
    $say(['state' => 'asked', 'number' => null, 'days' => null]);
    $say(['words' => 'Not the scan']);
    expect(($this->file)($id)['stands'])->toBe(['state' => 'yes', 'late' => false])->and(array_column(($this->file)($id)['permissions'], 'state'))->toBe(['yes', 'asked'])->and(($this->file)($id, ADMIT_NURSE)['permissions'][0]['words'])->toBeNull();
    ($this->in)(fn () => Stay::query()->update(['state' => 'in', 'in_at' => now()]));
    $this->travel(1)->days();
    expect(($this->board)()['rows'][0]['permission']['late'])->toBeFalse();
    $this->travel(1)->days();
    // The third day of a yes for two.
    expect(($this->board)()['rows'][0]['permission'])->toBe(['state' => 'yes', 'late' => true])->and(DB::table('stay_permissions')->value('number') ?? '')->not->toContain('A-77');
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::table('stay_permissions')->update(['state' => 'yes']))))->toThrow(QueryException::class);
});

describe('a deposit', function (): void {
    it('is asked, comes, and is never a reason to stop', function (): void {
        $id = ($this->open)(['stay' => $stay = ($this->stay)()]);
        ($this->do)($id, 'ask', ['cents' => '2500', 'words' => 'For the room'], ADMIT_NURSE)->assertForbidden();
        ($this->do)($id, 'ask', ['cents' => 'x'])->assertSessionHasErrors('cents');
        ($this->do)($id, 'ask', ['cents' => '2500', 'words' => 'For the room'])->assertSessionHas('message.kind', 'done');
        // A bed without a deposit, a band and a permission: a person decides, not the program.
        ($this->as)(ADMIT_CLERK)->post("/centre/stays/{$stay}/bed", ['bed' => ($this->in)(fn (): string => Bed::query()->sole()->id)])->assertSessionHas('message.kind', 'done');
        $key = (string) str()->uuid();
        ($this->pay)($id, '1000', 'card', ADMIT_CLERK, ['key' => $key]);
        ($this->pay)($id, '1000', 'card', ADMIT_CLERK, ['key' => $key]);
        ($this->pay)($id, '0', 'card')->assertSessionHas('message.kind', 'stopped');
        ($this->pay)($id, '10', 'medical_aid')->assertSessionHasErrors('way');
        // The clerk has no drawer for cash.
        ($this->pay)($id, '500', 'cash')->assertSessionHas('message.kind', 'stopped');
        ($this->pay)($id, '500', 'cash', ADMIT_OWNER)->assertSessionHas('message.kind', 'done');
        expect(($this->board)()['rows'][0])->toMatchArray(['asked' => 250_000, 'held' => 150_000]);
        // The cash lies in the drawer of the person who took it, and stands on the cash-up.
        expect(($this->in)(fn (): int => Drawer::query()->sole()->expected()))->toBe(50_000);
        $paper = ($this->as)(ADMIT_OWNER)->get('/centre/cash/paper')->assertOk()->viewData('page')['props']['paper'];
        expect($paper['received'])->toBe(150_000)->and($paper['deposits'])->toBe(150_000);
    });

    it('goes back only the way it came, and never more', function (): void {
        $id = ($this->open)(['stay' => ($this->stay)()]);
        ($this->pay)($id, '1000');
        $back = fn (string $amount, string $way, string $by = ADMIT_OWNER) => ($this->do)($id, 'deposit/back', ['amount' => $amount, 'way' => $way, 'why' => 'No bill', 'key' => (string) str()->uuid()], $by);
        $back('500', 'cash')->assertSessionHas('message.kind', 'stopped');
        $back('1000.01', 'card')->assertSessionHas('message.kind', 'stopped');
        $back('400', 'card')->assertSessionHas('message.kind', 'done');
        $back('601', 'card')->assertSessionHas('message.kind', 'stopped');
        expect((array) ($this->file)($id)['held'])->toBe(['card' => 60_000]);
        expect(fn () => ($this->in)(fn () => DB::transaction(fn () => StayMoney::query()->update(['amount_cents' => 1]))))->toThrow(QueryException::class);
    });

    it('pays a bill without moving money, and comes back when that is undone', function (): void {
        $id = ($this->open)(['stay' => ($this->stay)()]);
        ($this->pay)($id, '300', 'cash', ADMIT_OWNER);
        ($this->pay)($id, '1000');
        $bill = ($this->bill)(70_000);
        $other = ($this->bill)(5_000, ($this->in)(fn (): string => app(PatientBook::class)->register(new PatientDetails('Other', 'Person', '1990-01-01', 'female', 'none', null, null, 'cash', null, null), [], 40, StaffMember::query()->oldest()->firstOrFail())->id));
        $use = fn (string $bill, ?string $key = null, string $by = ADMIT_OWNER) => ($this->do)($id, 'deposit/bill', ['bill' => $bill, 'key' => $key ?? (string) str()->uuid()], $by);
        $use($bill, by: ADMIT_CLERK)->assertForbidden();
        $use($other)->assertNotFound();
        $key = (string) str()->uuid();
        $use($bill, $key)->assertSessionHas('message.text', 'R700 went to the bill.');
        $use($bill, $key)->assertSessionHas('message.kind', 'done');
        $use($bill)->assertSessionHas('message.kind', 'stopped');
        expect((array) ($this->file)($id)['held'])->toBe(['card' => 60_000])->and(($this->in)(fn (): int => Bill::query()->with(['creditNote', 'payments'])->findOrFail($bill)->open()))->toBe(0);
        // The drawer did not change: the same notes lie in it.
        expect(($this->in)(fn (): int => Drawer::query()->sole()->expected()))->toBe(30_000);
        $paper = fn (): array => ($this->as)(ADMIT_OWNER)->get('/centre/cash/paper')->viewData('page')['props']['paper'];
        expect($paper())->toMatchArray(['received' => 130_000, 'deposits' => 60_000]);
        $cash = ($this->in)(fn (): string => Payment::query()->where('way', 'cash')->sole()->id);
        ($this->as)(ADMIT_OWNER)->post("/centre/bills/{$bill}/payments/{$cash}/undo", ['reason' => 'The wrong bill'])->assertSessionHas('message.kind', 'done');
        expect((array) ($this->file)($id)['held'])->toEqualCanonicalizing(['card' => 60_000, 'cash' => 30_000])->and($paper())->toMatchArray(['received' => 130_000, 'deposits' => 90_000])->and(($this->in)(fn (): int => Drawer::query()->sole()->expected()))->toBe(30_000);
    });
});

it('keeps things with two people, and gives them back once', function (): void {
    $id = ($this->open)(['stay' => ($this->stay)()]);
    $keep = fn (string $witness, array $things = ['Ring, yellow metal', 'Phone, black']) => ($this->do)($id, 'things', ['things' => $things, 'kept' => 'Safe, bag 14', 'witness' => $witness]);
    $keep('')->assertSessionHasErrors('witness');
    $keep($this->staff['Busi'])->assertSessionHas('message.kind', 'stopped');
    $keep($this->staff['Grace'], array_fill(0, 21, 'Spoon'))->assertSessionHasErrors('things');
    $keep($this->staff['Grace'])->assertSessionHas('message.kind', 'done');
    $keep('patient', ['Glasses']);
    $things = ($this->file)($id)['things'];
    expect(array_column($things, 'witness'))->toEqualCanonicalizing(['Grace', 'Grace', 'Nomvula Sibiya'])->and(DB::table('stay_valuables')->value('what') ?? '')->not->toContain('Ring');
    [$ring, $phone] = [collect($things)->firstWhere('what', 'Ring, yellow metal')['id'], collect($things)->firstWhere('what', 'Phone, black')['id']];
    ($this->do)($id, 'things/place', ['thing' => $ring, 'kept' => 'Safe of the desk']);
    expect(collect(($this->file)($id)['things'])->firstWhere('id', $ring)['kept'])->toBe('Safe of the desk');
    ($this->in)(fn () => Stay::query()->update(['state' => 'gone', 'ended_at' => now()]));
    expect(($this->board)()['rows'][0])->toMatchArray(['state' => 'gone', 'things' => 3]);
    $back = fn (array $ids, array $more) => ($this->do)($id, 'things/back', ['things' => $ids, ...$more]);
    // Somebody else gets it: then two people of the hospital look.
    $back([$ring], ['other' => 'Sister, passport seen', 'witness' => 'patient'])->assertSessionHasErrors('witness');
    $back([$ring, $phone], ['other' => 'Sister, passport seen', 'witness' => $this->staff['Grace']])->assertSessionHas('message.kind', 'done');
    $back([$ring], ['witness' => 'patient'])->assertSessionHas('message.kind', 'stopped');
    $row = collect(($this->file)($id)['things'])->firstWhere('id', $ring);
    expect($row['back'])->toMatchArray(['to' => 'Sister, passport seen', 'by' => 'Busi', 'witness' => 'Grace'])->and(($this->board)()['rows'][0]['things'])->toBe(1);
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => StayValuable::query()->delete())))->toThrow(QueryException::class);
    ($this->as)(ADMIT_NURSE)->get("/centre/admissions/{$id}/paper")->assertOk();
});

it('lets the hospital write for somebody without the app, and says who told it', function (): void {
    ($this->as)(ADMIT_OWNER)->post('/centre/beds/papers', ['title' => 'House rules', 'body' => 'The words of this paper.', 'no' => 'You can still come.']);
    ($this->as)(ADMIT_OWNER)->post('/centre/beds/coming', ['patient' => $this->patient, 'day' => '2027-09-09', 'why' => 'A reason', 'key' => (string) str()->uuid()]);
    $plan = ($this->in)(fn (): string => StayPlan::query()->sole()->id);
    $form = ['told' => 'The patient, by phone', 'medicines' => 'Tablet A', 'allergies' => 'none', 'callName' => 'Thandi', 'callPhone' => '082 111 2222'];
    $write = fn (string $by, array $more = []) => ($this->as)($by)->post("/centre/coming/{$plan}/form", [...$form, ...$more]);
    $page = fn (string $by = ADMIT_NURSE): array => ($this->as)($by)->get("/centre/coming/{$plan}")->viewData('page')['props']['plan'];
    $write(ADMIT_PORTER)->assertForbidden();
    $write(ADMIT_CLERK, ['told' => ''])->assertSessionHasErrors('told');
    // The desk does not write medicines, so the form stays open.
    $write(ADMIT_CLERK)->assertSessionHas('message.kind', 'done');
    expect($page())->toMatchArray(['form' => false, 'health' => null, 'writer' => 'Busi', 'toldBy' => 'The patient, by phone', 'write' => true]);
    $write(ADMIT_NURSE);
    $write(ADMIT_CLERK, ['food' => 'No pork']);
    expect($page()['health']['medicines'])->toBe('Tablet A')->and($page()['form'])->toBeTrue()->and($page()['about']['food'])->toBe('No pork');
    $paper = $page()['answers'][0]['id'];
    ($this->as)(ADMIT_CLERK)->post("/centre/coming/{$plan}/answer", ['paper' => $paper, 'yes' => false, 'told' => 'The patient, by phone'])->assertSessionHas('message.kind', 'done');
    expect($page()['answers'][0])->toMatchArray(['answer' => false, 'by' => 'The patient, by phone', 'writer' => 'Busi'])->and($page()['ready'])->toBeTrue();
});

it('shows the patient the deposit and the answer of the medical aid, and nothing when it is off', function (): void {
    $person = Account::forPhone(Phone::from(ADMIT_PATIENT))->people()->create(['first_name' => 'Nomvula', 'last_name' => 'Sibiya', 'birth_date' => '1983-02-25', 'relation' => 'self']);
    CareLink::create(['person_id' => $person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $this->patient, 'checked_at' => now(), 'sees_all' => true]);
    ($this->as)(ADMIT_OWNER)->post('/centre/beds/coming', ['patient' => $this->patient, 'day' => '2027-09-09', 'why' => 'A reason', 'key' => (string) str()->uuid()]);
    $id = ($this->open)(['plan' => ($this->in)(fn (): string => StayPlan::query()->sole()->id)]);
    $mine = fn (): array => at($this, ADMIT_PATIENT)->get('/me/stay')->assertOk()->viewData('page')['props']['page']['rows'][0];
    expect($mine())->toMatchArray(['deposit' => null, 'aid' => null]);
    ($this->do)($id, 'ask', ['cents' => '2500', 'words' => 'For the room']);
    ($this->pay)($id, '1000');
    ($this->do)($id, 'permission', ['state' => 'part', 'number' => 'A-77', 'words' => 'Internal words', 'key' => (string) str()->uuid()]);
    expect($mine())->toMatchArray(['deposit' => ['asked' => 250_000, 'paid' => 100_000, 'words' => 'For the room'], 'aid' => 'part'])->and(json_encode($mine()))->not->toContain('Internal words');
    Update::query()->where('key', 'admissions')->delete();
    app()->forgetScopedInstances();
    expect($mine())->toMatchArray(['deposit' => null, 'aid' => null]);
});

it('has people who are taken in for a demo', function (): void {
    $this->travelBack();
    $this->artisan('demo:centre', ['phone' => '0821890099', 'name' => 'Demo hospital', '--beds' => '0821890098', '--coming' => '0821890097'])->assertSuccessful();
    $centre = Centre::query()->where('name', 'Demo hospital')->sole();
    $rows = collect(at($this, '0821890098', $centre)->get('/centre/beds/admissions')->assertOk()->viewData('page')['props']['board']['rows']);
    expect($rows->countBy('band')->all())->toMatchArray(['yes' => 5, 'unknown' => 1])->and($rows->where('state', 'gone'))->toHaveCount(1)->and($rows->sum('things'))->toBe(2);
});
