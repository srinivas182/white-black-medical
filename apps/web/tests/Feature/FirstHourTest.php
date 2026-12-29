<?php

declare(strict_types=1);

use App\Ambulances\AmbulanceAsk;
use App\Ambulances\AmbulanceLink;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\FirstHour\Arrival;
use App\FirstHour\ArrivalHandover;
use App\FirstHour\ArrivalLine;
use App\FirstHour\ArrivalTask;
use App\FirstHour\HourForm;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\HqMessage;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Trips\CardLook;
use App\Trips\Cards;
use App\Trips\EmergencyCard;
use App\Trips\Trip;
use App\Trips\TripBook;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

const HOUR_OWNER = '0821980001';
const HOUR_NURSE = '0821980002';
const HOUR_DOCTOR = '0821980003';
const HOUR_SECOND = '0821980004';
const HOUR_LAB = '0821980005';
const HOUR_CREW = '0821980006';
const HOUR_PATIENT = '0821980007';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-20 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', HOUR_OWNER, 'hospital');

    foreach (['first-hour', 'trips', 'ambulances'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $this->key = fn (): string => (string) str()->uuid();
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();
        $team = app(Team::class);

        foreach ([[HOUR_NURSE, 'Grace', 'emergency-nurse-and-doctor'], [HOUR_DOCTOR, 'Dr Botha', 'ward-doctor'], [HOUR_SECOND, 'Dr Naidoo', 'doctor-and-solo-gp'], [HOUR_LAB, 'Lab', 'lab-technologist'], [HOUR_CREW, 'Themba', 'paramedic']] as [$phone, $name, $role]) {
            $team->invite(Phone::from($phone), $name, [$role], $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->patient = app(PatientBook::class)->register(new PatientDetails('Nomvula', 'Dube', '1983-02-25', 'female', 'none', null, null, 'cash', null, null), [], 40, $owner);
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/first-hour');
    $this->come = function (array $more = [], string $by = HOUR_NURSE): string {
        ($this->as)($by)->post('/centre/first-hour', ['name' => '', 'age' => '', 'sex' => 'unknown', 'what' => 'Chest pain', 'way' => 'car', 'ago' => 0, 'key' => ($this->key)(), ...$more])->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn (): string => Arrival::query()->orderByDesc('number')->firstOrFail()->id);
    };
    $this->do = fn (string $id, string $to, array $said = [], string $by = HOUR_NURSE) => ($this->as)($by)->post("/centre/first-hour/{$id}/{$to}", $said);
    $this->page = fn (string $id, string $by = HOUR_NURSE): array => ($this->as)($by)->get("/centre/first-hour/{$id}")->assertOk()->viewData('page')['props']['page'];
    $this->board = fn (string $by = HOUR_NURSE): array => ($this->as)($by)->get('/centre/first-hour')->assertOk()->viewData('page')['props']['board'];
    // Written by one, signed by the other.
    $this->form = function (string $kind, array $lines, string $name = 'Chest'): string {
        ($this->as)(HOUR_DOCTOR)->post('/centre/first-hour/forms', ['kind' => $kind, 'name' => $name, 'lines' => $lines])->assertSessionHas('message.kind', 'done');
        $id = ($this->in)(fn (): string => HourForm::query()->where('kind', $kind)->whereNull('signed_at')->whereNull('off_at')->latest('created_at')->firstOrFail()->id);
        ($this->as)(HOUR_SECOND)->post("/centre/first-hour/forms/{$id}/sign", ['read' => true])->assertSessionHas('message.kind', 'done');

        return $id;
    };
    $this->set = fn (): string => ($this->form)('set', [['kind' => 'measure', 'words' => 'Pulse and pressure', 'minutes' => 10], ['kind' => 'test', 'words' => 'Blood test', 'minutes' => null], ['kind' => 'task', 'words' => 'Call the heart team', 'minutes' => 20]]);
    $this->trip = fn (array $lines = []): Trip => ($this->in)(fn (): Trip => app(TripBook::class)->write(($this->key)(), now()->subMinutes(30), array_map(fn (array $l): array => ['key' => ($this->key)(), 'kind' => $l[0], 'body' => $l[1], 'at' => Carbon::now()->subMinutes($l[2])], [['who', ['name' => '', 'age' => '60', 'sex' => 'male'], 20], ['values', ['values' => ['pulse' => 108]], 15], ['to', ['here' => true, 'minutes' => 10], 12], ...$lines]), StaffMember::query()->get()->firstWhere('name', 'Themba'))['trip']);
    $this->card = function (): string {
        $account = Account::forPhone(Phone::from(HOUR_PATIENT));
        $person = $account->people()->first() ?? $account->people()->create(['first_name' => 'Zola', 'last_name' => 'Nkosi', 'birth_date' => '1960-01-01', 'relation' => 'self']);
        app(Cards::class)->save($account, $person->id, ['allergies' => ['Penicillin'], 'medicines' => [], 'illnesses' => [], 'more' => '', 'contacts' => [], 'paper' => true], true);

        return EmergencyCard::query()->where('person_id', $person->id)->sole()->code;
    };
});

it('is gone when it is off, and open only for who works there', function (): void {
    $id = ($this->come)();
    ($this->as)(HOUR_LAB)->get('/centre/first-hour')->assertForbidden();
    ($this->as)(HOUR_CREW)->get("/centre/first-hour/{$id}")->assertForbidden();
    ($this->as)(HOUR_OWNER)->get('/centre/first-hour')->assertForbidden();
    ($this->as)(HOUR_NURSE)->get('/centre/first-hour/forms')->assertOk();
    Update::query()->whereKey('first-hour')->delete();
    app()->forgetScopedInstances();
    ($this->as)(HOUR_NURSE)->get('/centre/first-hour')->assertNotFound();
    ($this->do)($id, 'words', ['words' => 'Hello', 'key' => ($this->key)()])->assertNotFound();
    ($this->as)(HOUR_DOCTOR)->get('/centre/first-hour/forms')->assertNotFound();
});

describe('coming in', function (): void {
    it('starts with nothing but a reason, and counts a double tap once', function (): void {
        $key = ($this->key)();
        $id = ($this->come)(['key' => $key]);
        expect(($this->come)(['key' => $key]))->toBe($id)->and(($this->page)($id)['name'])->toBe('Unknown person');
        ($this->as)(HOUR_NURSE)->post('/centre/first-hour', ['sex' => 'male', 'what' => '', 'way' => 'car', 'ago' => 0, 'key' => ($this->key)()])->assertSessionHasErrors('what');
        $second = ($this->come)(['ago' => 20, 'sex' => 'female', 'age' => '30']);
        $p = ($this->page)($second);
        expect($p['name'])->toBe('Unknown woman or girl')->and($p['minutes'])->toBe(20)->and($p['came'])->toBe('2027-09-20 09:40')->and($p['with'])->toBe('Grace');
    });

    it('brings what the crew wrote, and one person takes over from the crew', function (): void {
        $trip = ($this->trip)([['tap', ['tap' => 'door', 'words' => ''], 3]]);
        $c = ($this->board)()['coming'][0];
        expect($c)->toMatchArray(['kind' => 'trip', 'name' => 'Unknown man or boy', 'here' => true]);
        ($this->as)(HOUR_NURSE)->post('/centre/first-hour/here', ['kind' => 'trip', 'id' => $trip->id, 'key' => ($this->key)()])->assertSessionHas('message.kind', 'done');
        ($this->as)(HOUR_DOCTOR)->post('/centre/first-hour/here', ['kind' => 'trip', 'id' => $trip->id, 'key' => ($this->key)()]);
        $id = ($this->in)(fn (): string => Arrival::query()->sole()->id);
        $p = ($this->page)($id);
        // The clock began at the door, as the crew has tapped it.
        expect($p['minutes'])->toBe(3)->and($p['crew']['mayTake'])->toBeTrue()->and($p['age'])->toBe('60')->and(($this->board)()['coming'])->toBe([])->and(($this->board)()['open'][0]['crew'])->toBeTrue();
        // The crew writes something new: then the old page does not count.
        ($this->in)(fn () => app(TripBook::class)->write($trip->key, now(), [['key' => ($this->key)(), 'kind' => 'words', 'body' => ['words' => 'Fell asleep'], 'at' => now()]], StaffMember::query()->get()->firstWhere('name', 'Themba')));
        ($this->do)($id, 'crew', ['read' => $p['crew']['read']])->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'crew', ['read' => ($this->page)($id)['crew']['read']], HOUR_DOCTOR)->assertSessionHas('message.kind', 'done');
        $p = ($this->page)($id);
        expect($p['crew'])->toMatchArray(['state' => 'handed', 'mayTake' => false])->and($p['with'])->toBe('Dr Botha')->and($p['crew']['taken']['name'])->toBe('Dr Botha');
    });

    it('joins a trip that was found later, but never one of somebody else', function (): void {
        [$one, $two] = [($this->come)(), ($this->come)()];
        $trip = ($this->trip)();
        expect(($this->page)($one)['trips'])->toHaveCount(1);
        ($this->do)($one, 'join', ['id' => $trip->id])->assertSessionHas('message.kind', 'done');
        ($this->do)($two, 'join', ['id' => $trip->id])->assertSessionHas('message.kind', 'stopped');
        expect(($this->page)($two)['trips'])->toBe([])->and(($this->page)($one)['name'])->toBe('Unknown person');
        // Trips that go to another house are never shown here.
        $away = ($this->trip)([['to', ['here' => false, 'minutes' => null], 1]]);
        ($this->do)($two, 'join', ['id' => $away->id])->assertNotFound();
    });

    it('takes an ambulance that was asked for only to an own door', function (): void {
        $ask = fn (bool $typed, string $state): string => ($this->in)(function () use ($typed, $state): string {
            $a = AmbulanceAsk::create(['key' => ($this->key)(), 'made_by' => ($this->key)(), 'number' => (int) AmbulanceAsk::query()->max('number') + 1, 'who' => ['name' => 'Peter Naidoo', 'born' => null], 'words' => 'A secret illness', 'call' => ['name' => 'Grace', 'phone' => '1'],
                'from_place' => ['name' => 'Town', 'address' => 'Home', 'lat' => null, 'long' => null, 'typed' => true], 'to_place' => ['name' => 'Gate', 'address' => 'Here', 'lat' => null, 'long' => null, 'typed' => $typed], 'level' => 'planned', 'can' => []]);
            $a->update(['state' => $state]);

            return $a->id;
        });
        [$here, $other, $far] = [$ask(false, 'left'), $ask(true, 'left'), $ask(false, 'way')];
        $coming = collect(($this->board)()['coming'])->keyBy('id');
        expect($coming)->toHaveCount(2)->and($coming[$here]['here'])->toBeTrue()->and($coming[$far]['here'])->toBeFalse()->and(json_encode($coming))->not->toContain('secret');
        $go = fn (string $id) => ($this->as)(HOUR_NURSE)->post('/centre/first-hour/here', ['kind' => 'ask', 'id' => $id, 'key' => ($this->key)()]);
        $go($other)->assertNotFound();
        $go($far)->assertNotFound();
        $go($here)->assertSessionHas('message.kind', 'done');
        $id = ($this->in)(fn (): string => Arrival::query()->sole()->id);
        expect(($this->page)($id)['ambulance']['words'])->toBe('A secret illness')->and(($this->page)($id)['name'])->toBe('Peter Naidoo');
    });

    it('needs number and birth date for a file, and shows then what the file says', function (): void {
        $id = ($this->come)();
        $trip = ($this->trip)();
        ($this->do)($id, 'join', ['id' => $trip->id]);
        ($this->do)($id, 'who', ['name' => 'Nomvula', 'age' => '44', 'sex' => 'female'])->assertSessionHas('message.kind', 'done');
        ($this->do)($id, 'file', ['number' => $this->patient->file_number, 'born' => '1983-02-26'])->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'file', ['number' => $this->patient->file_number, 'born' => '1983-02-25'])->assertSessionHas('message.kind', 'done');
        expect(($this->page)($id)['name'])->toBe('Nomvula Dube')->and(($this->page)($id)['patient']['allergies'])->toBe([])->and(($this->in)(fn (): ?string => Trip::query()->sole()->patient_id))->toBe($this->patient->id);
        $story = json_encode(($this->as)(HOUR_SECOND)->get("/centre/patients/{$this->patient->id}/story")->viewData('page')['props'] ?? []);
        expect($story)->toContain('Emergency department, number 1');
    });
});

