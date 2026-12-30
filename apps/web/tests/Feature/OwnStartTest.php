<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Workplaces;
use App\Identity\Account;
use App\Joining\JoinRequest;
use App\Messages\HqMessage;
use App\OwnStart\Beginning;
use App\OwnStart\OwnStart;
use App\OwnStart\TryingGate;
use App\Packages\Invoices;
use App\Patients\Patient;
use App\Start\Practice;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const OWN_DOCTOR = '0825550001';
const OWN_OTHER = '0825550002';
const OWN_HQ = '0820000001';
const OWN_BOARD = '0820000002';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-10-06 09:00', new DateTimeZone('Africa/Johannesburg')));

    foreach (['own-start', Practice::UPDATE] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    hqMember('hq-super-admin', OWN_HQ);
    hqMember('hq-onboarding-and-training', OWN_BOARD);
    $this->rules = fn (array $said = [], string $by = OWN_HQ) => at($this, $by)->post('/hq/own-starts/rules', ['open' => true, 'free' => 30, 'keep' => 14, 'day' => 5, ...$said]);
    $this->asks = function (string $phone = OWN_DOCTOR, string $package = 'solo-gp'): JoinRequest {
        $this->post('/join', ['package' => $package, 'centre_name' => 'Khanya Practice', 'town' => 'Soweto', 'practice_number' => '', 'contact_name' => 'Dr Khanya Mbeki', 'phone' => $phone])->assertRedirect('/join');

        return JoinRequest::query()->orderByDesc('number')->firstOrFail();
    };
    $this->begin = fn (JoinRequest $r, string $by = OWN_DOCTOR) => at($this, $by)->post("/start/begin/{$r->number}");
    $this->send = fn (array $said = []) => $this->from('/centre/begin')->post('/centre/begin/numbers', ['council' => 'mp 0123456', 'practice' => '014 1234', 'mine' => true, ...$said]);
    $this->page = fn (): array => $this->get('/centre/begin')->assertOk()->viewData('page')['props']['page'];
    $this->hq = fn (JoinRequest $r, string $what, array $said, string $method = 'post') => at($this, OWN_BOARD)->{$method}("/hq/requests/{$r->id}/{$what}", $said);
    /** From nothing to an open practice. */
    $this->opened = function (): Centre {
        ($this->rules)();
        $r = ($this->asks)();
        ($this->begin)($r);
        ($this->send)()->assertSessionHas('message.kind', 'done');
        ($this->hq)($r, 'checks', ['checks' => ['practice', 'council', 'person', 'agreement']], 'put');
        ($this->hq)($r, 'approve', ['name' => 'Khanya Practice', 'here' => true])->assertSessionHas('message.kind', 'done');

        return Centre::query()->findOrFail($r->refresh()->opened_centre_id);
    };
    $this->inside = function (): void {
        at($this, OWN_DOCTOR)->post('/start/centres/'.Centre::query()->where('status', 'active')->sole()->id);
    };
});

it('is closed until the owner of the platform opens it', function (): void {
    $r = ($this->asks)();
    $this->get('/join')->assertInertia(fn ($p) => $p->where('alone', null));
    ($this->begin)($r)->assertSessionHas('message.kind', 'stopped');
    ($this->rules)([], OWN_BOARD)->assertForbidden();
    ($this->rules)(['free' => 500])->assertSessionHasErrors('free');
    ($this->rules)()->assertSessionHas('message.kind', 'done');
    $this->get('/join')->assertInertia(fn ($p) => $p->where('alone.freeDays', 30));
    // On the live system the launch door has to be open too.
    config(['platform.launch_gate' => true]);
    ($this->begin)($r)->assertSessionHas('message.text', 'We are not live yet. We call you when we begin.');
    expect(Centre::query()->count())->toBe(0);
    config(['platform.launch_gate' => false]);
    expect(fn () => DB::transaction(fn () => DB::table('own_start_rules')->update(['open' => false])))->toThrow(QueryException::class);
});

it('begins at once, only with the own proven number, and only for a doctor who works alone', function (): void {
    ($this->rules)();
    $r = ($this->asks)();
    ($this->begin)($r, OWN_OTHER)->assertNotFound();
    at($this, OWN_DOCTOR)->get('/start')->assertInertia(fn ($p) => $p->component('Places')->where('requests.0.begin', 'begin'));
    ($this->begin)($r)->assertRedirect('/centre/begin');
    ($this->begin)($r)->assertRedirect('/centre/begin');
    $centre = Centre::query()->sole();
    expect($centre->status)->toBe('trying')->and(($this->page)())->toMatchArray(['trying' => true, 'done' => 0, 'of' => 5, 'keptUntil' => '2027-10-20', 'freeDays' => 30]);
    // Nobody got a message, and HQ does not count it as a centre.
    expect(HqMessage::query()->count())->toBe(0);
    at($this, OWN_HQ)->get('/hq')->assertInertia(fn ($p) => $p->has('centres', 0));
    $big = ($this->asks)(OWN_OTHER, 'hospital');
    ($this->begin)($big, OWN_OTHER)->assertSessionHas('message.kind', 'stopped');
});

