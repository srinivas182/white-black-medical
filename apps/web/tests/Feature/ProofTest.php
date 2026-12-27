<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Claims\Claim;
use App\Claims\ClaimAnswers;
use App\Claims\LastDays;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\OwnPart\OwnPartReport;
use App\Proof\ClaimAppeal;
use App\Proof\ClaimAsk;
use App\Proof\ClaimDoor;
use App\Proof\ClaimLook;
use App\Proof\ClaimProof;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const PF_OWNER = '0821688001';
const PF_CLERK = '0821688002';
const PF_MOTHER = '0821688003';
const PF_DESK = '0821688004';
const PF_NURSE = '0821688005';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-08 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => PF_OWNER, '--claims' => PF_CLERK, '--link' => true, '--answers' => true, '--money' => PF_MOTHER, '--proof' => true])->assertSuccessful();
    $this->centre = Centre::query()->sole();
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $this->owner = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner());
        app(Team::class)->invite(Phone::from(PF_DESK), 'Eve', ['receptionist'], $this->owner);
        app(Team::class)->invite(Phone::from(PF_NURSE), 'Dora', ['nurse'], $this->owner);
        StaffMember::query()->update(['status' => 'active']);
        // The one of the family: a report is asked for.
        $this->ask = ClaimAsk::query()->where('state', 'open')->sole();
        $this->claim = $this->ask->claim_id;
        $this->bill = Claim::query()->findOrFail($this->claim)->bill_id;
        $this->report = ClaimProof::query()->where(['ask_id' => $this->ask->id, 'kind' => 'report'])->sole()->id;
        $this->link = CareLink::query()->where('patient_id', Claim::query()->findOrFail($this->claim)->patient_id)->sole()->id;
        $this->no = Claim::query()->with(['bill.payments', 'bill.creditNote'])->where('answer_kind', 'none')->get()->firstOrFail(fn (Claim $c): bool => $c->state === 'given' && $c->bill->open() > 0)->id;
    });
    $this->as = fn (string $who) => at($this, $who, $this->centre)->from('/centre/claims/proof');
    $this->page = fn (string $claim, string $who = PF_CLERK): array => ($this->as)($who)->get("/centre/claims/{$claim}/proof")->assertOk()->viewData('page')['props']['page'];
    $this->release = fn (array $more = [], string $who = PF_OWNER) => ($this->as)($who)->post("/centre/claims/papers/{$this->report}/release", ['words' => 'The cough was still there after four days, so I looked again.', 'minimum' => false, 'needed' => false, 'looked' => true, ...$more]);
    $this->agree = fn (bool $yes = true) => ($this->as)(PF_CLERK)->post("/centre/claims/asks/{$this->ask->id}/agree", ['yes' => $yes, 'way' => 'here', 'read' => true]);
    $this->door = function (string $claim = ''): array {
        ($this->as)(PF_CLERK)->post('/centre/claims/'.($claim ?: $this->claim).'/opening', ['name' => 'Sam Reader', 'company' => 'Demo Scheme Gold', 'days' => 7])->assertSessionHas('message.kind', 'done');

        return session('claim_door');
    };
    $this->outside = function (string $link): void {
        auth()->forgetGuards();
        $this->flushSession();
        $this->get((string) parse_url($link, PHP_URL_PATH))->assertRedirect('/scheme');
    };
    $this->shown = fn (): ?array => $this->get('/scheme')->assertOk()->viewData('page')['props']['open'];
});

it('lets nothing leave before the person who treated and the patient have said yes', function (): void {
    $give = fn () => ($this->as)(PF_CLERK)->post("/centre/claims/asks/{$this->ask->id}/give", ['way' => 'paper', 'on' => '2027-09-08']);
    $give()->assertSessionHas('message.text', 'The person who treated has not looked at every paper yet.');
    ($this->as)(PF_CLERK)->post("/centre/claims/{$this->claim}/opening", ['name' => 'Sam Reader', 'company' => 'X Y', 'days' => 7])->assertSessionHas('message.kind', 'stopped');
    ($this->agree)()->assertSessionHas('message.kind', 'stopped');
    // The desk does not release what is about health, and no other profession either.
    ($this->release)([], PF_CLERK)->assertForbidden();
    ($this->release)([], PF_NURSE)->assertSessionHas('message.kind', 'stopped');
    ($this->release)(['looked' => false])->assertSessionHasErrors('looked');
    ($this->release)(['words' => 'Short'])->assertSessionHas('message.kind', 'stopped');
    ($this->release)()->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn () => CentreMessage::query()->where('template', 'proof_read')->count()))->toBe(1);
    $give()->assertSessionHas('message.text', 'The patient has not said yes yet.');
    ($this->agree)(false);
    $give()->assertSessionHas('message.text', 'The patient said no. Papers about health stay here.');
    ($this->agree)()->assertSessionHas('message.kind', 'done');
    // Another text needs another yes.
    ($this->release)(['words' => 'The cough was still there after five days, so I looked again.']);
    $give()->assertSessionHas('message.kind', 'stopped');
    ($this->agree)();
    $give()->assertSessionHas('message.kind', 'done');
    expect(($this->page)($this->claim)['asks'][0])->toMatchArray(['state' => 'given', 'givenOn' => '2027-09-08', 'agreed' => 'yes']);
    ($this->release)()->assertSessionHas('message.kind', 'stopped');
});

