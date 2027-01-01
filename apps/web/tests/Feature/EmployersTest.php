<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Employers\Employer;
use App\Employers\EmployerDay;
use App\Employers\EmployerInvoice;
use App\Employers\EmployerPerson;
use App\Employers\EmployerSeat;
use App\Employers\EmployerWorker;
use App\Employers\FitPaper;
use App\Employers\FitYes;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Privacy\Leaving;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const EM_OWNER = '0821661001';
const EM_COMPANY = '0821661002';
const EM_PATIENT = '0821661003';
const EM_DESK = '0821661004';
const EM_CLERK = '0821661005';
const EM_NURSE = '0821661006';

beforeEach(function (): void {
    config(['platform.demo' => true]);
    $this->travelTo(new DateTimeImmutable('2027-09-15 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => EM_OWNER, 'name' => 'Sunrise', '--letters' => EM_PATIENT, '--employers' => EM_COMPANY])->assertSuccessful();
    $this->centre = Centre::query()->sole();
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        DB::table('staff_members')->update(['status' => 'active']);

        foreach ([[EM_DESK, 'receptionist'], [EM_CLERK, 'billing-and-claims'], [EM_NURSE, 'nurse']] as [$phone, $role]) {
            StaffMember::create(['account_id' => Account::forPhone(Phone::from($phone))->id, 'name' => "P {$phone}", 'phone' => $phone, 'roles' => [$role], 'status' => 'active']);
        }

        $this->builders = Employer::query()->where('name', 'Demo Builders')->sole();
        $this->buses = Employer::query()->where('name', 'Demo Bus Lines')->sole();
        $this->today = EmployerDay::query()->where(['employer_id' => $this->builders->id, 'day' => '2027-09-15'])->sole();
        $this->next = EmployerDay::query()->where(['employer_id' => $this->builders->id, 'day' => '2027-09-29'])->sole();
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre);
    $this->company = function () {
        app()->forgetScopedInstances();
        $this->flushSession();

        return $this->actingAs(Account::forPhone(Phone::from(EM_COMPANY)))->withSession(['employer_id' => $this->builders->id, 'second_step_at' => now()->getTimestamp()]);
    };
    $this->props = fn ($r): array => $r->assertOk()->viewData('page')['props'];
    $this->worker = fn (string $name): EmployerWorker => ($this->in)(fn (): EmployerWorker => EmployerWorker::query()->get()->firstOrFail(fn (EmployerWorker $w): bool => $w->name === $name));
    $this->paper = fn (string $name): FitPaper => ($this->in)(fn (): FitPaper => FitPaper::query()->where('worker_id', EmployerWorker::query()->get()->firstOrFail(fn (EmployerWorker $w): bool => $w->name === $name)->id)->latest('number')->firstOrFail());
    $this->sees = fn (): array => array_column(($this->props)(($this->company)()->get('/employer/papers'))['page']['rows'], 'kind', 'worker');
    $this->sign = fn (EmployerWorker $w, array $more = [], string $who = EM_OWNER) => ($this->as)($who)->from('/x')->post("/centre/employers/people/{$w->id}/paper", ['key' => (string) str()->uuid(), 'kind' => 'fit', 'limits' => '', 'until' => null, 'replaces' => null, 'looked' => true, ...$more]);
});

it('shows an employer only papers with a yes, and says nothing about the others', function (): void {
    $page = ($this->props)(($this->company)()->get('/employer/papers'))['page'];
    $seen = array_column($page['rows'], 'worker');
    // Grace has a signed paper, but no yes. She stands in the same list as somebody who never came.
    expect($seen)->toContain('Sipho Dube')->not->toContain('Grace Baloyi')->and($page['without'])->toContain('Grace Baloyi')->toContain('Sizwe Cele');
    $all = json_encode([$page, ($this->props)(($this->company)()->get('/employer'))['page'], ($this->props)(($this->company)()->get('/employer/book'))['page']]);
    $grace = ($this->paper)('Grace Baloyi');
    expect($all)->not->toContain($grace->patient_id)->not->toContain($grace->id)->not->toContain('patient')->not->toContain('filed');
    ($this->company)()->get("/employer/papers/{$grace->id}")->assertNotFound();
});

it('lets the worker read first, say yes, see who looked, and stop', function (): void {
    $link = ($this->in)(fn (): CareLink => CareLink::query()->where('sees_all', true)->oldest()->firstOrFail());
    $row = fn (): array => ($this->props)(at($this, EM_PATIENT)->get('/me/work'))['page']['rows'][0];
    $step = fn (string $paper, string $step) => at($this, EM_PATIENT)->post("/me/work/{$link->id}/{$paper}/{$step}");
    $first = $row();
    expect($first)->toMatchArray(['employer' => 'Demo Builders', 'kind' => 'limits', 'limits' => 'No work at night', 'yes' => null, 'open' => true, 'looks' => []])->and(($this->sees)())->not->toHaveKey($first['worker']);
    $step($first['id'], 'yes')->assertSessionHas('message.kind', 'done');
    expect($row()['yes']['way'])->toBe('app')->and(($this->sees)())->toHaveKey($first['worker']);
    // Twice on one day is one line.
    ($this->sees)();
    expect($row()['looks'])->toHaveCount(1)->and($row()['looks'][0]['person'])->toBe('Nomsa Zulu');
    // A paper of somebody else, with the right number.
    $step(($this->paper)('Grace Baloyi')->id, 'yes')->assertNotFound();
    $step($first['id'], 'stop')->assertSessionHas('message.kind', 'done');
    expect($row())->toMatchArray(['yes' => null, 'before' => true])->and(($this->sees)())->not->toHaveKey($first['worker']);
    ($this->company)()->get("/employer/papers/{$first['id']}")->assertNotFound();
});

it('lets only a doctor decide, and refuses words about an illness', function (): void {
    $musa = ($this->worker)('Musa Mabaso');
    foreach ([EM_DESK, EM_CLERK, EM_NURSE] as $who) {
        ($this->sign)($musa, [], $who)->assertForbidden();
    }

    ($this->sign)($musa, ['kind' => 'limits', 'limits' => 'No nights, because of his depression', 'until' => '2027-12-01'])->assertSessionHas('message.kind', 'stopped');
    ($this->sign)($musa, ['kind' => 'limits', 'limits' => 'No ladders, because of the epilepsy', 'until' => '2027-12-01'])->assertSessionHas('message.kind', 'stopped');
    ($this->sign)($musa, ['kind' => 'limits', 'limits' => ''])->assertSessionHasErrors('limits');
    ($this->sign)($musa, ['kind' => 'unfit'])->assertSessionHas('message.kind', 'stopped');
    ($this->sign)($musa, ['looked' => false])->assertSessionHasErrors('looked');
    ($this->sign)($musa, ['kind' => 'unfit', 'until' => '2027-09-14'])->assertSessionHas('message.kind', 'stopped');
    ($this->sign)($musa, ['kind' => 'unfit', 'until' => '2027-09-20'])->assertSessionHas('message.kind', 'done');
    $paper = ($this->paper)('Musa Mabaso');
    expect(($this->in)(fn (): array => $paper->details))->toMatchArray(['registration' => 'MP 0000009', 'job' => 'Bricklayer'])->and(($this->sees)())->not->toHaveKey('Musa Mabaso');
    // Nobody without a file.
    ($this->sign)(($this->worker)('Sizwe Cele'))->assertSessionHas('message.kind', 'stopped');
});

it('takes the old paper away with a new one, and never changes what was signed', function (): void {
    $sipho = ($this->worker)('Sipho Dube');
    $old = ($this->paper)('Sipho Dube');
    // Two doctors: the second one did not see the first paper.
    ($this->sign)($sipho)->assertSessionHas('message.kind', 'stopped');
    $key = (string) str()->uuid();
    ($this->sign)($sipho, ['replaces' => $old->id, 'key' => $key, 'kind' => 'limits', 'limits' => 'No driving', 'until' => '2027-10-01'])->assertSessionHas('message.kind', 'done');
    ($this->sign)($sipho, ['replaces' => $old->id, 'key' => $key])->assertSessionHas('message.kind', 'done');
    expect(($this->paper)('Sipho Dube')->number)->toBe($old->number + 10 - $old->number)->and(($this->sees)())->not->toHaveKey('Sipho Dube');
    // A yes for the old one is not a yes for the new one, and cannot come back.
    ($this->as)(EM_DESK)->from('/x')->post("/centre/employers/papers/{$old->id}/yes", ['way' => 'here', 'read' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(EM_DESK)->post('/centre/employers/papers/'.($this->paper)('Sipho Dube')->id.'/yes', ['way' => 'paper', 'read' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->sees)()['Sipho Dube'])->toBe('limits');
    ($this->in)(fn () => DB::table('fit_papers')->update(['kind' => 'fit']));
})->throws(QueryException::class, 'permission denied');

it('gives the next free times, never more than there are, and tells people', function (): void {
    $ids = ($this->in)(fn (): array => EmployerWorker::query()->where('employer_id', $this->builders->id)->pluck('id')->all());
    $before = ($this->in)(fn (): int => CentreMessage::query()->where('template', 'group_time')->count());
    ($this->company)()->post('/employer/people', ['list' => "Lebo Tau; 2001; Painter; 082 111 2233\nSipho Dube; 1040; Driver\n\nRosa Lee;;Cook"])->assertSessionHas('message.title', '2 people are new in the list');
    $lebo = ($this->worker)('Lebo Tau');
    ($this->company)()->post("/employer/days/{$this->next->id}/people", ['people' => [$lebo->id]])->assertSessionHas('message.kind', 'done');
    $seat = ($this->in)(fn (): EmployerSeat => EmployerSeat::query()->where('worker_id', $lebo->id)->sole());
    expect($seat->at)->toBe('09:00')->and(($this->in)(fn (): int => CentreMessage::query()->where('template', 'group_time')->count()))->toBe($before + 1);
    // 9 times in all, 4 are taken.
    ($this->company)()->from('/employer/book')->post("/employer/days/{$this->next->id}/people", ['people' => $ids])->assertSessionHas('message.kind', 'stopped');
    ($this->company)()->from('/employer/book')->post("/employer/seats/{$seat->id}/move", ['at' => '08:00'])->assertSessionHas('message.kind', 'stopped');
    ($this->company)()->post("/employer/seats/{$seat->id}/move", ['at' => '10:40'])->assertSessionHas('message.kind', 'done');
    // A day and a person of another employer.
    $bus = ($this->worker)('Gert Venter');
    ($this->company)()->post("/employer/days/{$this->next->id}/people", ['people' => [$bus->id]])->assertSessionHas('message.title', '0 people have a time');
    $day = ($this->in)(fn (): string => EmployerDay::query()->where('employer_id', $this->buses->id)->value('id'));
    ($this->company)()->post("/employer/days/{$day}/people", ['people' => [$lebo->id]])->assertNotFound();
    ($this->company)()->from('/x')->post('/employer/people', ['list' => 'Only A Name'])->assertSessionHas('message.kind', 'stopped');
    // The day is cancelled: only who has a phone hears it.
    ($this->as)(EM_DESK)->post("/centre/employers/days/{$this->next->id}/close")->assertSessionHas('message.text', '1 got a message. Call the employer too.');
});

it('marks who came, connects the file with the ID, and shows the doctor who waits', function (): void {
    $seat = ($this->in)(fn (): EmployerSeat => EmployerSeat::query()->with('worker')->where('day_id', $this->today->id)->get()->firstOrFail(fn (EmployerSeat $s): bool => $s->worker->name === 'Karen Louw'));
    ($this->as)(EM_DESK)->from('/x')->post("/centre/employers/seats/{$seat->id}", ['state' => 'came'])->assertRedirect();
    ($this->as)(EM_CLERK)->post("/centre/employers/seats/{$seat->id}", ['state' => 'came'])->assertForbidden();
    $file = ($this->in)(fn (): object => (object) Patient::query()->where('unchecked', false)->get()->firstOrFail(fn (Patient $p): bool => $p->last_name === 'Mokoena' || $p->birth_date < '2005-01-01' && ! EmployerWorker::query()->where('patient_id', $p->id)->exists())->only(['file_number', 'birth_date']));
    ($this->as)(EM_DESK)->from('/x')->post("/centre/employers/people/{$seat->worker_id}/file", ['number' => $file->file_number, 'birth' => '1960-01-01'])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(EM_DESK)->from('/x')->post("/centre/employers/people/{$seat->worker_id}/file", ['number' => $file->file_number, 'birth' => $file->birth_date])->assertSessionHas('message.kind', 'done');
    expect(array_column(($this->props)(($this->as)(EM_OWNER)->get('/centre/employers'))['board']['noPaper'], 'name'))->toContain('Karen Louw');
    ($this->sign)($seat->worker)->assertSessionHas('message.kind', 'done');
    // Signed: a wrong tap cannot take the visit back any more.
    ($this->as)(EM_DESK)->from('/x')->post("/centre/employers/seats/{$seat->id}", ['state' => 'booked'])->assertSessionHas('message.kind', 'stopped');
    // A day that has not come.
    $later = ($this->in)(fn (): string => EmployerSeat::query()->where('day_id', $this->next->id)->value('id'));
    ($this->as)(EM_DESK)->from('/x')->post("/centre/employers/seats/{$later}", ['state' => 'came'])->assertSessionHas('message.kind', 'stopped');
});

it('makes one invoice in a month without a name, and a credit note opens the visits again', function (): void {
    $make = fn (string $month) => ($this->as)(EM_CLERK)->from('/x')->post("/centre/employers/{$this->builders->id}/invoices", ['month' => $month]);
    $make('2027-09-01')->assertSessionHas('message.kind', 'stopped');
    $make('2027-08-01')->assertSessionHas('message.kind', 'done');
    $make('2027-08-01')->assertSessionHas('message.kind', 'stopped');
    $invoice = ($this->in)(fn (): EmployerInvoice => EmployerInvoice::query()->latest('number')->firstOrFail());
    expect($invoice->number)->toBe(3)->and($invoice->lines[0])->toMatchArray(['day' => '2027-08-10', 'name' => 'Health check for work', 'many' => 9, 'cents' => 45_000, 'amount' => 405_000])->and($invoice->total_cents)->toBe(405_000)->and($invoice->due_on)->toBe('2027-10-15');
    $page = json_encode(($this->props)(($this->company)()->get("/employer/invoices/{$invoice->id}"))['invoice']);
    expect($page)->not->toContain('Sipho')->not->toContain('Dube')->toContain('Demo Bank');
    // Whoever is on an invoice stays marked.
    $seat = ($this->in)(fn (): string => EmployerSeat::query()->where('invoice_id', $invoice->id)->value('id'));
    ($this->as)(EM_DESK)->from('/x')->post("/centre/employers/seats/{$seat}", ['state' => 'missed'])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(EM_CLERK)->from('/x')->post("/centre/employers/invoices/{$invoice->id}/credit", ['words' => 'Wrong price'])->assertSessionHas('message.kind', 'done');
    ($this->as)(EM_CLERK)->from('/x')->post("/centre/employers/invoices/{$invoice->id}/paid", ['day' => '2027-09-15', 'seen' => true])->assertSessionHas('message.kind', 'stopped');
    $make('2027-08-01')->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): array => EmployerInvoice::query()->orderBy('number')->pluck('credit_number', 'number')->all()))->toBe([1 => null, 2 => null, 3 => 4, 5 => null]);
    $again = ($this->in)(fn (): string => EmployerInvoice::query()->where('number', 5)->value('id'));
    ($this->as)(EM_CLERK)->from('/x')->post("/centre/employers/invoices/{$again}/paid", ['day' => '2027-09-15', 'seen' => true])->assertSessionHas('message.kind', 'done');
    ($this->as)(EM_DESK)->get("/centre/employers/invoices/{$again}")->assertForbidden();
});