it('opens only the set-up: no patient, no colleague, no message', function (): void {
    ($this->rules)();
    ($this->begin)(($this->asks)());
    $this->get('/centre')->assertRedirect('/centre/begin');

    foreach (['/centre/patients', '/centre/team', '/centre/settings', '/centre/messages', '/centre/queue', '/centre/import', '/centre/scripts', '/centre/diary'] as $path) {
        $this->get($path)->assertRedirect('/centre/begin');
    }

    $this->post('/centre/patients', ['first_name' => 'Real'])->assertRedirect('/centre/begin');
    $this->post('/centre/team', ['phone' => '0825550003'])->assertRedirect('/centre/begin');

    foreach (['/centre/prices', '/centre/bills', '/centre/diary/plan', '/centre/activity'] as $path) {
        $this->get($path)->assertOk();
    }

    $this->post('/centre/prices/starter')->assertSessionHas('message.kind', 'done');
    $this->put('/centre/bills/settings', ['address' => '1 Demo Street', 'percent' => 10])->assertSessionDoesntHaveErrors();
    expect(collect(($this->page)()['steps'])->where('done', true)->pluck('key')->all())->toContain('address')
        ->and(app(CentreContext::class)->run(Centre::query()->sole()->id, fn (): int => Patient::query()->count()))->toBe(0);
    // The phone apps never see it.
    $centre = Centre::query()->sole();
    expect(app(Workplaces::class)->of(Account::query()->findOrFail(app(CentreContext::class)->run($centre->id, fn (): string => StaffMember::query()->sole()->account_id))))->toBe([]);
});

it('practises with made-up patients before the check, and comes back to the set-up', function (): void {
    ($this->rules)();
    ($this->begin)(($this->asks)());
    $this->post('/practice/enter')->assertRedirect('/centre/practice');
    $this->get('/centre/patients')->assertOk();
    expect(Centre::query()->where('status', 'practice')->count())->toBe(1);
    $this->post('/practice/leave')->assertRedirect('/centre/begin');
    expect(($this->page)()['exercises'])->toMatchArray(['begun' => true, 'done' => 0]);
    $this->get('/centre/patients')->assertRedirect('/centre/begin');
});