it('does not let private words out without a second thought, and never offers a hidden result', function (): void {
    ($this->release)(['words' => 'The patient has HIV and that is why I looked again.'])->assertSessionHas('message.kind', 'stopped');
    ($this->release)(['words' => 'The patient has HIV and that is why I looked again.', 'needed' => true])->assertSessionHas('message.kind', 'done');
    expect(json_encode(($this->page)($this->claim)))->not->toContain('HIV')->and(($this->in)(fn (): string => (string) DB::table('claim_papers')->where('id', $this->report)->value('body')))->not->toContain('HIV');
    // The own note helps only the person who treated.
    expect(($this->page)($this->claim)['note'])->toBeNull();
});

it('opens for one person with link and code, only these papers, and writes each look down', function (): void {
    ($this->release)();
    ($this->agree)();
    $made = ($this->door)();
    ($this->outside)($made['link']);
    expect(($this->shown)())->toBeNull();
    $this->post('/scheme/open', ['code' => 'AAAAA-AAAAA'])->assertSessionHas('message.kind', 'stopped');
    $this->post('/scheme/open', ['code' => strtolower($made['code'])])->assertRedirect('/scheme');
    $open = ($this->shown)();
    expect($open['who']['name'])->toBe('Sam Reader')->and(array_column($open['papers'], 'kind'))->toEqualCanonicalizing(['claim', 'report'])->and($open['claim']['patient'])->toBe('Thabiso Khoza');
    $path = "/scheme/papers/{$this->report}";
    $this->get($path)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Robots-Tag', 'noindex')->assertSee('four days');
    // A paper of another claim, and the pages of the centre: nothing.
    $foreign = ($this->in)(fn (): string => ClaimProof::query()->where('ask_id', '<>', $this->ask->id)->firstOrFail()->id);
    $this->get("/scheme/papers/{$foreign}")->assertNotFound();
    $this->get('/scheme/letter')->assertNotFound();
    $this->get("/centre/claims/{$this->claim}/proof")->assertRedirect();
    expect(($this->in)(fn (): array => ClaimLook::query()->whereIn('door_id', ClaimDoor::query()->where('claim_id', $this->claim)->select('id'))->orderBy('id')->pluck('what')->all()))->toBe(['wrong', 'opened', 'report']);
    // The patient sees who looked.
    $bill = at($this, PF_MOTHER)->get("/me/money/{$this->link}/{$this->bill}")->viewData('page')['props']['page']['bill'];
    expect($bill['proof']['doors'][0])->toMatchArray(['who' => 'Sam Reader', 'live' => true])->and($bill['proof']['doors'][0]['looks'])->toHaveCount(3);
});