describe('sets of the hospital', function (): void {
    it('needs a doctor who did not write it, and no dose', function (): void {
        $say = fn (string $by, array $more) => ($this->as)($by)->post('/centre/first-hour/forms', ['kind' => 'set', 'name' => 'Chest', 'lines' => [['kind' => 'task', 'words' => 'Warm blanket']], ...$more]);
        $say(HOUR_NURSE, ['lines' => [['kind' => 'task', 'words' => 'Aspirin 300 mg']]])->assertSessionHas('message.kind', 'stopped');
        $say(HOUR_NURSE, ['lines' => [['kind' => 'task', 'words' => 'Blanket', 'minutes' => 0]]])->assertSessionHasErrors('lines.0.minutes');
        $say(HOUR_CREW, [])->assertForbidden();
        $say(HOUR_DOCTOR, [])->assertSessionHas('message.kind', 'done');
        $id = ($this->in)(fn (): string => HourForm::query()->sole()->id);
        $sign = fn (string $by, bool $read = true) => ($this->as)($by)->post("/centre/first-hour/forms/{$id}/sign", ['read' => $read]);
        $sign(HOUR_NURSE)->assertForbidden();
        $sign(HOUR_DOCTOR)->assertSessionHas('message.kind', 'stopped');
        $sign(HOUR_SECOND, false)->assertSessionHasErrors('read');
        $arrival = ($this->come)();
        ($this->do)($arrival, 'sets', ['form' => $id, 'key' => ($this->key)()])->assertSessionHas('message.kind', 'stopped');
        $sign(HOUR_SECOND)->assertSessionHas('message.kind', 'done');
        expect(fn () => ($this->in)(fn () => DB::table('hour_forms')->where('id', $id)->update(['lines' => '[]'])))->toThrow(QueryException::class);
        expect(fn () => ($this->in)(fn () => DB::table('hour_forms')->where('id', $id)->update(['signed_by' => ($this->key)()])))->toThrow(QueryException::class);
    });

    it('opens every line with one tap, and counts the minutes from the door', function (): void {
        $set = ($this->set)();
        $id = ($this->come)(['ago' => 5]);
        $key = ($this->key)();
        ($this->do)($id, 'sets', ['form' => $set, 'key' => $key])->assertSessionHas('message.kind', 'done');
        ($this->do)($id, 'sets', ['form' => $set, 'key' => $key])->assertSessionHas('message.kind', 'done');
        ($this->do)($id, 'sets', ['form' => $set, 'key' => ($this->key)()])->assertSessionHas('message.kind', 'stopped');
        $p = ($this->page)($id);
        expect($p['tasks'])->toHaveCount(3)->and($p['tasks'][0]['due'])->toBe(['at' => '2027-09-20 10:05', 'minutes' => 5])->and($p['tasks'][1]['due'])->toBeNull()->and($p['sets'][0]['open'])->toBeTrue();
        $this->travel(6)->minutes();
        $p = ($this->page)($id);
        expect(array_column($p['tasks'], 'late'))->toBe([true, false, false]);
        $row = ($this->board)()['open'][0];
        expect($row['tasks'])->toBe(['all' => 3, 'done' => 0, 'late' => 1])->and($row['next']['words'])->toBe('Pulse and pressure');
        // Measuring ends the line, and says that it came after its time.
        ($this->do)($id, "tasks/{$p['tasks'][0]['id']}/done")->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'values', ['values' => ['pulse' => '999'], 'task' => $p['tasks'][0]['id'], 'key' => ($this->key)()])->assertSessionHasErrors('values');
        ($this->do)($id, 'values', ['values' => ['pulse' => '96'], 'task' => $p['tasks'][0]['id'], 'key' => ($this->key)()])->assertSessionHas('message.kind', 'done');
        expect(($this->page)($id)['tasks'][0])->toMatchArray(['state' => 'done', 'late' => false, 'over' => true, 'after' => 11, 'by' => 'Grace']);
    });

    it('ends each line once, with a person and a reason', function (): void {
        $id = ($this->come)();
        ($this->do)($id, 'tasks', ['words' => 'Give 5 mg of it', 'key' => ($this->key)()])->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'tasks', ['words' => 'Call the daughter', 'key' => ($this->key)()])->assertSessionHas('message.kind', 'done');
        $task = ($this->page)($id)['tasks'][0]['id'];
        ($this->do)($id, "tasks/{$task}/not")->assertSessionHasErrors('words');
        ($this->do)($id, "tasks/{$task}/done", [], HOUR_DOCTOR)->assertSessionHas('message.kind', 'done');
        ($this->do)($id, "tasks/{$task}/not", ['words' => 'She is here'])->assertSessionHas('message.kind', 'stopped');
        expect(($this->page)($id)['tasks'][0])->toMatchArray(['state' => 'done', 'by' => 'Dr Botha']);
        // The line of one patient cannot be ended on the page of another.
        $other = ($this->come)();
        ($this->do)($other, "tasks/{$task}/done")->assertNotFound();
    });

    it('lets a new version count, and leaves the lines of a patient alone', function (): void {
        $old = ($this->set)();
        $id = ($this->come)();
        ($this->do)($id, 'sets', ['form' => $old, 'key' => ($this->key)()]);
        ($this->as)(HOUR_DOCTOR)->post('/centre/first-hour/forms', ['kind' => 'set', 'replaces' => $old, 'name' => 'Chest', 'lines' => [['kind' => 'task', 'words' => 'New way']]]);
        expect(($this->page)($id)['sets'])->toHaveCount(1);
        $new = ($this->in)(fn (): string => HourForm::query()->whereNull('signed_at')->sole()->id);
        ($this->as)(HOUR_SECOND)->post("/centre/first-hour/forms/{$new}/sign", ['read' => true]);
        $p = ($this->page)($id);
        expect($p['tasks'])->toHaveCount(3)->and($p['sets'])->toHaveCount(1)->and($p['sets'][0]['id'])->toBe($new);
    });
});

