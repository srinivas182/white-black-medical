<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Demo\DemoTrips;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\HqMessage;
use App\Patients\Patient;
use App\Privacy\MyData;
use App\Tenancy\CentreContext;
use App\Trips\CardLook;
use App\Trips\Cards;
use App\Trips\EmergencyCard;
use App\Trips\Trip;
use App\Trips\TripLine;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const TR_OWNER = '0821666001';
const TR_CREW = '0821666002';
const TR_PATIENT = '0821666003';
const TR_NURSE = '0821666004';
const TR_DESK = '0821666005';
const TR_STRANGER = '0821666006';

function trId(): string
{
    return (string) str()->uuid();
}

beforeEach(function (): void {
    // A Monday morning.
    $this->travelTo(new DateTimeImmutable('2027-09-06 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => TR_OWNER, '--trips' => TR_CREW, '--card' => TR_PATIENT])->assertSuccessful();
    $this->centre = Centre::query()->sole();
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner());
        app(Team::class)->invite(Phone::from(TR_NURSE), 'Dora', ['nurse'], $owner);
        app(Team::class)->invite(Phone::from(TR_DESK), 'Eve', ['receptionist'], $owner);
        $this->coming = Trip::query()->where('state', 'on')->sole();
    });
    $this->as = fn (string $who = TR_CREW) => at($this, $who, $this->centre)->from('/centre/trips');
    $this->line = fn (string $kind, array $body, string $at = 'now', ?string $key = null): array => ['key' => $key ?? trId(), 'kind' => $kind, 'body' => $body, 'at' => now()->modify($at)->format(DATE_ATOM)];
    $this->tap = fn (string $tap, string $at = 'now', string $words = ''): array => ($this->line)('tap', ['tap' => $tap, 'words' => $words], $at);
    $this->send = fn (string $key, array $lines, string $who = TR_CREW, string $started = 'now') => ($this->as)($who)->post('/centre/trips', ['key' => $key, 'started' => now()->modify($started)->format(DATE_ATOM), 'lines' => $lines]);
    $this->trip = fn (string $key): Trip => ($this->in)(fn (): Trip => Trip::query()->with('lines')->where('key', $key)->sole());
    $this->page = fn (string $id, string $who = TR_CREW): array => ($this->as)($who)->get("/centre/trips/{$id}")->assertOk()->viewData('page')['props']['trip'];
    $this->open = fn (string $id, string $code = DemoTrips::CODE, string $who = TR_CREW, string $reason = 'silent') => ($this->as)($who)->post("/centre/trips/{$id}/card", ['code' => $code, 'reason' => $reason]);
    $this->mine = fn (string $who = TR_PATIENT): array => at($this, $who)->get('/me/emergency')->assertOk()->viewData('page')['props']['mine']['people'];
    $this->guest = function (): self {
        app()->forgetScopedInstances();
        auth()->guard('web')->logout();
        $this->flushSession();

        return $this;
    };
});

it('writes each tap once, with the time of the tap, for a person without a name', function (): void {
    $key = trId();
    $lines = [($this->tap)('there', '-20 minutes'), ($this->tap)('oxygen', '-12 minutes'), ($this->line)('values', ['values' => ['systolic' => '110', 'diastolic' => '70', 'awake' => 'voice', 'weight' => '70']], '-10 minutes')];
    ($this->send)($key, $lines, started: '-25 minutes')->assertRedirect();
    // The same on a bad line, and one more.
    ($this->send)($key, [...$lines, ($this->line)('who', ['name' => '', 'age' => '40', 'sex' => 'male'], '-5 minutes')], started: '-25 minutes');
    $trip = ($this->trip)($key);
    $page = ($this->page)($trip->id);
    expect($page['lines'])->toHaveCount(3)->and($page['name'])->toBe('Unknown man or boy')->and($page['lines'][1]['clock'])->toBe('08:48')
        ->and((array) $page['lines'][2]['body'])->toBe(['values' => ['systolic' => 110, 'diastolic' => 70, 'awake' => 'voice']]);
    // What was seen and done is locked, the times are not.
    expect(($this->in)(fn () => DB::table('trip_lines')->where('trip_id', $trip->id)->pluck('body')->implode(' ')))->not->toContain('oxygen');
    ($this->in)(fn () => expect(TripLine::query()->where('trip_id', $trip->id)->pluck('mark')->filter()->all())->toBe(['there']));
    // Nobody can change a line.
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => TripLine::query()->update(['late' => true]))))->toThrow(QueryException::class);
});