it('closes at once: by the centre, by the patient, by time, by wrong codes and by the switch', function (string $how): void {
    ($this->release)();
    ($this->agree)();
    $made = ($this->door)();
    $id = ($this->in)(fn (): string => ClaimDoor::query()->where('claim_id', $this->claim)->sole()->id);
    ($this->outside)($made['link']);
    $this->post('/scheme/open', ['code' => $made['code']]);
    expect(($this->shown)())->not->toBeNull();
    $session = session()->all();

    match ($how) {
        'centre' => ($this->as)(PF_CLERK)->post("/centre/claims/openings/{$id}/stop")->assertSessionHas('message.kind', 'done'),
        'patient' => at($this, PF_MOTHER)->from('/me')->post("/me/money/{$this->link}/{$this->bill}/papers", ['ask' => $this->ask->id, 'yes' => false])->assertSessionHas('message.kind', 'done'),
        'half an hour' => $this->travel(31)->minutes(), 'days' => $this->travel(8)->days(),
        'codes' => array_map(fn (int $i) => $this->post('/scheme/open', ['code' => "WRONG{$i}"]), range(1, 5)),
        default => Update::query()->where('key', 'proof-pack')->delete(),
    };
    auth()->forgetGuards();
    app()->forgetScopedInstances();
    $this->flushSession();
    $this->withSession(['scheme' => $session['scheme']]);
    expect(($this->shown)())->toBeNull();
    $this->get("/scheme/papers/{$this->report}")->assertRedirect('/scheme');
    $this->withSession(['scheme' => $session['scheme']])->post('/scheme/ask', ['words' => 'Hello there', 'key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'stopped');

    if ($how !== 'half an hour') {
        $this->withSession(['scheme_at' => $session['scheme_at']])->post('/scheme/open', ['code' => $made['code']])->assertSessionHas('message.kind', 'stopped');
    }
})->with(['centre', 'patient', 'half an hour', 'days', 'codes', 'switch']);

it('brings a question of the medical aid to the desk, and the answer back', function (): void {
    ($this->release)();
    ($this->agree)();
    $made = ($this->door)();
    ($this->outside)($made['link']);
    $this->post('/scheme/open', ['code' => $made['code']]);
    $key = (string) str()->uuid();
    $this->post('/scheme/ask', ['words' => 'Was it the same doctor?', 'key' => $key])->assertSessionHas('message.kind', 'done');
    $this->post('/scheme/ask', ['words' => 'Was it the same doctor?', 'key' => $key]);
    $session = session()->all();
    $door = ($this->page)($this->claim)['doors'][0];
    expect($door['questions'])->toHaveCount(1);
    ($this->as)(PF_DESK)->post("/centre/claims/askings/{$door['questions'][0]['id']}", ['words' => 'Yes'])->assertForbidden();
    ($this->as)(PF_CLERK)->post("/centre/claims/askings/{$door['questions'][0]['id']}", ['words' => 'Yes, the same.'])->assertSessionHas('message.kind', 'done');
    ($this->as)(PF_CLERK)->post("/centre/claims/askings/{$door['questions'][0]['id']}", ['words' => 'No.'])->assertSessionHas('message.kind', 'stopped');
    auth()->forgetGuards();
    $this->withSession(['scheme' => $session['scheme']]);
    expect(($this->shown)()['questions'][0]['answer'])->toBe('Yes, the same.');
});

it('starts the days for their answer again when they asked in an answer', function (): void {
    ($this->in)(fn () => app(ClaimAnswers::class)->byHand($this->claim, ['number' => '', 'day' => '2027-09-08', 'reference' => '', 'needs' => true, 'words' => 'Send a report', 'lines' => [['cents' => 0, 'code' => '', 'words' => '']]], (string) str()->uuid(), $this->centre, $this->owner));
    ($this->as)(PF_CLERK)->post("/centre/claims/asks/{$this->ask->id}/drop")->assertSessionHas('message.kind', 'done');
    ($this->as)(PF_CLERK)->post("/centre/claims/{$this->claim}/proof", ['day' => '2027-09-08', 'until' => '2027-09-20', 'words' => 'Send a report', 'kinds' => ['bill']])->assertSessionHas('message.kind', 'done');
    ($this->as)(PF_CLERK)->post("/centre/claims/{$this->claim}/proof", ['day' => '2027-09-08', 'until' => '2027-09-20', 'words' => 'Again', 'kinds' => ['bill']])->assertSessionHas('message.kind', 'stopped');
    $id = ($this->in)(fn (): string => ClaimAsk::query()->where(['claim_id' => $this->claim, 'state' => 'open'])->sole()->id);
    // Only a bill: no yes is needed.
    ($this->as)(PF_CLERK)->post("/centre/claims/asks/{$id}/give", ['way' => 'site', 'on' => '2027-09-08'])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn () => Claim::query()->findOrFail($this->claim)->answer_kind))->toBeNull();
});

