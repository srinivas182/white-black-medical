<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Messages\MessageReport;
use App\Patients\Patient;
use App\Repeats\AskDesk;
use App\Repeats\Parcel;
use App\Repeats\ParcelLine;
use App\Repeats\RepeatAsk;
use App\Scripts\Dispensing;
use App\Scripts\Prescription;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const REP_OWNER = '0821799101';
const REP_NURSE = '0821799102';
const REP_ME = '0721799103';
const REP_DESK = '0821799104';
const REP_ITEM = ['name' => 'Exampril', 'strength' => '10 mg', 'form' => 'tablet', 'quantity' => '28', 'how' => '1 in the morning', 'schedule' => '3', 'repeats' => '0'];
const REP_SHOP = ['pharmacy' => 'Corner Pharmacy, Soweto', 'pharmacist' => 'Palesa Mokoena', 'registration' => 'P 12345', 'phone' => '011 555 0100'];

beforeEach(function (): void {
    // A Monday.
    $this->travelTo(new DateTimeImmutable('2027-09-06 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => REP_OWNER, 'name' => 'Sun Practice', '--repeats' => REP_ME])->assertSuccessful();
    $this->centre = Centre::query()->sole();
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner());

        foreach ([[REP_NURSE, 'Nurse Joy', 'nurse'], [REP_DESK, 'Eve', 'receptionist']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->grace = Patient::query()->get()->firstOrFail(fn (Patient $p): bool => $p->first_name === 'Grace');
        $this->used = Prescription::query()->where('patient_id', $this->grace->id)->get()->firstOrFail(fn (Prescription $p): bool => $p->read()['items'][0]['name'] === 'Exampril');
        $this->night = Prescription::query()->where('patient_id', $this->grace->id)->get()->firstOrFail(fn (Prescription $p): bool => $p->read()['items'][0]['name'] === 'Invental');
    });
    $this->as = fn (string $who): object => at($this, $who, $this->centre)->from('/centre/repeats');
    $this->board = fn (string $who = REP_OWNER): array => ($this->as)($who)->get('/centre/repeats')->assertOk()->viewData('page')['props']['board'];
    $this->mine = fn (Prescription $s): array => collect(at($this, REP_ME)->get('/me/scripts')->assertOk()->viewData('page')['props']['scripts'])->firstWhere('id', $s->id);
    $this->me = fn (Prescription $s, string $path, array $data = []) => at($this, REP_ME)->from('/me/scripts')->post('/me/scripts/'.($this->mine)($s)['link']."/{$s->id}/{$path}", $data);
    $this->ask = fn (array $more = [], ?Prescription $s = null) => ($this->me)($s ?? $this->used, 'ask', ['lines' => [0], 'changed' => false, 'key' => (string) Str::uuid(), ...$more]);
    $this->sign = fn (array $item = [], array $more = []) => ($this->as)(REP_OWNER)->postJson("/centre/patients/{$this->grace->id}/scripts", ['items' => [[...REP_ITEM, ...$item]], 'allergies' => 'Asked, none known', 'takes' => '', 'address' => '7 Mandela Road, Soweto', 'way' => 'paper', 'reasons' => [], 'key' => (string) Str::uuid(), ...$more]);
    $this->last = fn (): Prescription => ($this->in)(fn (): Prescription => Prescription::query()->orderByDesc('number')->firstOrFail());
    // A pharmacist has an own browser and is nobody here.
    $this->shop = function (Prescription $s): void {
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();
        $this->flushSession();
        $code = ($this->in)(fn (): string => Prescription::query()->findOrFail($s->id)->code);
        $this->from('/rx')->post('/rx/open', ['code' => $code, 'born' => '1961-02-14'])->assertSessionMissing('message');
    };
    $this->rx = fn (string $path, array $data = []) => $this->from('/rx')->post("/rx/{$path}", $data);
    $this->ready = fn (array $more = []) => ($this->rx)('ready', [...REP_SHOP, 'amounts' => ['28'], 'note' => 'Goes on a trip', 'cold' => false, 'real' => true, 'key' => (string) Str::uuid(), ...$more]);
    $this->send = fn (array $more = []) => ($this->rx)('send', ['bringer' => 'Sipho Ndaba', 'kind' => 'courier', 'leaflet' => true, 'cold' => false, ...$more]);
    $this->next = fn (): array => $this->get('/rx')->assertOk()->viewData('page')['props']['open']['next'];
    $this->parcel = fn (Prescription $s): object => ($this->in)(fn (): object => (object) Parcel::query()->where('prescription_id', $s->id)->latest()->orderByDesc('id')->firstOrFail()->only(['state', 'code', 'code_tries', 'carry', 'taker', 'in_time', 'due_on']));
    $this->given = fn (Prescription $s): int => ($this->in)(fn (): int => (int) Dispensing::query()->where('prescription_id', $s->id)->get()->sum(fn (Dispensing $d): int => (int) $d->details['amount']));
    /** Whoever brings it has a phone of an own. */
    $this->courier = function (Prescription $s): void {
        $code = (string) ($this->parcel)($s)->carry;
        $this->flushSession();
        $this->from('/drop')->post('/drop/open', ['code' => $code])->assertRedirect('/drop');
    };
    $this->texts = fn (string $key): array => ($this->in)(fn (): array => CentreMessage::query()->where('template', $key)->get()->map(fn (CentreMessage $m): string => json_encode($m->values))->all());
});

it('lets the patient ask only for what is used up, and a person answers', function (): void {
    expect(($this->mine)($this->used)['repeat'][0]['can'])->toBe('ask')->and(($this->mine)($this->night)['repeat'][0])->toBe(['can' => 'left', 'due' => '2027-09-08']);
    ($this->ask)([], $this->night)->assertSessionHas('message.kind', 'stopped');
    ($this->ask)(['changed' => true])->assertSessionHasErrors('words');
    $key = (string) Str::uuid();
    ($this->ask)(['changed' => true, 'words' => 'I am dizzy in the morning', 'key' => $key])->assertSessionHas('message.kind', 'done');
    ($this->ask)(['key' => $key])->assertSessionHas('message.kind', 'done');
    ($this->ask)()->assertSessionHas('message.text', 'You have asked already. Your centre answers soon.');
    $ask = collect(($this->board)()['asks'])->firstWhere('patient', 'Grace Mabena');
    // Two working days, and nothing was signed by itself.
    expect($ask)->toMatchArray(['words' => 'I am dizzy in the morning', 'until' => '2027-09-08 09:00', 'late' => false, 'names' => ['Exampril 10 mg']])->and(($this->mine)($this->used)['asked']['state'])->toBe('open');
    $before = ($this->last)()->number;
    ($this->as)(REP_OWNER)->post("/centre/repeats/{$ask['id']}", ['to' => 'no', 'words' => ''])->assertSessionHasErrors('words');
    // A nurse may ask to come, not say no.
    ($this->as)(REP_NURSE)->post("/centre/repeats/{$ask['id']}", ['to' => 'no', 'words' => 'Not now'])->assertForbidden();
    ($this->as)(REP_DESK)->post("/centre/repeats/{$ask['id']}", ['to' => 'come', 'words' => 'Not now'])->assertForbidden();
    ($this->as)(REP_NURSE)->post("/centre/repeats/{$ask['id']}", ['to' => 'come', 'words' => 'We look at the dizziness first'])->assertSessionHas('message.kind', 'done');
    ($this->as)(REP_OWNER)->post("/centre/repeats/{$ask['id']}", ['to' => 'no', 'words' => 'No'.' more'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->mine)($this->used)['asked'])->toMatchArray(['state' => 'come', 'answer' => 'We look at the dizziness first'])->and(($this->last)()->number)->toBe($before);
    expect(implode(($this->texts)('repeat_answer')))->toContain('me\/scripts')->not->toContain('Exampril')->not->toContain('dizz');
});

it('makes a yes only out of a signature', function (): void {
    ($this->ask)()->assertSessionHas('message.kind', 'done');
    $id = collect(($this->board)()['asks'])->firstWhere('patient', 'Grace Mabena')['id'];
    ($this->as)(REP_OWNER)->post("/centre/repeats/{$id}", ['to' => 'yes', 'words' => 'Fine'])->assertSessionHasErrors('to');
    $page = ($this->as)(REP_OWNER)->get("/centre/patients/{$this->grace->id}/scripts/new?ask={$id}")->assertOk()->viewData('page')['props'];
    expect($page['start'])->toMatchArray(['id' => $id, 'names' => ['Exampril 10 mg']])->and($page['start']['items'][0])->toMatchArray(['name' => 'Exampril', 'form' => 'tablet', 'quantity' => '28', 'schedule' => '3']);
    $key = (string) Str::uuid();
    ($this->sign)([], ['ask' => $id, 'key' => $key])->assertOk();
    ($this->sign)([], ['ask' => $id, 'key' => $key])->assertOk();
    $new = ($this->last)();
    expect(($this->in)(fn (): RepeatAsk => RepeatAsk::query()->findOrFail($id)))->state->toBe('yes')->new_id->toBe($new->id);
    // The old one points to the new one, and cannot be asked for again.
    expect(($this->mine)($this->used)['repeat'][0]['can'])->toBe('newer')->and(($this->mine)($new)['repeat'][0]['can'])->toBe('left');
    ($this->sign)([], ['ask' => $id])->assertStatus(409);
    expect(($this->last)()->id)->toBe($new->id);
});

it('never lets a question of one patient be answered at another', function (): void {
    $id = ($this->board)()['asks'][0]['id'];
    ($this->sign)([], ['ask' => $id])->assertNotFound();
    ($this->as)(REP_OWNER)->get("/centre/patients/{$this->grace->id}/scripts/new?ask={$id}")->assertNotFound();
    // Another account cannot ask for Grace.
    $link = ($this->mine)($this->used)['link'];
    at($this, '0839999931')->post("/me/scripts/{$link}/{$this->used->id}/ask", ['lines' => [0], 'changed' => false, 'key' => (string) Str::uuid()])->assertNotFound();
    // And Grace cannot ask for somebody else.
    $other = ($this->in)(fn (): string => Prescription::query()->whereNot('patient_id', $this->grace->id)->firstOrFail()->id);
    at($this, REP_ME)->post("/me/scripts/{$link}/{$other}/ask", ['lines' => [0], 'changed' => false, 'key' => (string) Str::uuid()])->assertNotFound();
});

it('keeps the rules of the schedules', function (): void {
    ($this->sign)(['name' => 'Demozol', 'schedule' => '5', 'repeats' => '2'])->assertJsonValidationErrors('items.0.every');
    ($this->sign)(['name' => 'Demozol', 'schedule' => '5', 'repeats' => '5', 'every' => '40'])->assertJsonValidationErrors('items.0.every');
    ($this->sign)(['name' => 'Demozol', 'schedule' => '5', 'repeats' => '2', 'every' => '28'])->assertOk();
    expect(($this->last)()->id)->not->toBe($this->night->id);
    ($this->sign)(['name' => 'Strongol', 'schedule' => '6', 'repeats' => '1'])->assertJsonValidationErrors('items.0.repeats');
    ($this->sign)(['name' => 'Strongol', 'schedule' => '6'])->assertOk();
    $six = ($this->last)();
    ($this->shop)($six);
    ($this->ready)(['note' => ''])->assertSessionHas('message.kind', 'done');
    // Our own careful choice: only at the counter.
    ($this->send)()->assertSessionHas('message.text', 'A Schedule 6 medicine is handed over only at the counter.');
    ($this->rx)('hand', ['named' => false, 'code' => ($this->parcel)($six)->code, 'by' => 'Palesa Mokoena'])->assertSessionHas('message.kind', 'done');
    expect(($this->mine)($six)['repeat'][0]['can'])->toBe('visit');
    ($this->ask)([], $six)->assertSessionHas('message.kind', 'stopped');
});

it('gives before the day of the doctor only with a reason', function (): void {
    ($this->shop)($this->night);
    expect(($this->next)()['lines'][0])->toBe(['due' => '2027-09-08', 'held' => 0]);
    ($this->rx)('give', [...REP_SHOP, 'item' => 0, 'amount' => 28, 'note' => '', 'key' => (string) Str::uuid(), 'real' => true])->assertSessionHasErrors('note');
    ($this->ready)(['note' => ''])->assertSessionHasErrors('note');
    expect(($this->given)($this->night))->toBe(28);
    $this->travel(2)->days();
    ($this->shop)($this->night);
    ($this->ready)(['note' => ''])->assertSessionHas('message.kind', 'done');
    expect(($this->parcel)($this->night))->in_time->toBeTrue()->due_on->toBe('2027-09-08');
});

it('counts medicine as given only when it is in the right hand', function (): void {
    ($this->shop)($this->night);
    $key = (string) Str::uuid();
    ($this->ready)(['key' => $key])->assertSessionHas('message.kind', 'done');
    ($this->ready)(['key' => $key])->assertSessionHas('message.kind', 'done');
    ($this->ready)()->assertSessionHas('message.kind', 'stopped');
    expect(($this->given)($this->night))->toBe(28)->and(($this->next)()['lines'][0]['held'])->toBe(28);
    $code = ($this->parcel)($this->night)->code;
    // The pharmacy and the centre never see the code. The patient does, and the message has no medicine.
    expect(json_encode($this->get('/rx')->viewData('page')['props']))->not->toContain($code)->and(json_encode(($this->board)()))->not->toContain($code);
    $line = ($this->in)(fn (): array => app(MessageReport::class)->line(CentreMessage::query()->where('template', 'parcel_ready')->firstOrFail()));
    expect($line['text'])->toContain('••••••')->not->toContain($code);
    expect(($this->mine)($this->night)['parcel'])->toMatchArray(['state' => 'ready', 'code' => $code, 'pharmacy' => REP_SHOP['pharmacy']]);
    expect(implode(($this->texts)('parcel_ready')))->toContain($code)->not->toContain('Invental');
    ($this->shop)($this->night);
    // Another pharmacy cannot give the same pack, but one more repeat is left.
    ($this->rx)('give', [...REP_SHOP, 'item' => 0, 'amount' => 57, 'note' => 'More', 'key' => (string) Str::uuid(), 'real' => true])->assertSessionHas('message.kind', 'stopped');
    $wrong = $code === '111111' ? '222222' : '111111';
    ($this->rx)('hand', ['named' => false, 'code' => $wrong, 'by' => 'Palesa Mokoena'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->parcel)($this->night)->code_tries)->toBe(1);
    ($this->rx)('hand', ['named' => true, 'code' => $code, 'by' => 'Palesa Mokoena'])->assertSessionHas('message.text', 'The patient has named nobody. Give it only to the patient.');
    ($this->rx)('hand', ['named' => false, 'code' => $code, 'by' => 'Palesa Mokoena'])->assertSessionHas('message.kind', 'done');
    ($this->rx)('hand', ['named' => false, 'code' => $code, 'by' => 'Palesa Mokoena'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->given)($this->night))->toBe(56)->and(($this->mine)($this->night)['parcel'])->toMatchArray(['state' => 'done', 'code' => '']);
});

it('stops guessing after five tries, and then only the ID at the counter helps', function (): void {
    ($this->shop)($this->night);
    ($this->ready)();
    $code = ($this->parcel)($this->night)->code;

    for ($i = 0; $i < 5; $i++) {
        ($this->rx)('hand', ['named' => false, 'code' => $code === '111111' ? '222222' : '111111', 'by' => 'Palesa Mokoena'])->assertSessionHas('message.kind', 'stopped');
    }

    ($this->rx)('hand', ['named' => false, 'code' => $code, 'by' => 'Palesa Mokoena'])->assertSessionHas('message.kind', 'stopped');
    ($this->rx)('hand', ['named' => false, 'no_code' => 'No', 'by' => 'Palesa Mokoena'])->assertSessionHasErrors('no_code');
    ($this->rx)('hand', ['named' => false, 'no_code' => 'Phone is broken, saw the ID card', 'by' => 'Palesa Mokoena'])->assertSessionHas('message.kind', 'done');
    $row = collect(($this->board)()['parcels'])->firstWhere('patient', 'Grace Mabena');
    expect(collect(($this->board)()['parcels'])->pluck('noCode'))->toContain('Phone is broken, saw the ID card')->and($row)->not->toHaveKey('code');
});

it('brings it to the right person at the door, and the one who brings it learns nothing', function (): void {
    ($this->shop)($this->night);
    ($this->ready)(['cold' => true]);
    ($this->send)(['leaflet' => false])->assertSessionHasErrors('leaflet');
    ($this->send)()->assertSessionHasErrors('cold');
    ($this->send)(['cold' => true])->assertSessionHas('message.kind', 'done');
    $code = ($this->parcel)($this->night)->code;
    ($this->rx)('hand', ['named' => false, 'no_code' => 'I know her well', 'by' => 'Palesa Mokoena'])->assertSessionHas('message.kind', 'stopped');
    expect(implode(($this->texts)('parcel_sent')))->toContain('Sipho Ndaba')->not->toContain('Invental');
    ($this->me)($this->night, 'receiver', ['name' => 'Lindiwe Mabena'])->assertSessionHas('message.kind', 'done');
    ($this->courier)($this->night);
    $page = $this->get('/drop')->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
    $open = $page->viewData('page')['props']['open'];
    expect($open)->toMatchArray(['state' => 'sent', 'cold' => true, 'receiver' => 'Lindiwe Mabena'])->and(json_encode($open))->not->toContain('Grace')->not->toContain('Invental')->not->toContain($code);
    $hand = fn (array $more = []) => $this->from('/drop')->post('/drop/hand', ['code' => $code, 'named' => true, 'old' => true, ...$more]);
    $hand(['old' => false])->assertSessionHasErrors('old');
    $hand(['code' => $code === '111111' ? '222222' : '111111'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->parcel)($this->night)->code_tries)->toBe(1)->and(($this->given)($this->night))->toBe(28);
    $hand()->assertSessionHas('message.kind', 'done');
    expect(($this->given)($this->night))->toBe(56)->and(($this->parcel)($this->night))->taker->toBe('Lindiwe Mabena')->state->toBe('done');
    expect($this->get('/drop')->viewData('page')['props']['open']['receiver'])->toBeNull();
    // The patient hears of it, once.
    expect(($this->texts)('script_given'))->toHaveCount(1);
});

it('takes back what could not be handed over, and nothing counts', function (): void {
    ($this->shop)($this->night);
    ($this->ready)();
    ($this->send)();
    ($this->courier)($this->night);
    $this->from('/drop')->post('/drop/miss', ['why' => 'neighbour'])->assertSessionHasErrors('why');
    $this->from('/drop')->post('/drop/miss', ['why' => 'nobody'])->assertSessionHas('message.kind', 'done');
    $this->from('/drop')->post('/drop/hand', ['code' => ($this->parcel)($this->night)->code, 'named' => false, 'old' => true])->assertSessionHas('message.kind', 'stopped');
    expect(($this->mine)($this->night)['parcel'])->toMatchArray(['state' => 'miss', 'why' => 'Nobody opened', 'code' => '']);
    ($this->shop)($this->night);
    ($this->rx)('back', ['why' => 'Nobody opened', 'by' => 'Palesa Mokoena'])->assertSessionHas('message.kind', 'done');
    expect(($this->given)($this->night))->toBe(28)->and(($this->next)()['lines'][0]['held'])->toBe(0);
    ($this->ready)()->assertSessionHas('message.kind', 'done');
});

it('does not hand over what the doctor has stopped, and no courier company brings what is not repeated', function (): void {
    ($this->sign)(['name' => 'Testacillin'])->assertOk();
    $once = ($this->last)();
    ($this->shop)($once);
    ($this->ready)(['note' => '']);
    ($this->send)()->assertSessionHas('message.kind', 'stopped');
    ($this->send)(['kind' => 'own'])->assertSessionHas('message.kind', 'done');
    ($this->as)(REP_OWNER)->postJson("/centre/scripts/{$once->id}/stop", ['because' => 'wrong'])->assertOk();
    ($this->courier)($once);
    $this->from('/drop')->post('/drop/hand', ['code' => ($this->parcel)($once)->code, 'named' => false, 'old' => true])->assertSessionHas('message.text', 'The doctor has stopped this prescription. Give nothing.');
    expect(($this->given)($once))->toBe(0)->and(($this->parcel)($once)->state)->toBe('sent');
    $this->from('/drop')->post('/drop/miss', ['why' => 'stopped'])->assertSessionHas('message.kind', 'done');
});

it('reminds once for each pack and once at the counter, without a word about medicine', function (): void {
    $this->artisan('repeats:remind')->assertSuccessful();
    $this->artisan('repeats:remind')->assertSuccessful();
    // Grace is due on Wednesday. Fatima ran out twelve days ago: a person calls her.
    expect(($this->texts)('repeat_due'))->toHaveCount(1)->and(implode(($this->texts)('repeat_due')))->not->toContain('Invental');
    expect(collect(($this->board)()['empty'])->pluck('patient')->all())->toBe(['Fatima Jacobs']);
    ($this->shop)($this->night);
    ($this->ready)();
    $this->travel(4)->days();
    $this->artisan('repeats:remind');
    $this->artisan('repeats:remind');
    expect(($this->texts)('parcel_waits'))->toHaveCount(1)->and(($this->texts)('repeat_due'))->toHaveCount(1);
});

it('counts what is true, and shows it only to the care team', function (): void {
    $board = ($this->board)();
    expect($board['numbers'])->toMatchArray(['open' => 2, 'handed' => 5, 'parcels' => 8, 'ready' => 75])->and($board['asks'][0])->toMatchArray(['patient' => 'Themba Zulu', 'late' => true, 'words' => 'I get a rash since last week']);
    expect(array_sum(array_column($board['ends'], 'value')))->toBe(8)->and(array_sum($board['months']['a']) + array_sum($board['months']['b']))->toBe(14);
    ($this->as)(REP_DESK)->get('/centre/repeats')->assertForbidden();
    // Nobody can change or delete what happened.
    ($this->in)(fn () => ParcelLine::query()->toBase()->update(['words' => 'x']));
})->throws(QueryException::class);

it('locks what it keeps, and the tables of the codes know no name', function (): void {
    ($this->shop)($this->night);
    ($this->ready)();
    ($this->send)();
    ($this->ask)(['changed' => true, 'words' => 'Dizzy']);
    $raw = json_encode(($this->in)(fn (): array => [DB::table('script_parcels')->get(), DB::table('script_parcel_lines')->get(), DB::table('repeat_asks')->get()])).json_encode(DB::table('script_parcel_links')->get());
    $parcel = ($this->parcel)($this->night);
    expect($raw)->not->toContain('Corner Pharmacy')->not->toContain('Sipho')->not->toContain('Dizzy')->not->toContain((string) $parcel->carry)->not->toContain("\"{$parcel->code}\"");
});

it('closes for new things when the update is taken back, and lets the rest finish', function (): void {
    ($this->shop)($this->night);
    ($this->ready)();
    ($this->send)();
    DB::table('updates')->where('key', AskDesk::UPDATE)->update(['state' => 'back']);
    ($this->as)(REP_OWNER)->get('/centre/repeats')->assertNotFound();
    expect(($this->mine)($this->used)['repeat'])->toBeNull();
    ($this->ask)()->assertSessionHas('message.kind', 'stopped');
    ($this->shop)($this->used);
    expect(($this->next)()['on'])->toBeFalse();
    ($this->courier)($this->night);
    $this->from('/drop')->post('/drop/hand', ['code' => ($this->parcel)($this->night)->code, 'named' => false, 'old' => true])->assertSessionHas('message.kind', 'done');
    expect(Update::query()->where('key', AskDesk::UPDATE)->value('state'))->toBe('back');
});

it('works in the two apps', function (): void {
    $api = function (string $phone) {
        $t = Account::forPhone(Phone::from($phone))->createToken('phone');
        $t->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();
        app()->forgetScopedInstances();
        app('auth')->forgetGuards();

        return $this->withToken($t->plainTextToken);
    };
    $link = $api(REP_ME)->getJson('/api/v1/me/scripts')->assertOk()->json('scripts.0.link');
    $api(REP_ME)->postJson("/api/v1/me/scripts/{$link}/{$this->used->id}/ask", ['lines' => [0], 'changed' => false, 'words' => '', 'key' => (string) Str::uuid()])->assertOk()->assertJsonFragment(['state' => 'open']);
    $base = "/api/v1/centres/{$this->centre->id}/repeats";
    $ask = collect($api(REP_OWNER)->getJson($base)->assertOk()->assertJsonPath('mayWrite', true)->json('asks'))->firstWhere('patient', 'Grace Mabena');
    $api(REP_OWNER)->getJson("/api/v1/centres/{$this->centre->id}/patients/{$this->grace->id}/scripts/form?ask={$ask['id']}")->assertOk()->assertJsonPath('start.id', $ask['id']);
    $api(REP_OWNER)->postJson("{$base}/{$ask['id']}", ['to' => 'no', 'words' => 'You are well now'])->assertOk()->assertJsonCount(2, 'asks');
});