it('takes a clock that is wrong, and refuses what is too old', function (): void {
    ($this->send)($key = trId(), [($this->tap)('there', '+3 hours')], started: '+3 hours');
    $trip = ($this->trip)($key);
    expect($trip->started_at->isFuture())->toBeFalse()->and($trip->lines[0]->at->isFuture())->toBeFalse();
    ($this->send)(trId(), [($this->tap)('there', '-5 days')], started: '-5 days')->assertSessionHas('message.kind', 'stopped');
});

it('asks which medicine, and finds typing mistakes', function (): void {
    $key = trId();
    ($this->send)($key, [($this->tap)('medicine')])->assertSessionHasErrors('words');
    ($this->send)($key, [($this->line)('values', ['values' => ['systolic' => '900', 'diastolic' => '70']])])->assertSessionHasErrors('values');
    ($this->send)($key, [($this->line)('values', ['values' => []])])->assertSessionHasErrors('values');
    ($this->send)($key, [($this->tap)('pray')])->assertSessionHasErrors('tap');
    ($this->as)()->post('/centre/trips', ['key' => $key, 'started' => now()->toIso8601String(), 'lines' => [['key' => trId(), 'kind' => 'delete', 'at' => now()->toIso8601String(), 'body' => []]]])->assertStatus(422);
    expect(($this->in)(fn () => Trip::query()->where('key', $key)->exists()))->toBeFalse();
    ($this->send)($key, [($this->tap)('medicine', words: 'Made-up tablet, 1, under the tongue')])->assertRedirect();
});

it('takes a tap back with another line', function (): void {
    ($this->send)($key = trId(), [$wrong = ($this->tap)('shock')]);
    ($this->send)($key, [($this->line)('undo', ['key' => $wrong['key']])]);
    $page = ($this->page)(($this->trip)($key)->id);
    expect($page['lines'][0]['gone'])->toBeTrue()->and($page['lines'])->toHaveCount(1);
    ($this->send)($key, [($this->line)('undo', ['key' => trId()])])->assertSessionHas('message.text', 'There is nothing to take back.');
});

it('keeps the desk and other crews out', function (): void {
    ($this->as)(TR_DESK)->get('/centre/trips')->assertForbidden();
    ($this->send)(trId(), [], TR_DESK)->assertForbidden();
    // The trip of a colleague can be read, not written.
    ($this->send)($this->coming->key, [($this->tap)('shock')])->assertSessionHas('message.text', 'This trip belongs to a colleague.');
    ($this->as)()->post("/centre/trips/{$this->coming->id}/code")->assertSessionHas('message.kind', 'stopped');
    ($this->open)($this->coming->id)->assertSessionHas('message.kind', 'stopped');
});