it('writes only sentences that the claim proves, and a person signs what was read', function (): void {
    $page = ($this->page)($this->no);
    $words = array_column($page['sentences'], 'words', 'key');
    expect($page['step'])->toBe(1)->and($words['late'])->toContain('41 days')->toContain('Regulation 6')->and($words['codes'])->toContain('confirmed the codes on')->and($words['yes'])->toBeNull()->and($words['minimum'])->toBeNull()->and($words['report'])->toBeNull();
    $write = fn (array $keys, string $own = '') => ($this->as)(PF_CLERK)->post("/centre/claims/{$this->no}/appeal", ['keys' => $keys, 'own' => $own]);
    // Not proven, so it does not count.
    $write(['yes', 'minimum'])->assertSessionHas('message.kind', 'stopped');
    $write([], 'She has HIV')->assertSessionHas('message.kind', 'stopped');
    $write(['late', 'yes'])->assertRedirect();
    $letter = ($this->in)(fn (): ClaimAppeal => ClaimAppeal::query()->where('state', 'draft')->sole());
    $props = ($this->as)(PF_CLERK)->get("/centre/claims/appeals/{$letter->id}")->assertOk()->viewData('page')['props'];
    expect(array_column($props['letter']['parts'], 'key'))->toBe(['late']);
    $write(['late', 'codes'], 'Please look at the date.');
    ($this->as)(PF_CLERK)->post("/centre/claims/appeals/{$letter->id}/sign", ['seen' => $props['letter']['seen'], 'looked' => true])->assertSessionHas('message.text', 'Somebody has changed the letter. Read it again.');
    $seen = ($this->as)(PF_CLERK)->get("/centre/claims/appeals/{$letter->id}")->viewData('page')['props']['letter']['seen'];
    ($this->as)(PF_CLERK)->post("/centre/claims/appeals/{$letter->id}/sent", ['way' => 'paper', 'on' => '2027-09-08'])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(PF_CLERK)->post("/centre/claims/appeals/{$letter->id}/sign", ['seen' => $seen, 'looked' => true])->assertSessionHas('message.kind', 'done');
    ($this->as)(PF_CLERK)->post("/centre/claims/appeals/{$letter->id}/sent", ['way' => 'paper', 'on' => '2027-09-08'])->assertSessionHas('message.kind', 'done');
    // While it is on its way, nobody asks the patient, and the medical aid has its days again.
    $row = ($this->in)(fn (): array => array_values(array_filter(app(LastDays::class)->rows($this->centre), fn (array $r): bool => $r['claimId'] === $this->no))[0]);
    expect([$row['kind'], $row['day']])->toBe(['wait', '2027-10-08'])->and(($this->in)(fn (): array => array_column(app(OwnPartReport::class)->page($this->centre)['rest'], 'id')))->not->toContain(($this->in)(fn (): string => Claim::query()->findOrFail($this->no)->bill_id));
});

it('counts money only when somebody has seen it, and goes to the council after a no', function (): void {
    $open = ($this->in)(fn (): int => Claim::query()->with(['bill.payments', 'bill.creditNote'])->findOrFail($this->no)->bill->open());
    $send = function (): string {
        ($this->as)(PF_CLERK)->post("/centre/claims/{$this->no}/appeal", ['keys' => ['late'], 'own' => 'Please.']);
        $id = ($this->in)(fn (): string => ClaimAppeal::query()->where('state', 'draft')->sole()->id);
        $seen = ($this->as)(PF_CLERK)->get("/centre/claims/appeals/{$id}")->viewData('page')['props']['letter']['seen'];
        ($this->as)(PF_CLERK)->post("/centre/claims/appeals/{$id}/sign", ['seen' => $seen, 'looked' => true])->assertSessionHas('message.kind', 'done');
        ($this->as)(PF_CLERK)->post("/centre/claims/appeals/{$id}/sent", ['way' => 'paper', 'on' => '2027-09-08'])->assertSessionHas('message.kind', 'done');

        return $id;
    };
    $before = ($this->as)(PF_CLERK)->get('/centre/claims/proof')->viewData('page')['props']['page']['numbers'];
    $id = $send();
    $result = fn (string $id, array $more) => ($this->as)(PF_CLERK)->post("/centre/claims/appeals/{$id}/result", ['on' => '2027-09-08', 'words' => 'We pay a part', ...$more]);
    $result($id, ['silent' => true])->assertSessionHas('message.kind', 'stopped');
    $result($id, ['amount' => (string) ($open / 100 + 1)])->assertSessionHas('message.kind', 'stopped');
    $result($id, ['amount' => '100'])->assertSessionHas('message.kind', 'done');
    $after = ($this->as)(PF_CLERK)->get('/centre/claims/proof')->viewData('page')['props']['page']['numbers'];
    expect($after['wonCents'] - $before['wonCents'])->toBe(10000)->and($after['bankCents'])->toBe($before['bankCents'])->and(($this->in)(fn (): int => Claim::query()->with(['bill.payments', 'bill.creditNote'])->findOrFail($this->no)->bill->open()))->toBe($open);
    $answer = ($this->in)(fn (): string => (string) Claim::query()->findOrFail($this->no)->answer_id);
    expect(($this->page)($this->no)['step'])->toBeNull();
    ($this->as)(PF_CLERK)->post("/centre/claims/{$this->no}/answer/book", ['answer' => $answer, 'amount' => '100', 'seen' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->as)(PF_CLERK)->get('/centre/claims/proof')->viewData('page')['props']['page']['numbers']['bankCents'] - $before['bankCents'])->toBe(10000)->and(($this->page)($this->no)['step'])->toBe(2);
    $second = $send();
    $body = ($this->in)(fn (): array => ClaimAppeal::query()->findOrFail($second)->body);
    expect($body['to'])->toBe('Council for Medical Schemes')->and($body['parts'][0]['words'])->toContain('It paid only a part');
    $this->travel(31)->days();
    ($this->in)(fn () => StaffMember::query()->update(['status' => 'active']));
    ($this->as)(PF_CLERK)->post("/centre/claims/appeals/{$second}/result", ['on' => '2027-10-09', 'silent' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->page)($this->no)['step'])->toBeNull();
});

