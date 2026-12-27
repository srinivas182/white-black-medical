<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Bills\CashDesk;
use App\Bills\PayWay;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Claims\Claim;
use App\Claims\ClaimDesk;
use App\Country\Country;
use App\Diary\Visit;
use App\Identity\Account;
use App\Identity\Phone;
use App\Online\OnlinePayment;
use App\OwnPart\LikelyCost;
use App\OwnPart\OwnPart;
use App\OwnPart\VisitCost;
use App\Patients\Patient;
use App\Prices\Payer;
use App\Prices\PriceBook;
use App\Prices\PriceList;
use App\Prices\Service;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const MO_OWNER = '0821655001';
const MO_MOTHER = '0821655002';
const MO_DESK = '0821655003';
const MO_NURSE = '0821655004';
const MO_STRANGER = '0821655005';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-06 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => MO_OWNER, '--money' => MO_MOTHER])->assertSuccessful();
    $this->centre = Centre::query()->sole();
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $this->owner = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner());
        app(Team::class)->invite(Phone::from(MO_DESK), 'Eve', ['receptionist'], $this->owner);
        app(Team::class)->invite(Phone::from(MO_NURSE), 'Dora', ['nurse'], $this->owner);
        $this->file = fn (string $first): Patient => Patient::query()->get()->firstOrFail(fn (Patient $p): bool => $p->first_name === $first);
        $this->me = ($this->file)('Nomvula');
        $this->child = ($this->file)('Thabiso');
        $this->link = CareLink::query()->where('patient_id', $this->me->id)->sole()->id;
        $this->own = Bill::query()->where('patient_id', $this->me->id)->sole();
    });
    $this->rows = fn (string $phone = MO_MOTHER): array => at($this, $phone)->get('/me/money')->assertOk()->viewData('page')['props']['mine']['rows'];
    $this->desk = fn (string $phone = MO_DESK) => at($this, $phone, $this->centre)->from('/centre/bills');
    $this->set = fn (string $bill, array $change = [], string $phone = MO_DESK) => ($this->desk)($phone)->post("/centre/bills/{$bill}/own", ['amount' => '100', 'why' => 'left', 'words' => '', 'looked' => true, 'send' => false, ...$change]);
    // Inside the centre only.
    $this->bill = fn (string $id): Bill => Bill::query()->with(['payments', 'creditNote'])->findOrFail($id);
    $this->off = function (): void {
        Update::query()->where('key', 'patient-money')->delete();
        app()->forgetScopedInstances();
    };
});

it('says in one plain sentence what to pay and where each claim is', function (): void {
    $rows = collect(($this->rows)())->keyBy('state');
    expect($rows->keys()->sort()->values()->all())->toBe(['own', 'paid', 'with']);
    expect($rows['own'])->toMatchArray(['who' => 'Nomvula', 'due' => 14500, 'online' => true, 'asked' => true, 'scheme' => 'Demo Scheme Gold']);
    // The claim of the child is with the medical aid: nobody asks for money.
    expect($rows['with'])->toMatchArray(['who' => 'Thabiso', 'due' => 0, 'online' => false]);
    $page = at($this, MO_MOTHER)->get("/me/money/{$this->link}/{$this->own->id}")->assertOk();
    // Neither the code of the illness nor its words.
    expect((string) $page->getContent())->toContain('You can also pay in two parts')->not->toContain('QX1')->not->toContain('cough');
    expect(at($this, MO_MOTHER)->get('/me')->viewData('page')['props']['money'])->toBe(1);
});

it('shows a bill to nobody else', function (): void {
    expect(($this->rows)(MO_STRANGER))->toBe([]);
    at($this, MO_STRANGER)->get("/me/money/{$this->link}/{$this->own->id}")->assertNotFound();
    // The own link with a bill of somebody else.
    $other = ($this->in)(fn () => Bill::query()->where('patient_id', ($this->file)('Lerato')->id)->sole()->id);
    at($this, MO_MOTHER)->get("/me/money/{$this->link}/{$other}")->assertNotFound();
    at($this, MO_MOTHER)->post("/me/money/{$this->link}/{$other}/pay")->assertNotFound();
    // Without a code from the desk nothing opens.
    ($this->in)(fn () => CareLink::query()->whereKey($this->link)->update(['sees_all' => false]));
    at($this, MO_MOTHER)->get("/me/money/{$this->link}/{$this->own->id}")->assertNotFound();
});