it('hands over once inside the centre, to somebody who has read everything', function (): void {
    $board = ($this->as)(TR_NURSE)->get('/centre/trips')->assertOk()->viewData('page')['props']['board'];
    expect($board['open'][0])->toMatchArray(['name' => 'Unknown man or boy', 'toUs' => true])->and($board['numbers'])->toMatchArray(['on' => 1, 'coming' => 1]);
    $page = ($this->page)($this->coming->id, TR_NURSE);
    expect($page['mayTake'])->toBeTrue()->and($page['card'])->toBeNull();
    $take = fn (int $read) => ($this->as)(TR_NURSE)->post("/centre/trips/{$this->coming->id}/take", ['read' => $read]);
    // Something new came while the nurse was reading.
    $take($page['read'] - 1)->assertSessionHas('message.text', 'The crew has written something new. Read it first, and then take over.');
    $take($page['read'])->assertSessionHas('message.title', 'You have taken over');
    $take($page['read'])->assertSessionHas('message.kind', 'stopped');
    $page = ($this->page)($this->coming->id, TR_NURSE);
    expect($page['state'])->toBe('handed')->and($page['taken'])->toMatchArray(['name' => 'Dora', 'job' => 'Nurse']);
});

it('does not let the crew take over from itself', function (): void {
    ($this->send)($key = trId(), [($this->line)('to', ['here' => true, 'minutes' => 5])]);
    $trip = ($this->trip)($key);
    expect(($this->page)($trip->id)['mayTake'])->toBeFalse();
    ($this->as)()->post("/centre/trips/{$trip->id}/take", ['read' => 99999999])->assertSessionHas('message.text', 'Somebody else has to take over, not the crew.');
    // A trip that goes somewhere else is not ours to take.
    ($this->send)($key, [($this->line)('to', ['here' => false, 'minutes' => null])]);
    ($this->as)(TR_NURSE)->post("/centre/trips/{$trip->id}/take", ['read' => 99999999])->assertNotFound();
});

it('hands over on the phone without internet, and marks what comes later', function (): void {
    $key = trId();
    ($this->send)($key, [($this->tap)('there', '-40 minutes'), ($this->line)('handed', ['name' => 'Sister Dlamini', 'job' => 'Nurse', 'place' => 'City Hospital'], '-10 minutes')], started: '-50 minutes');
    // From before the handover, but it arrives now. And one from after it.
    ($this->send)($key, [($this->tap)('shock', '-15 minutes')], started: '-50 minutes')->assertSessionMissing('message');
    ($this->send)($key, [($this->tap)('drip', '-5 minutes')], started: '-50 minutes')->assertSessionHas('message.kind', 'stopped');
    ($this->send)($key, [($this->line)('end', ['why' => 'stays'], '-20 minutes')], started: '-50 minutes')->assertSessionHas('message.text', 'The trip is closed already.');
    $page = ($this->page)(($this->trip)($key)->id, TR_NURSE);
    expect($page['taken'])->toMatchArray(['name' => 'Sister Dlamini', 'way' => 'On the phone of the crew', 'at' => '2027-09-06 08:50'])
        ->and(array_column($page['lines'], 'late'))->toBe([false, true]);
    expect(($this->as)()->get('/centre/trips')->viewData('page')['props']['board']['numbers']['late'])->toBe(1);
});

it('hands over to a hospital without an account, on one device, one time', function (): void {
    ($this->send)($key = trId(), [($this->tap)('oxygen'), ($this->line)('who', ['name' => 'Sam Botha', 'age' => '30', 'sex' => 'male'])]);
    $trip = ($this->trip)($key);
    $code = fn (): string => (string) parse_url(($this->as)()->post("/centre/trips/{$trip->id}/code")->getSession()->get('trip_code')['address'], PHP_URL_PATH);
    $old = $code();
    $path = $code();
    expect(json_encode(DB::table('trip_links')->get()))->not->toContain(basename($path));
    // A new code stops the old one.
    ($this->guest)()->get($old)->assertRedirect('/over');
    expect($this->get('/over')->viewData('page')['props']['step'])->toBe('none');
    ($this->guest)()->get($path)->assertRedirect('/over');
    $page = $this->get('/over')->assertHeader('X-Robots-Tag', 'noindex');
    // The code alone shows nothing about the patient.
    expect($page->viewData('page')['props'])->toMatchArray(['step' => 'who', 'trip' => null]);
    $this->post('/over/take', ['read' => 99999999])->assertSessionHas('message.kind', 'stopped');
    $this->post('/over/open', ['name' => '', 'job' => 'Nurse', 'place' => 'City Hospital'])->assertSessionHasErrors('name');
    $this->post('/over/open', ['name' => 'Sister Dlamini', 'job' => 'Nurse', 'place' => 'City Hospital'])->assertRedirect('/over');
    $read = $this->get('/over')->viewData('page')['props']['trip'];
    expect($read)->toMatchArray(['name' => 'Sam Botha', 'filed' => null, 'mayTake' => false, 'card' => null]);
    $mine = $this->app['session']->all();
    // Somebody else with the same code comes too late.
    ($this->guest)()->get($path);
    expect($this->get('/over')->viewData('page')['props']['step'])->toBe('none');
    ($this->guest)()->withSession($mine);
    $this->post('/over/take', ['read' => $read['read']])->assertSessionHas('message.kind', 'done');
    expect($this->get('/over')->viewData('page')['props']['trip']['taken']['name'])->toBe('Sister Dlamini');
    $this->post('/over/take', ['read' => $read['read']])->assertSessionHas('message.kind', 'stopped');
    $this->travel(31)->minutes();
    expect($this->get('/over')->viewData('page')['props']['trip'])->toBeNull();
});

