<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Buying\BuyRequest;
use App\Buying\Order;
use App\Buying\OrderLine;
use App\Care\Treatment;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Diary\Visit;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Safety\Incident;
use App\Safety\IncidentLine;
use App\Safety\LookFlag;
use App\Safety\NoticeCentre;
use App\Safety\SafetyNotice;
use App\Shop\Product;
use App\Shop\VendorMember;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

const CHIEF_OF_SAFETY = '0821111111';
const PORTER = '0836666666';
const DESK_LADY = '0837777777';
const MAKER = '0839999999';
const WATCHDOG = '0820000004';
const HAPPENED = ['kind' => 'care', 'harm' => 'almost', 'words' => 'Two patients have the same name. We noticed it in time.', 'place' => 'Room 1', 'day' => '2027-01-05', 'named' => true];

beforeEach(function (): void {
    Storage::fake('local');
    $this->travelTo(new DateTimeImmutable('2027-01-05 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => CHIEF_OF_SAFETY]);
    $this->centre = Centre::query()->sole();
    $this->inside = function (Closure $work, ?Centre $c = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($c ?? $this->centre)->id, $work);
    };
    ($this->inside)(function (): void {
        app(Team::class)->invite(Phone::from(PORTER), 'Thandi Khumalo', ['nurse'], StaffMember::query()->firstOrFail());
        app(Team::class)->invite(Phone::from(DESK_LADY), 'Zodwa Sithole', ['receptionist'], StaffMember::query()->firstOrFail());
        $this->sipho = Patient::query()->where('file_number', 1)->sole()->id;
    });
    $this->go = fn (string $phone) => at($this, $phone, $this->centre);

    // Somebody who never came in gets no alarm.
    foreach ([CHIEF_OF_SAFETY, PORTER, DESK_LADY] as $phone) {
        ($this->go)($phone)->withSession(['centre_is_new' => true])->get('/centre')->assertOk();
    }

    $this->props = fn ($r): array => $r->assertOk()->viewData('page')['props'];
    $this->report = function (array $change = [], string $phone = PORTER): Incident {
        ($this->go)($phone)->post('/centre/safety/report', [...HAPPENED, ...$change])->assertSessionHasNoErrors()->assertSessionHas('message.kind', 'done');

        return ($this->inside)(fn (): Incident => Incident::query()->orderByDesc('number')->firstOrFail());
    };
    $this->finish = function (Incident $i): void {
        foreach (($this->inside)(fn () => $i->steps()->whereNull('done_at')->pluck('id')) as $step) {
            ($this->go)(CHIEF_OF_SAFETY)->post("/centre/safety/incidents/{$i->id}/steps/{$step}", ['note' => 'Done by hand'])->assertSessionHas('message.kind', 'done');
        }
    };
});

it('lets everybody report, and only the lead work on it', function (): void {
    ($this->go)(DESK_LADY)->post('/centre/safety/report', [...HAPPENED, 'words' => 'x', 'day' => '2027-01-06'])->assertSessionHasErrors(['words', 'day']);
    $mine = ($this->report)([], DESK_LADY);
    expect($mine)->number->toBe(1)->level->toBe(4);
    $seen = ($this->props)(($this->go)(DESK_LADY)->get("/centre/safety/incidents/{$mine->id}"))['incident'];
    expect($seen['words'])->toContain('same name')->and($seen['steps'])->toBe([])->and($seen['mayHandle'])->toBeFalse();
    // A colleague who did not report it does not find it.
    ($this->go)(PORTER)->get("/centre/safety/incidents/{$mine->id}")->assertNotFound();
    $this->post("/centre/safety/incidents/{$mine->id}/close", ['learned' => 'Nothing to see here'])->assertForbidden();
    expect(($this->props)(($this->go)(PORTER)->get('/centre/safety')))->lead->toBeNull()->mine->toBe([]);

    ($this->go)(CHIEF_OF_SAFETY)->post("/centre/safety/incidents/{$mine->id}/close", ['learned' => 'We show the birth date now'])->assertSessionHas('message.kind', 'stopped');
    ($this->finish)($mine);
    $this->post("/centre/safety/incidents/{$mine->id}/close", ['learned' => 'We show the birth date now'])->assertSessionHas('message.kind', 'done');
    $this->post("/centre/safety/incidents/{$mine->id}/words", ['words' => 'More'])->assertSessionHas('message.kind', 'stopped');
    $this->post("/centre/safety/incidents/{$mine->id}/again", ['why' => 'It happened again'])->assertSessionHas('message.kind', 'done');
    expect(($this->props)(($this->go)(DESK_LADY)->get("/centre/safety/incidents/{$mine->id}"))['incident']['learned'])->toBe('We show the birth date now');
});

it('keeps no trace of a person who reports without a name', function (): void {
    $i = ($this->report)(['named' => false, 'words' => 'The doctor was tired and shouted at a patient.']);
    $who = Account::forPhone(Phone::from(PORTER))->id;
    ($this->inside)(function () use ($i, $who): void {
        $member = StaffMember::query()->where('account_id', $who)->sole()->id;
        expect($i->reported_by)->toBeNull();
        $line = Activity::query()->where('action', 'incident.reported')->sole();
        expect($line->staff_member_id)->toBeNull()->and($line->actor)->toBe('Somebody');
        expect(json_encode([DB::table('incidents')->get(), DB::table('incident_steps')->get(), DB::table('incident_lines')->get()]))->not->toContain($member);
    });
    expect(($this->props)(($this->go)(PORTER)->get('/centre/safety'))['mine'])->toBe([]);
});

it('calls the leads for a serious one, and adds the step for the authority', function (): void {
    $i = ($this->report)(['harm' => 'serious', 'patient' => $this->sipho]);
    ($this->inside)(function () use ($i): void {
        expect($i->level)->toBe(1)->and($i->patient_id)->toBe($this->sipho)->and($i->steps()->pluck('key')->all())->toContain('authority')
            ->and(CentreMessage::query()->where('template', 'incident_serious')->count())->toBe(1)
            // Locked, like everything about people.
            ->and((string) DB::table('incidents')->value('words'))->not->toContain('patients');
    });

    // The lead can correct the guess of the reporter. More steps come, none goes.
    $small = ($this->report)();
    ($this->go)(CHIEF_OF_SAFETY)->post("/centre/safety/incidents/{$small->id}/level", ['level' => 1, 'why' => 'The patient went to hospital'])->assertSessionHas('message.kind', 'done');
    $this->post("/centre/safety/incidents/{$small->id}/level", ['level' => 3, 'why' => 'It was less than we thought'])->assertSessionHas('message.kind', 'done');
    $page = ($this->props)($this->get("/centre/safety/incidents/{$small->id}"))['incident'];
    expect($page['steps'])->toHaveCount(5)->and($page['level'])->toBe(3)->and($page['lines'])->toHaveCount(2);
    expect(fn () => ($this->inside)(fn () => IncidentLine::query()->update(['text' => 'x'])))->toThrow(Exception::class);
});

it('always asks for the regulator and the people after a privacy breach, however small', function (): void {
    $i = ($this->report)(['kind' => 'privacy', 'harm' => 'almost']);
    expect(($this->inside)(fn (): array => $i->steps()->pluck('key')->all()))->toContain('regulator')->toContain('people');
});

it('finds looks that somebody should ask about, once, and not the usual ones', function (): void {
    // The demo registered these patients and gave them visits today. After two months that is no reason any more.
    $this->travel(60)->days();
    $johan = ($this->inside)(function (): string {
        $id = Patient::query()->where('file_number', 3)->sole()->id;
        // Johan has a visit next week: a good reason.
        Visit::query()->where('patient_id', $id)->firstOrFail()->update(['state' => 'booked', 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addMinutes(15)]);

        return $id;
    });
    ($this->go)(PORTER)->get("/centre/patients/{$this->sipho}")->assertOk();
    ($this->go)(PORTER)->get("/centre/patients/{$johan}")->assertOk();
    $this->artisan('safety:watch', ['--today' => true])->assertSuccessful();
    $this->artisan('safety:watch', ['--today' => true])->assertSuccessful();
    $flag = ($this->inside)(fn (): LookFlag => LookFlag::query()->sole());
    expect($flag->reasons)->toBe(['family', 'no_reason'])->and($flag->looks)->toBe(1);

    ($this->go)(PORTER)->post("/centre/safety/looks/{$flag->id}", ['fine' => true, 'note' => 'It is my brother'])->assertForbidden();
    ($this->go)(CHIEF_OF_SAFETY)->post("/centre/safety/looks/{$flag->id}", ['fine' => false, 'note' => ''])->assertSessionHasErrors('note');
    $this->post("/centre/safety/looks/{$flag->id}", ['fine' => false, 'note' => 'She wanted to know why he was here'])->assertSessionHas('message.title', 'It is an incident now');
    $this->post("/centre/safety/looks/{$flag->id}", ['fine' => true, 'note' => 'No'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->inside)(fn (): string => Incident::query()->sole()->kind))->toBe('privacy');
});

it('does not let a lead judge the own look, when somebody else can', function (): void {
    $flag = fn (): LookFlag => ($this->inside)(fn (): LookFlag => LookFlag::create(['staff_member_id' => StaffMember::query()->where('account_id', Account::forPhone(Phone::from(CHIEF_OF_SAFETY))->id)->sole()->id, 'patient_id' => $this->sipho, 'day' => '2027-01-0'.random_int(1, 4), 'looks' => 1, 'reasons' => ['self']]));
    $first = $flag();
    ($this->go)(CHIEF_OF_SAFETY)->post("/centre/safety/looks/{$first->id}", ['fine' => true, 'note' => 'My own file'])->assertSessionHas('message.kind', 'done');
    ($this->inside)(function (): void {
        app(Team::class)->invite(Phone::from('0838888888'), 'Pieter Botha', ['practice-manager'], StaffMember::query()->firstOrFail());
        StaffMember::query()->where('account_id', Account::forPhone(Phone::from('0838888888'))->id)->update(['status' => 'active']);
        LookFlag::query()->update(['state' => 'open']);
    });
    ($this->go)(CHIEF_OF_SAFETY)->post("/centre/safety/looks/{$first->id}", ['fine' => true, 'note' => 'My own file'])->assertSessionHas('message.kind', 'stopped');
});

it('reminds of papers that end, and puts the new one in place of the old one', function (): void {
    $nurse = ($this->inside)(fn (): string => StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->name === 'Thandi Khumalo')->id);
    $paper = ['person' => $nurse, 'kind' => 'sanc', 'title' => '', 'number' => '1234567', 'ends' => '2027-01-25'];
    ($this->go)(PORTER)->post('/centre/safety/papers', $paper)->assertForbidden();
    ($this->go)(CHIEF_OF_SAFETY)->post('/centre/safety/papers', [...$paper, 'kind' => 'dispensing'])->assertSessionHasErrors('kind');
    $this->post('/centre/safety/papers', $paper)->assertSessionHas('message.kind', 'done');
    $this->post('/centre/safety/papers', ['person' => '', 'kind' => 'other', 'title' => 'Lift check', 'number' => 'L-1', 'ends' => '2026-12-31'])->assertSessionHas('message.kind', 'done');
    $lines = ($this->props)($this->get('/centre/safety'))['lead'];
    expect(array_column($lines['papers'], 'state'))->toBe(['ended', 'soon'])->and($lines['numbers']['papers'])->toBe(2);

    $sent = fn (): int => ($this->inside)(fn (): int => CentreMessage::query()->where('template', 'paper_ends')->count());
    $this->artisan('safety:watch');
    $this->artisan('safety:watch');
    $first = $sent();
    expect($first)->toBeGreaterThan(0);
    $this->travel(14)->days();
    $this->artisan('safety:watch');
    expect($sent())->toBe($first * 2);
    ($this->go)(CHIEF_OF_SAFETY)->post('/centre/safety/papers', [...$paper, 'ends' => '2028-01-25'])->assertSessionHas('message.kind', 'done');
    expect(array_column(($this->props)($this->get('/centre/safety'))['lead']['papers'], 'state'))->toBe(['ended', 'good']);
});