it('counts VAT inside the price, only for a centre that is registered', function (): void {
    ($this->in)(fn () => DB::table('vat_settings')->updateOrInsert(['centre_id' => $this->centre->id], ['registered' => true, 'number' => '4000000000', 'created_at' => now(), 'updated_at' => now()]));
    ($this->as)(EM_OWNER)->post("/centre/employers/{$this->builders->id}/invoices", ['month' => '2027-08-01'])->assertSessionHas('message.kind', 'done');
    $line = ($this->in)(fn (): array => EmployerInvoice::query()->latest('number')->firstOrFail()->lines[0]);
    expect($line['vat'])->toBe((int) round(405_000 * $line['vat_rate'] / (10_000 + $line['vat_rate'])))->and($line['vat_rate'])->toBeGreaterThan(0);
    Update::query()->firstOrNew(['key' => 'finance'])->fill(['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()])->save();
    app(Updates::class)->forget();
    expect(($this->props)(($this->as)(EM_OWNER)->get('/centre/finance'))['money']['employers'] ?? 'not here')->toMatchArray(['billed' => 405_000, 'vat' => $line['vat']]);
});

it('closes at once: person, employer, last day, and the account', function (): void {
    ($this->company)()->get('/employer')->assertOk();
    $person = ($this->in)(fn (): EmployerPerson => EmployerPerson::query()->sole());
    ($this->as)(EM_DESK)->post("/centre/employers/contacts/{$person->id}/stop")->assertForbidden();
    ($this->as)(EM_OWNER)->from('/x')->post("/centre/employers/contacts/{$person->id}/stop")->assertSessionHas('message.kind', 'done');
    ($this->company)()->get('/employer/papers')->assertRedirect('/start');
    expect(DB::table('employer_doors')->count())->toBe(0);
    $invite = fn () => ($this->as)(EM_OWNER)->post("/centre/employers/{$this->builders->id}/contacts", ['name' => 'Nomsa Zulu', 'phone' => EM_COMPANY]);
    $invite()->assertSessionHas('message.kind', 'done');
    // The invitation works for seven days.
    $this->travel(8)->days();
    ($this->company)()->get('/employer')->assertRedirect('/start');
    $invite()->assertSessionHas('message.kind', 'done');
    ($this->company)()->get('/employer')->assertOk();
    // After the last day.
    ($this->in)(fn () => Employer::query()->whereKey($this->builders->id)->update(['until' => '2027-09-22']));
    ($this->company)()->get('/employer')->assertRedirect('/start');
    ($this->in)(fn () => Employer::query()->whereKey($this->builders->id)->update(['until' => '2027-12-01']));
    ($this->as)(EM_OWNER)->post("/centre/employers/{$this->builders->id}/stop", ['words' => 'It has ended'])->assertSessionHas('message.kind', 'done');
    ($this->company)()->get('/employer')->assertRedirect('/start');
    expect(DB::table('employer_doors')->where('employer_id', $this->builders->id)->count())->toBe(0);
});

it('ends the access when somebody deletes the own account', function (): void {
    app(Leaving::class)->ask(Account::forPhone(Phone::from(EM_COMPANY)), '1990-01-01');
    expect(DB::table('employer_doors')->count())->toBe(0)->and(($this->in)(fn (): string => EmployerPerson::query()->sole()->state))->toBe('stopped');
});

it('asks for the agreement first, and for names that say nothing about health', function (): void {
    $about = ['name' => 'New Company', 'contact' => 'Ann, 010 555 0199', 'address' => '', 'vat_number' => '', 'agreed_on' => '2027-09-10', 'until' => '2028-03-01', 'pay_days' => 14, 'checks' => [['name' => 'Health check for work', 'price' => '450,50', 'vat_kind' => 'standard']]];
    $open = fn (array $more, string $who = EM_OWNER) => ($this->as)($who)->from('/x')->post('/centre/employers', [...$about, ...$more]);
    $open([], EM_DESK)->assertForbidden();
    $open(['agreed_on' => '2027-09-20'])->assertSessionHas('message.kind', 'stopped');
    $open(['until' => '2028-09-20'])->assertSessionHas('message.kind', 'stopped');
    $open(['checks' => [['name' => 'HIV test', 'price' => '100', 'vat_kind' => 'standard']]])->assertSessionHas('message.kind', 'stopped');
    $open(['checks' => [['name' => 'Check', 'price' => 'free', 'vat_kind' => 'standard']]])->assertSessionHasErrors('checks.0.price');
    $open([])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): int => Employer::query()->where('name', 'New Company')->sole()->checks[0]['cents']))->toBe(45_050);
});

it('is not there without the switch, also for the employer and the worker', function (): void {
    ($this->props)(($this->as)(EM_OWNER)->get('/centre/employers'));
    Update::query()->where('key', 'employers')->delete();
    app(Updates::class)->forget();
    ($this->as)(EM_OWNER)->get('/centre/employers')->assertNotFound();
    expect(($this->props)(($this->as)(EM_OWNER)->get('/centre'))['employers'])->toBeNull();
    ($this->company)()->get('/employer')->assertRedirect('/start');
    expect(($this->in)(fn (): int => FitYes::query()->whereNull('ended_at')->count()))->toBe(7);
});