describe('the card of the patient', function (): void {
    it('opens with the number and a reason in words, for one person and one hour, and the patient reads both', function (): void {
        $code = ($this->card)();
        $id = ($this->come)();
        $open = fn (array $more = [], string $by = HOUR_NURSE) => ($this->do)($id, 'card', ['code' => $code, 'reason' => 'silent', 'words' => 'Cannot speak, and we want to give something', ...$more], $by);
        $open(['words' => ''])->assertSessionHasErrors('words');
        $open(['reason' => 'curious'])->assertSessionHasErrors('reason');
        $open(['code' => '000000000000'])->assertSessionHas('message.kind', 'stopped');
        expect(CardLook::query()->count())->toBe(0);
        $open()->assertSessionHas('message.kind', 'done');
        $open();
        expect(CardLook::query()->count())->toBe(1)->and(($this->page)($id)['card']['allergies'])->toBe(['Penicillin'])->and(($this->page)($id, HOUR_DOCTOR)['card'])->toBeNull();
        // In the lines stands that it was read, and never what stands on it.
        $lines = ($this->in)(fn (): string => (string) json_encode(ArrivalLine::query()->get()->pluck('body')));
        expect($lines)->toContain('cannot answer')->not->toContain('Penicillin');
        $looks = app(Cards::class)->page(Account::forPhone(Phone::from(HOUR_PATIENT)))['people'][0]['looks'];
        expect($looks[0]['by'])->toBe('Grace, Hillside')->and($looks[0]['reason'])->toContain('Cannot speak, and we want to give something');
        expect(HqMessage::query()->where('template', 'card_opened')->count())->toBe(1);
        $this->travel(61)->minutes();
        expect(($this->page)($id)['card'])->toBeNull();
        $open()->assertSessionHas('message.kind', 'done');
        ($this->do)($id, 'off', ['why' => 'home'])->assertSessionHas('message.kind', 'done');
        expect(($this->page)($id)['card'])->toBeNull();
        $open()->assertSessionHas('message.kind', 'stopped');
    });

    it('tells the team what must not be given, and whom to ask before that', function (): void {
        $id = ($this->come)();
        ($this->do)($id, 'card', ['code' => ($this->card)(), 'reason' => 'silent', 'words' => 'Cannot speak now']);
        // A colleague reads that somebody has seen a card, and not what stands on it.
        $p = ($this->page)($id, HOUR_DOCTOR);
        expect($p['mustNot'])->toBe([])->and(collect($p['lines'])->firstWhere('kind', 'card')['by'])->toBe('Grace')->and(json_encode($p))->not->toContain('Penicillin');
        $key = ($this->key)();
        ($this->do)($id, 'must-not', ['words' => 'Penicillin', 'from' => 'card', 'key' => $key])->assertSessionHas('message.kind', 'done');
        ($this->do)($id, 'must-not', ['words' => 'Penicillin', 'from' => 'card', 'key' => $key]);
        expect(($this->page)($id, HOUR_DOCTOR)['mustNot'])->toHaveCount(1)->and(($this->page)($id, HOUR_DOCTOR)['mustNot'][0])->toMatchArray(['words' => 'Penicillin', 'from' => 'card', 'by' => 'Grace']);
        ($this->do)($id, "must-not/{$key}", ['why' => ''], HOUR_DOCTOR)->assertSessionHasErrors('why');
        ($this->do)(($this->come)(), "must-not/{$key}", ['why' => 'Wrong page'], HOUR_DOCTOR)->assertNotFound();
        ($this->do)($id, "must-not/{$key}", ['why' => 'Card of the sister'], HOUR_DOCTOR)->assertSessionHas('message.kind', 'done');
        $p = ($this->page)($id);
        expect($p['mustNot'])->toBe([])->and(array_column($p['lines'], 'kind'))->toContain('mustnot', 'notso');
    });

    it('does not open without a card, and a guess is stopped after a few tries', function (): void {
        ($this->card)();
        $id = ($this->come)();

        foreach (range(1, 5) as $i) {
            ($this->do)($id, 'card', ['code' => "00000000000{$i}", 'reason' => 'silent', 'words' => 'Guessing it'])->assertSessionHas('message.kind', 'stopped');
        }

        ($this->do)($id, 'card', ['code' => EmergencyCard::query()->sole()->code, 'reason' => 'silent', 'words' => 'Guessing it'])->assertSessionHas('message.kind', 'stopped');
        expect(CardLook::query()->count())->toBe(0)->and(collect(app('router')->getRoutes())->filter(fn ($r): bool => str_contains($r->uri(), 'without-card')))->toBeEmpty();
    });
});