it('has room for many hospitals behind one address', function (): void {
    ($this->guest)();

    foreach (range(1, 40) as $i) {
        $this->get('/over/'.str_repeat('a', 40))->assertRedirect('/over');
    }
});

it('opens a card with its number only, for one hour, and tells the patient', function (): void {
    ($this->send)($key = trId(), []);
    $id = ($this->trip)($key)->id;
    ($this->open)($id, reason: 'curious')->assertSessionHasErrors('reason');
    ($this->open)($id, '1000 2000 3001')->assertSessionHas('message.text', 'This number does not fit. Compare it with the card once more.');
    ($this->open)($id, '1000 2000 3000')->assertSessionHas('message.title', 'The card is open');
    $card = ($this->page)($id)['card'];
    expect($card)->toMatchArray(['name' => 'Naledi Khoza', 'allergies' => ['Penicillin, swollen face'], 'medicines' => ['Made-up tablet A, 1 in the morning']])->not->toHaveKey('paper')
        // The second medicine stands in the passport, but not on the card.
        ->and(json_encode($card))->not->toContain('tablet B');
    // Only for the person who opened it.
    expect(($this->page)($id, TR_NURSE)['card'])->toBeNull();
    $me = ($this->mine)()[0];
    expect($me['looks'])->toHaveCount(1)->and($me['looks'][0]['by'])->toStartWith('Themba Nkosi, ')->and($me['looks'][0]['reason'])->toBe('The person cannot answer');
    $sent = HqMessage::query()->where('template', 'card_opened')->sole();
    expect($sent->values)->toHaveKeys(['link'])->not->toHaveKey('centre');
    // Twice is one look.
    ($this->open)($id);
    expect(CardLook::query()->count())->toBe(1);
    $this->travel(61)->minutes();
    expect(($this->page)($id)['card'])->toBeNull();
    expect(fn () => DB::transaction(fn () => CardLook::query()->update(['reason' => 'asked'])))->toThrow(QueryException::class);
});

it('stops somebody who guesses numbers', function (): void {
    ($this->send)($key = trId(), []);
    $id = ($this->trip)($key)->id;

    foreach (range(1, 5) as $i) {
        ($this->open)($id, '00000000000'.$i);
    }

    ($this->open)($id)->assertSessionHas('message.text', 'Too many tries. Wait 10 minutes, and ask the person or the family.');
    $this->travel(11)->minutes();
    ($this->open)($id)->assertSessionHas('message.kind', 'done');
});