it('closes the bills of a child from 12 years on', function (): void {
    expect(array_column(($this->rows)(), 'who'))->toContain('Thabiso');
    $this->travelTo(new DateTimeImmutable('2031-03-03 09:00', new DateTimeZone('Africa/Johannesburg')));
    expect(array_column(($this->rows)(), 'who'))->not->toContain('Thabiso')->toContain('Nomvula');
});

it('asks for the own part only, straight to the centre', function (): void {
    $address = at($this, MO_MOTHER)->post("/me/money/{$this->link}/{$this->own->id}/pay")->assertRedirect()->headers->get('Location');
    $path = (string) parse_url((string) $address, PHP_URL_PATH);
    app()->forgetScopedInstances();
    $bill = $this->get($path)->assertOk()->viewData('page')['props']['bill'];
    expect($bill)->toMatchArray(['open' => 14500, 'part' => false, 'later' => false]);
    // The medical aid takes money back: more is open, and the patient still pays the own part only.
    ($this->in)(fn () => app(CashDesk::class)->undo(($this->bill)($this->own->id)->payments->sole(), 'Taken back by the medical aid', Country::of('ZA'), $this->owner));
    app()->forgetScopedInstances();
    expect($this->get($path)->viewData('page')['props']['bill'])->toMatchArray(['open' => 14500, 'part' => true]);
    $this->post($path);
    expect(($this->in)(fn () => OnlinePayment::query()->sole()->amount_cents))->toBe(14500);
});

it('asks for nothing while the medical aid looks, on every road', function (): void {
    $waits = ($this->in)(fn () => Bill::query()->where('patient_id', $this->child->id)->with(['payments', 'creditNote'])->get()->firstOrFail(fn (Bill $b): bool => $b->open() > 0));
    $link = ($this->in)(fn () => CareLink::query()->where('patient_id', $this->child->id)->sole()->id);
    at($this, MO_MOTHER)->from('/me')->post("/me/money/{$link}/{$waits->id}/pay")->assertSessionHas('message.kind', 'stopped');
    ($this->desk)()->post("/centre/bills/{$waits->id}/send")->assertSessionHas('message.text', 'The patient has nothing to pay now. First the medical aid answers, then you write down the own part.');
    ($this->desk)()->post("/centre/bills/{$waits->id}/pay-link")->assertSessionHas('message.kind', 'stopped');
    // The own part is taken back: a link that went out before asks for nothing any more.
    $path = (string) parse_url((string) at($this, MO_MOTHER)->post("/me/money/{$this->link}/{$this->own->id}/pay")->headers->get('Location'), PHP_URL_PATH);
    ($this->in)(fn () => app(CashDesk::class)->undo(($this->bill)($this->own->id)->payments->sole(), 'Mistake', Country::of('ZA'), $this->owner));
    ($this->desk)()->post("/centre/bills/{$this->own->id}/own/back")->assertSessionHas('message.title', 'Taken back');
    app()->forgetScopedInstances();
    expect($this->get($path)->viewData('page')['props']['bill'])->toMatchArray(['open' => 0, 'later' => true]);
    ($this->desk)()->post("/centre/bills/{$this->own->id}/own/back")->assertSessionHas('message.kind', 'stopped');
});