describe('handing over', function (): void {
    beforeEach(function (): void {
        $this->hand = fn (string $id, array $more = [], string $by = HOUR_NURSE) => ($this->do)($id, 'handover', ['form' => null, 'fields' => ['1' => 'All is said'], 'stays' => true, 'key' => ($this->key)(), ...$more], $by);
        $this->take = fn (string $id, ?int $read = null, string $by = HOUR_DOCTOR) => ($this->do)($id, 'handover/take', ['read' => $read ?? ($this->page)($id, $by)['read']], $by);
    });

    it('goes to somebody else who has read the newest line', function (): void {
        $id = ($this->come)();
        ($this->take)($id)->assertSessionHas('message.kind', 'stopped');
        ($this->hand)($id)->assertSessionHas('message.kind', 'done');
        ($this->hand)($id)->assertSessionHas('message.kind', 'stopped');
        ($this->take)($id, null, HOUR_NURSE)->assertSessionHas('message.kind', 'stopped');
        $read = ($this->page)($id, HOUR_DOCTOR)['read'];
        ($this->do)($id, 'words', ['words' => 'Got worse', 'key' => ($this->key)()]);
        ($this->take)($id, $read)->assertSessionHas('message.kind', 'stopped');
        ($this->take)($id)->assertSessionHas('message.kind', 'done');
        ($this->take)($id, null, HOUR_SECOND)->assertSessionHas('message.kind', 'stopped');
        $p = ($this->page)($id);
        expect($p['with'])->toBe('Dr Botha')->and($p['state'])->toBe('on')->and($p['hands'][0]['taken']['by'])->toBe('Dr Botha');
        // The same rule stands in the database.
        ($this->hand)($id);
        expect(fn () => ($this->in)(fn () => DB::table('arrival_handovers')->whereNull('taken_at')->update(['taken_by' => DB::raw('made_by'), 'taken_at' => now()])))->toThrow(QueryException::class);
    });

    it('follows the order that the hospital has signed, and says what is empty', function (): void {
        $id = ($this->come)();
        $form = ($this->form)('handover', [['words' => 'What happened', 'must' => true, 'help' => 'and since when'], ['words' => 'What we gave', 'must' => false], ['words' => 'What waits', 'must' => true]]);
        // A page that was open before does not know the order.
        ($this->hand)($id)->assertSessionHasErrors('fields');
        ($this->hand)($id, ['form' => $form, 'fields' => ['1' => 'Pain since 8']])->assertSessionHasErrors('fields.3');
        ($this->hand)($id, ['form' => $form, 'fields' => ['1' => 'Pain since 8', '3' => 'Theatre'], 'stays' => false])->assertSessionHasErrors('goes');
        ($this->hand)($id, ['form' => $form, 'fields' => ['1' => 'Pain since 8', '3' => 'Theatre'], 'stays' => false, 'goes' => 'Theatre 2'])->assertSessionHas('message.kind', 'done');
        $h = ($this->page)($id)['hands'][0];
        expect(array_column($h['body'], 'title'))->toBe(['What happened', 'What we gave', 'What waits'])->and($h['body'][1]['words'])->toBe('');
        ($this->take)($id)->assertSessionHas('message.kind', 'done');
        $p = ($this->page)($id);
        expect($p['state'])->toBe('over')->and($p['ended']['words'])->toBe('Theatre 2')->and(($this->board)()['open'])->toBe([])->and(($this->board)()['done'])->toBe(1);
        // Over is over: nothing can be written any more.
        ($this->do)($id, 'words', ['words' => 'Later', 'key' => ($this->key)()])->assertSessionHas('message.kind', 'stopped');
    });

    it('waits until somebody has taken over from the crew', function (): void {
        $trip = ($this->trip)();
        ($this->as)(HOUR_NURSE)->post('/centre/first-hour/here', ['kind' => 'trip', 'id' => $trip->id, 'key' => ($this->key)()]);
        $id = ($this->in)(fn (): string => Arrival::query()->sole()->id);
        ($this->hand)($id);
        ($this->take)($id)->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'handover/back')->assertSessionHas('message.kind', 'done');
        ($this->do)($id, 'handover/back')->assertSessionHas('message.kind', 'stopped');
    });

    it('ends without a handover only when somebody has seen the open lines', function (): void {
        $id = ($this->come)();
        ($this->do)($id, 'sets', ['form' => ($this->set)(), 'key' => ($this->key)()]);
        ($this->do)($id, 'off', ['why' => 'home'])->assertSessionHasErrors('sure');
        ($this->do)($id, 'off', ['why' => 'out', 'sure' => true])->assertSessionHasErrors('words');
        ($this->do)($id, 'off', ['why' => 'out', 'sure' => true, 'words' => 'Dr Made Up, Big Hospital'])->assertSessionHas('message.kind', 'done');
        $p = ($this->page)($id);
        expect($p['ended'])->toMatchArray(['why' => 'Somebody outside took over', 'words' => 'Dr Made Up, Big Hospital'])->and($p['tasks'][0])->toMatchArray(['state' => 'open', 'late' => false]);
    });
});

it('keeps every line as it was written, and locked', function (): void {
    $id = ($this->come)(['what' => 'A secret reason']);
    ($this->do)($id, 'words', ['words' => 'A secret word', 'key' => ($this->key)()]);
    ($this->in)(function (): void {
        expect((string) json_encode([DB::table('arrivals')->get(), DB::table('arrival_lines')->get()]))->not->toContain('secret');
    });
    expect(fn () => ($this->in)(fn () => DB::table('arrival_lines')->update(['kind' => 'who'])))->toThrow(QueryException::class);
    expect(fn () => ($this->in)(fn () => DB::table('arrival_lines')->delete()))->toThrow(QueryException::class);
    expect(fn () => ($this->in)(fn () => DB::table('arrivals')->update(['came_at' => now()])))->toThrow(QueryException::class);
    // Another centre finds nothing.
    $second = openCentre('Riverside', '0821980031', 'hospital');
    app()->forgetScopedInstances();
    expect(app(CentreContext::class)->run($second->id, fn (): int => Arrival::query()->count() + ArrivalTask::query()->count() + ArrivalHandover::query()->count() + AmbulanceLink::query()->count()))->toBe(0);
});