it('closes an open card at once when the patient turns it off or gives it a new number', function (): void {
    ($this->send)($key = trId(), []);
    $id = ($this->trip)($key)->id;
    ($this->open)($id);
    $person = ($this->mine)()[0]['id'];
    at($this, TR_PATIENT)->post("/me/emergency/{$person}/number")->assertSessionHas('message.kind', 'done');
    expect(($this->page)($id)['card'])->toBeNull();
    ($this->open)($id)->assertSessionHas('message.kind', 'stopped');
    $new = ($this->mine)()[0]['card']['code'];
    ($this->open)($id, $new)->assertSessionHas('message.kind', 'done');
    at($this, TR_PATIENT)->delete("/me/emergency/{$person}")->assertSessionHas('message.title', 'The card is deleted');
    expect(($this->page)($id)['card'])->toBeNull()->and(($this->mine)()[0]['card'])->toBeNull()->and(EmergencyCard::query()->sole()->body)->toBeNull();
    // Who looked stays.
    expect(($this->mine)()[0]['looks'])->toHaveCount(2);
});

it('puts nothing on a card that the patient did not write, and wants a yes', function (): void {
    $account = Account::forPhone(Phone::from(TR_STRANGER));
    $child = $account->people()->create(['first_name' => 'Zola', 'last_name' => 'Dube', 'birth_date' => '2014-01-01', 'relation' => 'child']);
    $adult = $account->people()->create(['first_name' => 'Joyce', 'last_name' => 'Dube', 'birth_date' => '1950-01-01', 'relation' => 'parent']);
    $body = ['allergies' => ['Nuts'], 'medicines' => [], 'illnesses' => [], 'more' => '', 'contacts' => [['name' => 'Pam', 'who' => '', 'phone' => '072 555 0000']], 'paper' => false, 'yes' => true, 'asked' => false];
    $save = fn (string $person, array $change = [], string $who = TR_STRANGER) => at($this, $who)->from('/me/emergency')->put("/me/emergency/{$person}", [...$body, ...$change]);
    $save($child->id, ['yes' => false])->assertSessionHasErrors('yes');
    $save($child->id, ['contacts' => [['name' => 'Pam', 'who' => '', 'phone' => 'call me']]])->assertSessionHasErrors('contacts.0.phone');
    $save($adult->id)->assertSessionHas('message.kind', 'stopped');
    $save($adult->id, ['asked' => true])->assertSessionHas('message.kind', 'done');
    $save($child->id)->assertSessionHas('message.kind', 'done');
    // Not a card of another family.
    $save($child->id, who: TR_PATIENT)->assertNotFound();
    $people = collect(($this->mine)(TR_STRANGER))->keyBy('name');
    expect($people['Zola Dube'])->toMatchArray(['private' => true])->and($people['Zola Dube']['card']['code'])->toMatch('/^\d{12}$/')->not->toBe($people['Joyce Dube']['card']['code']);
    expect((string) DB::table('emergency_cards')->pluck('body')->implode(' '))->not->toContain('Nuts');
    // The parent of a child from 12 hears that it was opened, not where and why.
    ($this->send)($key = trId(), []);
    ($this->open)(($this->trip)($key)->id, $people['Zola Dube']['card']['code']);
    $look = collect(($this->mine)(TR_STRANGER))->firstWhere('name', 'Zola Dube')['looks'][0];
    expect($look)->toMatchArray(['by' => null, 'reason' => null]);
});

it('puts a trip into a file only when number and birth date fit', function (): void {
    $file = ($this->in)(fn (): Patient => Patient::query()->findOrFail(CareLink::query()->sole()->patient_id));
    $put = fn (int $number, string $birth) => ($this->as)(TR_NURSE)->post("/centre/trips/{$this->coming->id}/file", ['number' => $number, 'birth' => $birth]);
    $put($file->file_number, '1974-03-23')->assertSessionHas('message.kind', 'stopped');
    $put($file->file_number, '1974-03-22')->assertSessionHas('message.kind', 'done');
    $entries = ($this->as)(TR_OWNER)->get("/centre/patients/{$file->id}/story")->viewData('page')['props']['entries'];
    expect(collect($entries)->firstWhere('kind', 'trip')['title'])->toStartWith('Emergency trip ');
    $put(1, ($this->in)(fn (): string => Patient::query()->where('file_number', 1)->sole()->birth_date))->assertSessionHas('message.text', 'This trip lies in another file already.');
});