it('lets the desk write the own part, once somebody has thought of the law', function (): void {
    $bill = ($this->in)(fn () => Bill::query()->where('patient_id', ($this->file)('Musa')->id)->sole()->id);
    ($this->set)($bill, ['looked' => false])->assertSessionHasErrors('looked');
    ($this->set)($bill, ['amount' => '110,01'])->assertSessionHasErrors('amount');
    ($this->set)($bill, ['amount' => 'much'])->assertSessionHasErrors('amount');
    ($this->set)($bill, ['why' => 'because'])->assertSessionHasErrors('why');
    ($this->set)($bill, [], MO_NURSE)->assertForbidden();
    ($this->set)($bill)->assertSessionHas('message.title', 'The own part is written down');
    ($this->set)($bill, ['amount' => '110,00', 'why' => 'rule'])->assertSessionHas('message.kind', 'done');
    // The first stays in the history, one counts.
    ($this->in)(fn () => expect(OwnPart::query()->where('bill_id', $bill)->count())->toBe(2)->and(OwnPart::query()->where('bill_id', $bill)->whereNull('gone_at')->sole()->amount_cents)->toBe(11000));
    $desk = ($this->desk)()->get("/centre/bills/{$bill}")->viewData('page')['props']['own'];
    expect($desk)->toMatchArray(['due' => 11000, 'state' => 'own'])->and($desk['part'])->toMatchArray(['amount' => 11000, 'by' => 'Eve']);
    // A bill of which no claim goes has no own part: the patient pays all of it.
    ($this->in)(fn () => Claim::query()->where('bill_id', $bill)->update(['state' => 'closed', 'closed' => 'self']));
    ($this->set)($bill)->assertSessionHas('message.kind', 'stopped');
});

it('counts what the patient has paid already', function (): void {
    $pay = fn (int $cents) => ($this->in)(fn () => app(CashDesk::class)->receive(($this->bill)($this->own->id), PayWay::Card, $cents, (string) str()->uuid(), Country::of('ZA'), $this->owner));
    $pay(5000);
    $row = fn (): array => collect(($this->rows)())->firstWhere('id', $this->own->id);
    expect($row())->toMatchArray(['due' => 9500, 'state' => 'own']);
    // More than was paid is not possible, less than was paid leaves nothing to ask for.
    ($this->set)($this->own->id, ['amount' => '145,01'])->assertSessionHasErrors('amount');
    ($this->set)($this->own->id, ['amount' => '50'])->assertSessionHas('message.kind', 'done');
    expect($row())->toMatchArray(['due' => 0, 'state' => 'done']);
    ($this->set)($this->own->id, ['amount' => '145'])->assertSessionHas('message.kind', 'done');
    $pay(9500);
    expect($row())->toMatchArray(['due' => 0, 'state' => 'paid']);
});

it('gives the whole bill to the patient when no claim goes', function (): void {
    $waits = ($this->in)(fn () => Bill::query()->where('patient_id', $this->child->id)->with(['payments', 'creditNote'])->get()->firstOrFail(fn (Bill $b): bool => $b->open() > 0));
    ($this->in)(fn () => Claim::query()->where('bill_id', $waits->id)->update(['state' => 'closed', 'closed' => 'self']));
    expect(collect(($this->rows)())->firstWhere('id', $waits->id))->toMatchArray(['due' => $waits->open(), 'state' => 'self']);
});