it('opens after a person has looked up four things, and keeps what was set up', function (): void {
    ($this->rules)();
    $r = ($this->asks)();
    ($this->begin)($r);
    $all = ['practice', 'council', 'person', 'agreement'];
    ($this->hq)($r, 'checks', ['checks' => $all], 'put');
    ($this->hq)($r, 'approve', ['name' => 'Khanya Practice', 'here' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->begin)($r);
    ($this->send)(['council' => 'none'])->assertSessionHasErrors('council');
    ($this->send)(['mine' => false])->assertSessionHasErrors('mine');
    ($this->send)()->assertSessionHas('message.kind', 'done');
    // New numbers have to be looked up again.
    expect($r->refresh()->checks)->toBe(['person', 'agreement'])->and($r->council_number)->toBe('MP 0123456')->and(DB::table('join_requests')->value('council_number'))->not->toContain('0123456');
    $this->post('/centre/prices/starter');
    ($this->hq)($r, 'checks', ['checks' => ['practice', 'person', 'agreement']], 'put');
    ($this->hq)($r, 'approve', ['name' => 'Khanya Practice', 'here' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)($r, 'checks', ['checks' => $all], 'put');
    ($this->hq)($r, 'approve', ['name' => 'Khanya Practice', 'here' => true])->assertSessionHas('message.kind', 'done');
    $centre = Centre::query()->sole();
    expect($centre->status)->toBe('active')->and(OwnStart::query()->sole()->free_until)->toBe('2027-11-05')->and(HqMessage::query()->sole()->template)->toBe('own_open');
    ($this->inside)();
    $this->get('/centre/patients')->assertOk();
    expect(($this->page)())->toMatchArray(['trying' => false, 'request' => null])->and(($this->page)()['free'])->toMatchArray(['left' => 30, 'paysFrom' => '2027-12-01', 'answer' => null])
        ->and(app(CentreContext::class)->run($centre->id, fn (): int => DB::table('services')->count()))->toBeGreaterThan(0);
});

it('hears a no with its reason, and asks again without beginning anew', function (): void {
    ($this->rules)();
    $r = ($this->asks)();
    ($this->begin)($r);
    ($this->send)();
    ($this->hq)($r, 'refuse', ['reason' => 'The number belongs to another name.'])->assertSessionHas('message.kind', 'done');
    at($this, OWN_DOCTOR)->get('/start')->assertInertia(fn ($p) => $p->where('requests.0.begin', 'go'));
    ($this->begin)($r)->assertRedirect('/centre/begin');
    expect(($this->page)()['request'])->toMatchArray(['stage' => 'refused', 'reason' => 'The number belongs to another name.']);
    ($this->send)(['council' => 'MP 0765432'])->assertSessionHas('message.kind', 'done');
    expect(JoinRequest::query()->whereIn('stage', JoinRequest::OPEN)->sole()->trying_centre_id)->toBe(Centre::query()->sole()->id)->and(($this->page)()['request']['stage'])->toBe('new');
});

it('sends no invoice without a yes, and the first one is for a whole month after the free days', function (): void {
    $centre = ($this->opened)();
    at($this, OWN_HQ)->put('/hq/invoices/company', ['name' => 'Example Company', 'address' => 'Pretoria', 'vat' => '4123456789', 'bank' => 'Example Bank 1'])->assertSessionHas('message.kind', 'done');
    $this->travelTo(new DateTimeImmutable('2027-12-02 07:00', new DateTimeZone('Africa/Johannesburg')));
    expect(app(Invoices::class)->make($centre))->toBeNull();
    $this->travelTo(new DateTimeImmutable('2027-10-20 09:00', new DateTimeZone('Africa/Johannesburg')));
    ($this->inside)();
    $price = ($this->page)()['price']['total'];
    $this->post('/centre/begin/yes', ['price' => $price, 'read' => false])->assertSessionHasErrors('read');
    $this->post('/centre/begin/yes', ['price' => $price - 1, 'read' => true])->assertSessionHas('message.kind', 'stopped');
    $this->post('/centre/begin/yes', ['price' => $price, 'read' => true])->assertSessionHas('message.kind', 'done');
    expect(DB::table('centre_accounts')->where('for_centre_id', $centre->id)->value('billed_from'))->toBe('2027-12-01');
    // Another mind before the first invoice.
    $this->post('/centre/begin/no', ['words' => 'Too early for me'])->assertSessionHas('message.kind', 'done');
    expect(DB::table('centre_accounts')->where('for_centre_id', $centre->id)->value('billed_from'))->toBeNull()->and($centre->refresh()->status)->toBe('active');
    $this->get('/centre/patients')->assertOk();
    $this->post('/centre/begin/yes', ['price' => $price, 'read' => true])->assertSessionHas('message.kind', 'done');
    $this->travelTo(new DateTimeImmutable('2027-12-01 07:00', new DateTimeZone('Africa/Johannesburg')));
    expect(app(Invoices::class)->make($centre)?->total_cents)->toBe($price);
    ($this->inside)();
    $this->post('/centre/begin/no')->assertSessionHas('message.kind', 'stopped');
});

it('throws away what nobody finished, and never what was sent', function (): void {
    ($this->rules)();
    ($this->begin)(($this->asks)());
    $this->post('/practice/enter');
    $sent = ($this->asks)(OWN_OTHER);
    ($this->begin)($sent, OWN_OTHER);
    ($this->send)();
    $this->travel(14)->days();
    expect(app(Beginning::class)->endOld())->toBe(0);
    $this->travel(1)->days();
    expect(app(Beginning::class)->endOld())->toBe(1)->and(Centre::query()->where('status', 'retired')->where('locked_key', '')->count())->toBe(2)->and(Centre::query()->where('status', TryingGate::STATUS)->count())->toBe(1);
    // The request itself stays, so HQ can still call, and the doctor may begin again.
    at($this, OWN_DOCTOR)->get('/start')->assertInertia(fn ($p) => $p->where('requests.0.begin', 'begin'));
});

it('stops when too many begin on one day', function (): void {
    ($this->rules)(['day' => 1]);
    ($this->begin)(($this->asks)());
    ($this->begin)(($this->asks)(OWN_OTHER), OWN_OTHER)->assertSessionHas('message.title', fn ($t): bool => $t !== '')->assertSessionHas('message.kind', 'stopped');
    expect(Centre::query()->count())->toBe(1);
});

it('shows HQ who waits, without a word about patients', function (): void {
    ($this->rules)();
    $r = ($this->asks)();
    ($this->begin)($r);
    ($this->send)();
    $page = at($this, OWN_BOARD)->get('/hq/own-starts')->assertOk()->viewData('page')['props']['page'];
    expect($page['rows'][0])->toMatchArray(['name' => 'Khanya Practice', 'state' => 'check', 'request' => $r->id])->and($page['numbers'])->toMatchArray(['asked' => 1, 'began' => 1, 'sent' => 1, 'opened' => 0])->and($page['maySet'])->toBeFalse();
    at($this, OWN_BOARD)->get("/hq/requests/{$r->id}")->assertInertia(fn ($p) => $p->where('request.needed', ['practice', 'council', 'person', 'agreement'])->where('request.own.council', 'MP 0123456'));
    Update::query()->where('key', 'own-start')->delete();
    app()->forgetScopedInstances();
    at($this, OWN_BOARD)->get('/hq/own-starts')->assertNotFound();
});