it('counts how long each part takes', function (): void {
    $board = ($this->as)()->get('/centre/trips')->viewData('page')['props']['board'];
    expect($board['weeks']['values'])->toHaveCount(8)->and(array_sum($board['weeks']['values']))->toBe(35)
        ->and(array_column($board['parts'], 'name'))->toBe(['Call to patient', 'With the patient', 'On the road', 'Door to handover'])->and($board['numbers']['whole'])->toBeGreaterThan(20);
});

it('works in both apps', function (): void {
    $token = Account::forPhone(Phone::from(TR_CREW))->createToken('phone');
    $token->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();
    $api = fn () => $this->withToken($token->plainTextToken);
    auth()->forgetGuards();
    $base = "/api/v1/centres/{$this->centre->id}/trips";
    expect($api()->getJson($base)->assertOk()->json('pack.emergency'))->not->toBeEmpty();
    $key = trId();
    $answer = $api()->postJson($base, ['key' => $key, 'started' => now()->subHour()->toIso8601String(), 'lines' => [($this->tap)('there', '-50 minutes'), ($this->line)('undo', ['key' => trId()])]])->assertOk();
    // One bad line does not hold up the others.
    expect($answer->json('refused.0.why'))->toBe('There is nothing to take back.')->and($answer->json('trip.lines'))->toHaveCount(1);
    $id = $answer->json('trip.id');
    expect($api()->postJson("{$base}/{$id}/card", ['code' => DemoTrips::CODE, 'reason' => 'silent'])->assertOk()->json('trip.card.name'))->toBe('Naledi Khoza');
    expect($api()->postJson("{$base}/{$id}/code")->assertOk()->json('code.address'))->toContain('/over/');
    expect($api()->getJson($base)->json('pack.trips'))->toHaveCount(1);
});

it('is in the download, goes with the account, and stops with a new owner of the phone', function (): void {
    $account = Account::forPhone(Phone::from(TR_PATIENT));
    expect(app(MyData::class)->collect($account)['emergency_cards'][0]['card'])->toMatchArray(['allergies' => ['Penicillin, swollen face']]);
    ($this->send)($key = trId(), []);
    ($this->open)(($this->trip)($key)->id);
    app(Cards::class)->stopAll($account);
    expect(EmergencyCard::query()->sole()->fingerprint)->toBeNull();
    $account->forceFill(['leave_on' => '2026-01-01 00:00:00'])->save();
    DB::select('select erase_account(?, ?)', [$account->id, 'x']);
    expect(EmergencyCard::query()->count())->toBe(0)->and(CardLook::query()->count())->toBe(0);
});

it('begins nothing when it is switched off, and still ends what is open', function (): void {
    ($this->send)($key = trId(), []);
    Update::query()->where('key', 'trips')->delete();
    app()->forgetScopedInstances();
    ($this->as)()->get('/centre/trips')->assertNotFound();
    ($this->send)(trId(), [])->assertNotFound();
    at($this, TR_PATIENT)->get('/me/emergency')->assertNotFound();
    expect(at($this, TR_PATIENT)->get('/me')->viewData('page')['props']['cards'])->toBeNull();
    ($this->send)($key, [($this->line)('handed', ['name' => 'Sister Dlamini', 'job' => 'Nurse', 'place' => 'City Hospital'])]);
    expect(($this->trip)($key)->state)->toBe('handed');
    $person = Account::forPhone(Phone::from(TR_PATIENT))->people()->sole()->id;
    at($this, TR_PATIENT)->delete("/me/emergency/{$person}")->assertRedirect('/me');
    expect(EmergencyCard::query()->sole()->body)->toBeNull();
});