it('lets the patient read first and decide, in the app too', function (): void {
    $path = "/api/v1/me/money/{$this->link}/{$this->bill}";
    $token = Account::forPhone(Phone::from(PF_MOTHER))->createToken('phone');
    $token->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();
    $api = function () use ($token) {
        auth()->forgetGuards();

        return $this->withToken($token->plainTextToken);
    };
    // Nothing to read while it is being written.
    expect($api()->getJson($path)->assertOk()->json('page.bill.proof'))->toBeNull();
    ($this->release)();
    expect(array_column($api()->getJson('/api/v1/me/money')->json('mine.rows'), 'decide', 'id')[$this->bill])->toBeTrue();
    $proof = $api()->getJson($path)->json('page.bill.proof');
    expect($proof['asks'][0]['agreed'])->toBeNull()->and(collect($proof['asks'][0]['papers'])->firstWhere('kind', 'report')['body']['words'])->toContain('four days');
    expect($api()->postJson("{$path}/papers", ['ask' => $this->ask->id, 'yes' => true])->assertOk()->json('page.bill.proof.asks.0.agreed'))->toBe('yes');
    // Of another bill: not found.
    $other = ($this->in)(fn (): string => ClaimAsk::query()->where('claim_id', '<>', $this->claim)->firstOrFail()->id);
    $api()->postJson("{$path}/papers", ['ask' => $other, 'yes' => true])->assertNotFound();
});

it('shows each person only what is theirs', function (): void {
    ($this->as)(PF_DESK)->get('/centre/claims/proof')->assertForbidden();
    ($this->as)(PF_NURSE)->get("/centre/claims/{$this->claim}/proof")->assertForbidden();
    expect(($this->as)(PF_NURSE)->get('/centre/claims/proof')->assertOk()->viewData('page')['props']['page'])->toMatchArray(['work' => false, 'asks' => [], 'letters' => [], 'doors' => []]);
    $board = ($this->as)(PF_CLERK)->get('/centre/claims/proof')->viewData('page')['props']['page'];
    expect($board['numbers']['open'])->toBe(1)->and($board['numbers']['questions'])->toBe(1)->and(array_sum($board['weeks']['inTime']) + array_sum($board['weeks']['late']))->toBeLessThanOrEqual($board['numbers']['given'])->and($board['asks'][0]['step'])->toBe('doctor');
});

it('keeps no code and no link, and nobody changes a look', function (): void {
    $row = json_encode(($this->in)(fn () => [DB::table('claim_doors')->get(), DB::table('claim_questions')->get(), DB::table('claim_appeals')->get()]));
    expect($row)->not->toContain('Lindiwe')->not->toContain('same day')->and(json_encode(DB::table('claim_door_links')->get()))->not->toContain('Lindiwe')->and(DB::table('claim_looks')->count())->toBe(0);
    ($this->in)(fn () => DB::table('claim_looks')->update(['what' => 'none']));
})->throws(QueryException::class, 'permission denied');

it('is not there without the switch, and claims go on as before', function (): void {
    Update::query()->where('key', 'proof-pack')->delete();
    app()->forgetScopedInstances();
    ($this->as)(PF_CLERK)->get('/centre/claims/proof')->assertNotFound();
    ($this->as)(PF_CLERK)->get("/centre/claims/{$this->claim}/proof")->assertNotFound();
    ($this->as)(PF_CLERK)->get('/centre/claims')->assertOk();
    expect(($this->as)(PF_CLERK)->get("/centre/claims/{$this->claim}")->assertOk()->viewData('page')['props']['claim']['proof'])->toBeFalse();
    expect(at($this, PF_MOTHER)->get("/me/money/{$this->link}/{$this->bill}")->viewData('page')['props']['page']['bill']['proof'])->toBeNull();
});