describe('calling back', function (): void {
    beforeEach(function (): void {
        $this->artisan('demo:shop', ['phone' => MAKER, 'name' => 'Ubuntu Medical'])->assertSuccessful();
        $this->vendor = VendorMember::query()->where('account_id', Account::forPhone(Phone::from(MAKER))->id)->sole()->vendor;
        $this->gloves = $this->vendor->products()->where('name', 'ilike', '%syringe%')->sole();
        $this->bought = function (Centre $c, ?string $batch, int $amount = 2, string $stage = 'received'): Order {
            $request = ($this->inside)(fn (): string => BuyRequest::create(['asked_by' => StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner())->id, 'why' => '', 'delivery' => ['address' => 'x', 'person' => 'x', 'phone' => 'x', 'note' => ''], 'lines' => []])->id, $c);
            $o = Order::create(['for_centre_id' => $c->id, 'vendor_id' => $this->vendor->id, 'request_id' => $request, 'centre_name' => $c->name, 'delivery' => ['address' => 'x', 'person' => 'x', 'phone' => 'x', 'note' => ''], 'total_cents' => 1, 'pay_way' => 'later', 'return_days' => 14, 'pay_days' => 30, 'store_days' => 2, 'answer_by' => now(), 'stage' => $stage, 'sent_at' => $stage === 'accepted' ? null : now()]);
            OrderLine::create(['order_id' => $o->id, 'product_id' => $this->gloves->id, 'name' => 'Syringe', 'unit' => 'box', 'price_cents' => 1, 'amount' => $amount, 'sterile' => true, 'warranty' => 0, 'batch' => $batch]);

            return $o;
        };
        $this->sells = fn () => at($this, MAKER)->withSession(['vendor_id' => $this->vendor->id]);
        $this->call = fn (array $change = []) => ($this->sells)()->post('/vendor/recalls', ['product' => $this->gloves->id, 'all' => false, 'batch' => 'lot 7', 'why' => 'The needle can break off.', 'todo' => 'Do not use them. Put them aside.', ...$change]);
        $this->others = array_map(fn (int $i): Centre => openCentre("Other {$i}", '082333333'.$i), [1, 2, 3]);
    });

    it('tells every buyer of the batch, also those who may have it, and nobody else', function (): void {
        ($this->bought)($this->centre, 'LOT-7', 3);
        ($this->bought)($this->others[0], null);
        ($this->bought)($this->others[1], 'LOT-8');
        ($this->call)(['batch' => ''])->assertSessionHasErrors('batch');
        ($this->call)()->assertSessionHas('message.title', '2 centres are told');
        ($this->call)()->assertSessionHas('message.kind', 'stopped');
        $places = NoticeCentre::query()->get()->keyBy('for_centre_id');
        expect($places)->toHaveCount(2)->and($places[$this->centre->id])->bought->toBe(3)->certain->toBeTrue()->and($places[$this->others[0]->id]->certain)->toBeFalse()
            ->and(($this->inside)(fn (): int => CentreMessage::query()->where('template', 'safety_notice')->count()))->toBe(1);

        // Another centre cannot open it.
        at($this, '0823333332', $this->others[1])->withSession(['centre_is_new' => true])->get('/centre/safety/notices/'.SafetyNotice::query()->sole()->id)->assertNotFound();
        // The batch cannot be sent any more.
        $late = ($this->bought)($this->others[2], null, 1, 'accepted');
        ($this->sells)()->post("/vendor/orders/{$late->id}/send", ['batches' => [$late->lines()->sole()->id => 'LOT 7']])->assertSessionHas('message.kind', 'stopped');
        $this->post("/vendor/orders/{$late->id}/send", ['batches' => [$late->lines()->sole()->id => 'LOT 9']])->assertSessionHas('message.kind', 'done');
    });

    it('shows the care team who got the batch, and never the vendor', function (): void {
        ($this->bought)($this->centre, 'LOT-7');
        ($this->inside)(function (): void {
            $by = StaffMember::query()->oldest()->firstOrFail()->id;
            $treat = fn (string $batch, ?string $undoes = null): Treatment => Treatment::create(['patient_id' => $this->sipho, 'what' => 'Injection', 'items' => $undoes === null ? [['name' => 'Syringe', 'count' => 1, 'batch' => $batch]] : [], 'undoes_id' => $undoes, 'done_by' => $by, 'key' => (string) Str::uuid()]);
            $treat('lot7');
            $treat('LOT-8');
            $wrong = $treat('LOT-7');
            $treat('', $wrong->id);
        });
        ($this->call)();
        $id = SafetyNotice::query()->sole()->id;
        $page = ($this->props)(($this->go)(PORTER)->get("/centre/safety/notices/{$id}"))['notice'];
        expect($page['patients'])->toHaveCount(1)->and($page['patients'][0]['name'])->toBe('Sipho Khumalo');
        expect(($this->props)(($this->go)(DESK_LADY)->get("/centre/safety/notices/{$id}"))['notice']['patients'])->toBeNull();
        $this->post("/centre/safety/notices/{$id}", ['found' => 1])->assertForbidden();
        ($this->go)(PORTER)->post("/centre/safety/notices/{$id}", [])->assertSessionHas('message.kind', 'stopped');
        $this->post("/centre/safety/notices/{$id}", ['found' => 1])->assertSessionHas('message.kind', 'done');
        $this->post("/centre/safety/notices/{$id}", ['found' => 2])->assertSessionHas('message.kind', 'stopped');
        $vendor = json_encode(($this->props)(($this->sells)()->get('/vendor/recalls')));
        expect($vendor)->toContain('"done":1')->toContain('"found":1')->not->toContain('Sipho')->not->toContain($this->centre->name);
    });

    it('takes a product out of the store when all of it is called back', function (): void {
        ($this->bought)($this->centre, 'LOT-1');
        ($this->call)(['all' => true, 'batch' => null])->assertSessionHas('message.title', '1 centre is told');
        expect(Product::query()->findOrFail($this->gloves->id)->off)->toBeTrue();
    });

    it('lets HQ call back a product when the vendor does not', function (): void {
        hqMember('hq-compliance-and-privacy', WATCHDOG);
        ($this->bought)($this->centre, 'LOT-1');
        $call = ['product' => $this->gloves->id, 'whole' => false, 'batch' => 'lot 1', 'words' => 'The authority warns about this batch.', 'todo' => 'Do not use it and put it aside.'];
        at($this, WATCHDOG)->post('/hq/safety/recall', [...$call, 'batch' => null])->assertSessionHasErrors('batch');
        $this->post('/hq/safety/recall', $call)->assertSessionHas('message.title', '1 centre is told');
        $this->post('/hq/safety/recall', $call)->assertSessionHas('message.kind', 'stopped');
        expect(SafetyNotice::query()->sole()->sender)->toBe('Black and White Medicals');
        ($this->go)(PORTER)->post('/hq/safety/recall', $call)->assertNotFound();
    });
});