it('brings a question to the desk and the answer back', function (): void {
    $path = "/me/money/{$this->link}/{$this->own->id}/ask";
    $key = (string) str()->uuid();
    $list = fn (): array => ($this->desk)()->get('/centre/bills/own')->assertOk()->viewData('page')['props']['page'];
    expect($list()['numbers'])->toMatchArray(['questions' => 1, 'rest' => 2]);
    at($this, MO_MOTHER)->from('/me')->post($path, ['words' => 'Is it for the test?', 'key' => $key])->assertSessionHas('message.kind', 'done');
    at($this, MO_MOTHER)->from('/me')->post($path, ['words' => 'Is it for the test?', 'key' => $key]);
    at($this, MO_MOTHER)->from('/me')->post($path, ['words' => 'Third', 'key' => (string) str()->uuid()]);
    at($this, MO_MOTHER)->from('/me')->post($path, ['words' => 'Fourth', 'key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'stopped');
    expect($list()['questions'][0])->toMatchArray(['patient' => 'Nomvula Khoza', 'words' => 'Third']);
    ($this->desk)(MO_NURSE)->post("/centre/bills/{$this->own->id}/answer", ['words' => 'x y', 'key' => (string) str()->uuid()])->assertForbidden();
    ($this->desk)()->post("/centre/bills/{$this->own->id}/answer", ['words' => 'It is for the visit.', 'key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'done');
    expect($list()['numbers']['questions'])->toBe(0);
    expect(collect(($this->rows)())->firstWhere('id', $this->own->id))->toMatchArray(['asked' => false, 'answered' => true]);
    expect(($this->in)(fn () => DB::table('bill_talks')->pluck('words')->implode(' ')))->not->toContain('visit');
    $other = ($this->in)(fn () => Bill::query()->where('patient_id', ($this->file)('Musa')->id)->sole()->id);
    ($this->desk)()->post("/centre/bills/{$other}/answer", ['words' => 'Hello', 'key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'stopped');
});

it('shows the desk who pays, who waits long and what to decide', function (): void {
    $page = ($this->desk)()->get('/centre/bills/own')->assertOk()->viewData('page')['props']['page'];
    expect($page['numbers'])->toBe(['open' => 65500, 'count' => 4, 'rest' => 2, 'questions' => 1, 'late' => 1]);
    expect($page['rows'][0])->toMatchArray(['patient' => 'Fatima Jacobs', 'due' => 18000, 'days' => 38]);
    expect(array_sum(array_column($page['ages'], 'value')))->toBe(65500);
    expect($page['weeks']['asked'])->toHaveCount(8)->and(array_sum($page['weeks']['paid']))->toBe(25000);
    expect(($this->desk)()->get('/centre/bills')->viewData('page')['props']['own'])->toBe(3);
    ($this->desk)(MO_NURSE)->get('/centre/bills/own')->assertForbidden();
});

it('shows the likely cost before booking, and keeps what the patient saw', function (): void {
    [$service, $person] = ($this->in)(fn () => [Service::query()->where('name', 'Doctor visit')->sole(), CareLink::query()->whereKey($this->link)->sole()->person_id]);
    $form = at($this, MO_MOTHER)->get("/me/book/{$this->centre->id}?service={$service->id}")->assertOk()->viewData('page')['props'];
    $costs = reset($form['costs']);
    $staff = array_key_first($costs[$person]);
    // The medical aid said that R300 is left.
    $price = $costs['medical_aid'][$staff]['price'];
    expect($costs[$person][$staff])->toMatchArray(['payer' => 'medical_aid', 'kind' => 'part', 'least' => $price - 30000, 'most' => $price, 'said' => '2027-09-06', 'left' => 30000]);
    expect($costs['medical_aid'][$staff])->toMatchArray(['kind' => 'ask', 'least' => 0, 'said' => null])->and($costs['cash'][$staff])->toMatchArray(['kind' => 'cash']);
    $day = collect($form['days'])->firstWhere('free', '>', 0)['day'];
    $slot = $form['times'][$day][0];
    at($this, MO_MOTHER)->post("/me/book/{$this->centre->id}", ['service' => $service->id, 'staff' => $slot['people'][0], 'day' => $day, 'time' => $slot['time'], 'who' => $person, 'reason' => 'Control', 'key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'done');
    [$visit, $told] = ($this->in)(fn () => [Visit::query()->where('link_id', $this->link)->sole(), VisitCost::query()->sole()]);
    expect($told)->most_cents->toBe($price)->least_cents->toBe($price - 30000)->kind->toBe('part');
    // The price goes up later. The page says both.
    ($this->in)(fn () => app(PriceBook::class)->set($service, Payer::MedicalAid, $price + 1000, $day > '2027-09-07' ? '2027-09-07' : $day, null, Country::of('ZA'), $this->owner));
    $cost = at($this, MO_MOTHER)->get("/me/visits/{$this->link}/{$visit->id}")->assertOk()->viewData('page')['props']['visit']['cost'];
    expect($cost['now']['most'])->toBe($price + 1000)->and($cost['told'])->toMatchArray(['most' => $price, 'on' => '2027-09-06']);
    expect(($this->desk)()->get("/centre/visits/{$visit->id}")->viewData('page')['props']['cost']['told']['most'])->toBe($price);
    // What a patient saw cannot be changed by anybody.
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => VisitCost::query()->update(['most_cents' => 1]))))->toThrow(QueryException::class);
});

it('forgets an old answer of the medical aid', function (): void {
    $service = ($this->in)(fn () => Service::query()->where('name', 'Doctor visit')->sole()->id);
    $this->travel(8)->days();
    $form = at($this, MO_MOTHER)->get("/me/book/{$this->centre->id}?service={$service}")->viewData('page')['props'];
    $person = ($this->in)(fn () => CareLink::query()->whereKey($this->link)->sole()->person_id);
    expect(reset(reset($form['costs'])[$person])['kind'])->toBe('ask');
});

it('asks for the cash price when nobody is a member, and says when there is no price', function (): void {
    [$service, $person] = ($this->in)(function (): array {
        app(ClaimDesk::class)->asked($this->me, ['way' => 'phone', 'active' => 'no', 'left' => 'unknown', 'cents' => null, 'reference' => '', 'words' => '', 'key' => (string) str()->uuid()], $this->centre, $this->owner);

        return [Service::query()->where('name', 'Doctor visit')->sole()->id, CareLink::query()->whereKey($this->link)->sole()->person_id];
    });
    $costs = fn (string $s): array => (array) reset(at($this, MO_MOTHER)->get("/me/book/{$this->centre->id}?service={$s}")->viewData('page')['props']['costs']);
    $all = $costs($service);
    expect(reset($all[$person]))->toMatchArray(['kind' => 'no', 'most' => reset($all['cash'])['price']]);
    ($this->in)(function (): void {
        $free = app(PriceBook::class)->add(['name' => 'Talk', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'standard'], $this->owner)->id;
        expect(app(LikelyCost::class)->of(PriceList::load(), '2027-09-06', $free, null, 'cash', null))->toBeNull();
    });
});

it('works the same in the app', function (): void {
    $token = Account::forPhone(Phone::from(MO_MOTHER))->createToken('phone');
    $token->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();
    $api = fn () => $this->withToken($token->plainTextToken);
    auth()->forgetGuards();
    expect($api()->getJson('/api/v1/me/people')->assertOk()->json('money'))->toBe(1);
    expect($api()->getJson('/api/v1/me/money')->assertOk()->json('mine.rows'))->toHaveCount(3);
    $path = "/api/v1/me/money/{$this->link}/{$this->own->id}";
    expect($api()->getJson($path)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('page.bill.due'))->toBe(14500);
    expect($api()->postJson("{$path}/pay")->assertOk()->json('address'))->toContain('/pay/');
    expect($api()->postJson("{$path}/ask", ['words' => 'Hello there', 'key' => (string) str()->uuid()])->assertOk()->json('page.bill.talk'))->toHaveCount(2);
});

it('is as before when it is switched off', function (): void {
    ($this->off)();
    expect(($this->rows)())->toBe([]);
    expect(at($this, MO_MOTHER)->get('/me')->viewData('page')['props']['money'])->toBeNull();
    at($this, MO_MOTHER)->get("/me/money/{$this->link}/{$this->own->id}")->assertNotFound();
    ($this->desk)()->get('/centre/bills/own')->assertNotFound();
    ($this->set)($this->own->id)->assertNotFound();
    expect(($this->desk)()->get("/centre/bills/{$this->own->id}")->viewData('page')['props']['own'])->toBeNull();
    // A link asks for all that is open again.
    $waits = ($this->in)(fn () => Bill::query()->where('patient_id', $this->child->id)->with(['payments', 'creditNote'])->get()->firstOrFail(fn (Bill $b): bool => $b->open() > 0)->id);
    ($this->desk)()->post("/centre/bills/{$waits}/pay-link")->assertSessionHas('payLink');
    $service = ($this->in)(fn () => Service::query()->where('name', 'Doctor visit')->sole()->id);
    expect(at($this, MO_MOTHER)->get("/me/book/{$this->centre->id}?service={$service}")->viewData('page')['props']['costs'])->toBeNull();
});