it('lets HQ tell centres of a breach at once', function (): void {
    hqMember('hq-compliance-and-privacy', WATCHDOG);
    $two = openCentre('Moonlight', '0824444444');
    $breach = ['kind' => 'privacy', 'title' => 'A list was sent to a wrong address', 'words' => 'On 4 January a list with names of centres was sent out.', 'todo' => 'Open an incident and follow the steps.', 'all' => false, 'centres' => []];
    at($this, WATCHDOG)->post('/hq/safety', $breach)->assertSessionHasErrors('centres');
    $this->post('/hq/safety', [...$breach, 'centres' => [$two->id]])->assertSessionHas('message.title', '1 centre is told');
    $this->post('/hq/safety', [...$breach, 'all' => true])->assertSessionHas('message.title', '2 centres are told');
    expect(($this->props)(at($this, WATCHDOG)->get('/hq/safety'))['notices'][0]['silent'])->toHaveCount(2)
        ->and(($this->props)(($this->go)(CHIEF_OF_SAFETY)->get('/centre/safety')))->safety->toBe(1);
});

it('finds centres on the server and tells no name without a search', function (): void {
    hqMember('hq-compliance-and-privacy', WATCHDOG);
    $page = fn (string $find): array => ($this->props)(at($this, WATCHDOG)->get('/hq/safety?find='.$find));
    expect($page('')['centres'])->toBe([])->and($page('')['count'])->toBe(1)
        ->and($page(urlencode(mb_substr($this->centre->name, 0, 4)))['centres'])->toHaveCount(1)->and($page('%25')['centres'])->toBe([]);
});

it('works in the care app', function (): void {
    ($this->go)(PORTER)->get('/centre');
    $t = Account::forPhone(Phone::from(PORTER))->createToken('phone');
    $t->accessToken->forceFill(['second_step_at' => now()])->save();
    $api = function () use ($t) {
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();

        return $this->withToken($t->plainTextToken);
    };
    $base = "/api/v1/centres/{$this->centre->id}/safety";
    $api()->postJson("{$base}/report", [...HAPPENED, 'words' => ''])->assertUnprocessable();
    $api()->postJson("{$base}/report", HAPPENED)->assertCreated()->assertJsonPath('number', 1);
    $api()->getJson($base)->assertOk()->assertJsonPath('mine.0.number', 1)->assertJsonPath('notices', []);
});
