<?php

declare(strict_types=1);

use App\Access\Ability;
use App\Activity\Activity;
use App\Apps\LookAround;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Diary\Visit;
use App\Diary\WorkHours;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Messages\Messenger;
use App\Moving\ColumnGuess;
use App\Moving\ImportBook;
use App\Moving\ImportRow;
use App\Moving\ListReader;
use App\Moving\PatientImport;
use App\Moving\PersonReader;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Service;
use App\Refusal;
use App\Start\CentreStart;
use App\Start\StartReport;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const S_OWNER = '0821422001';
const S_DESK = '0821422002';
const S_DOCTOR = '0821422003';

/** Made-up people only. */
const S_LIST = "Name;Surname;DOB;Gender;ID No;Cell;Scheme;Member No;File No;Diagnosis\n"
    ."Nomsa;Adams;13/02/1984;F;;0721422101;Discovery Health;40001;A1;SECRET\n"
    ."Pieter;van der Merwe;1/07/1962;M;;721422102;;;A2;SECRET\n"
    ."Zanele;Dube;17/04/1991;F;;;;;A3;SECRET\n"
    ."Zanelle;Dube;17/04/1991;F;;;;;A4;SECRET\n"
    .";Mokoena;05/05/2001;F;;;;;A5;SECRET\n"
    ."Thabang;Molefe;31/02/2001;M;;;;;A6;SECRET\n";

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-08-02 10:00', new DateTimeZone('Africa/Johannesburg')));
    config(['queue.default' => 'sync']);
    $this->centre = openCentre('Sunrise', S_OWNER);
    $this->turn = function (array $keys = ['start-guide', 'import', 'practice']): void {
        Update::query()->delete();
        array_map(fn (string $k) => Update::query()->create(['key' => $k, 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]), $keys);
        app()->forgetScopedInstances();
    };
    ($this->turn)();
    $this->in = function (Closure $work, ?Centre $c = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($c ?? $this->centre)->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->oldest()->firstOrFail();

        foreach ([[S_DESK, 'receptionist'], [S_DOCTOR, 'doctor-and-solo-gp']] as [$phone, $role]) {
            app(Team::class)->invite(Phone::from($phone), "P {$phone}", [$role], $owner);
        }

        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
    });
    $this->as = fn (string $phone = S_OWNER): object => at($this, $phone, $this->centre);
    $this->props = fn (TestResponse $r): array => $r->assertOk()->viewData('page')['props'];
    $this->send = fn (string $list = S_LIST, string $phone = S_OWNER, array $more = []): TestResponse => ($this->as)($phone)->post('/centre/import', ['key' => (string) str()->uuid(), 'file' => UploadedFile::fake()->createWithContent('old.csv', $list), 'may' => true, ...$more]);
    $this->list = fn (): PatientImport => ($this->in)(fn (): PatientImport => PatientImport::query()->latest()->firstOrFail());
    $this->checked = function (string $list = S_LIST, string $order = 'dmy'): PatientImport {
        ($this->send)($list)->assertSessionHasNoErrors();
        $import = ($this->list)();
        ($this->as)()->post("/centre/import/{$import->id}/columns", ['fields' => $import->fields, 'order' => $order])->assertSessionHasNoErrors()->assertRedirect();

        return ($this->list)();
    };
    $this->states = fn (): array => ($this->in)(fn (): array => ImportRow::query()->orderBy('line')->pluck('state', 'line')->all());
    $this->patients = fn (): int => ($this->in)(fn (): int => Patient::query()->count());
    $this->practice = fn (): Centre => Centre::query()->where(['practice_of' => $this->centre->id, 'status' => 'practice'])->firstOrFail();
    // The session stays in this test from here on.
    $this->enter = fn (string $phone = S_OWNER) => ($this->as)($phone)->post('/practice/enter')->assertRedirect('/centre/practice');
});

/* ---------- Old list: reading ---------- */

it('reads a list whatever stands between the columns, and refuses what it cannot read', function (): void {
    $read = app(ListReader::class);
    expect($read->read("\xEF\xBB\xBFName,Surname\r\n\"Adams, N\",X\r\n\r\nB,Y\r\n")['lines'])->toBe([2 => ['Adams, N', 'X'], 4 => ['B', 'Y']])
        ->and($read->read("Name\tSurname\nZo\xEB\tY")['lines'][2][0])->toBe('Zoë')
        ->and($read->read("\xFF\xFE".mb_convert_encoding("Name;Van\nZoë;Y", 'UTF-16LE'))['lines'][2])->toBe(['Zoë', 'Y']);

    foreach (["PK\x03\x04zip", 'only one', "Name,Surname\n", '', "Name,Surname\n".str_repeat("A,B\n", 5001)] as $bad) {
        expect(fn () => $read->read($bad))->toThrow(Refusal::class);
    }
});

it('guesses the columns by their names, and the way a day is written only when the days say so', function (): void {
    $guess = app(ColumnGuess::class);
    expect($guess->fields(['Name', 'Surname', 'DOB', 'Gender', 'ID No', 'Cell', 'Colour']))->toBe(['first_name', 'last_name', 'birth_date', 'sex', 'id_number', 'phone', null])
        ->and($guess->order(['13/02/1984', '01/02/1990'])['order'])->toBe('dmy')->and($guess->order(['13/02/1984'])['sure'])->toBeTrue()
        ->and($guess->order(['02/13/1984'])['order'])->toBe('mdy')->and($guess->order(['1984-02-13'])['order'])->toBe('ymd')
        ->and($guess->order(['03/04/1980'])['sure'])->toBeFalse();
});

it('reads one person by the same rules as the desk', function (array $cells, array $wrong, array $has): void {
    $fields = ['full_name', 'birth_date', 'sex', 'id_number', 'phone', 'scheme', 'member'];
    $r = app(PersonReader::class)->read($cells, $fields, 'dmy', '2027-08-02', 'ZA');
    expect($r['wrong'])->toBe($wrong)->and(array_intersect_key($r['person'], $has))->toBe($has);
})->with([
    'a name with van der' => [['Mr Pieter van der Merwe', '1 Jul 1962', 'man', '', '', '', ''], [], ['first' => 'Pieter', 'last' => 'van der Merwe', 'born' => '1962-07-01', 'sex' => 'male']],
    'last name first, Excel cut the zero of the phone' => [['Khumalo, Sipho', '19850412', 'M', '', '82 123 4567', '', ''], [], ['first' => 'Sipho', 'last' => 'Khumalo', 'phone' => '+27821234567']],
    'two numbers for the year' => [['A B', '01/02/27', 'F', '', '', '', ''], ['The birth date cannot be read, or lies in the future.'], []],
    'a day that does not exist' => [['A B', '31/02/2001', 'F', '', '', '', ''], ['The birth date cannot be read, or lies in the future.'], []],
    'a wrong ID number' => [['A B', '01/02/2001', 'F', '1234567890123', '', '', ''], ['The ID number has a mistake.'], []],
    'a wrong phone is left out' => [['A B', '01/02/2001', 'F', '', '12', 'GEMS', '77'], [], ['phone' => null, 'aid' => ['scheme' => 'GEMS', 'plan' => '', 'member' => '77', 'dependant' => '']]],
]);

/* ---------- Old list: from the file to the patients ---------- */

it('shows mistakes and doubles first, saves after a person has looked, and keeps nothing of the file', function (): void {
    ($this->in)(fn () => app(PatientBook::class)->register(new PatientDetails('Nomsa', 'Adams', '1984-02-13', 'female', 'none', null, null, 'cash', null, null), [], 1, StaffMember::query()->oldest()->firstOrFail()));
    $import = ($this->checked)();
    expect($import->state)->toBe('look')->and(($this->patients)())->toBe(1)
        ->and(($this->states)())->toBe([2 => 'maybe', 3 => 'ok', 4 => 'ok', 5 => 'maybe', 6 => 'error', 7 => 'error']);
    // Locked: the lines cannot be read in the database.
    expect(json_encode(($this->in)(fn (): array => DB::table('patient_import_rows')->get()->all())))->not->toContain('Merwe');
    $page = ($this->props)(($this->as)()->get("/centre/import/{$import->id}?only=maybe"));
    expect($page['file']['counts'])->toMatchArray(['ok' => 2, 'maybe' => 2, 'error' => 2])->and(json_encode($page))->not->toContain('SECRET');
    $problems = ($this->as)()->get("/centre/import/{$import->id}/problems")->assertOk()->getContent();
    expect($problems)->toContain('The first name is missing.')->not->toContain('Mokoena')->not->toContain('SECRET');
    $double = ($this->in)(fn (): string => ImportRow::query()->where('line', 5)->firstOrFail()->id);
    ($this->as)()->post("/centre/import/{$import->id}/save", ['take' => [$double]])->assertSessionHasNoErrors();
    $import = ($this->list)();
    expect($import->state)->toBe('done')->and($import->columns)->toBeNull()->and(($this->patients)())->toBe(4)
        ->and(($this->in)(fn (): int => ImportRow::query()->whereNotNull('raw')->orWhereNotNull('person')->count()))->toBe(0);
    $pieter = ($this->in)(fn (): Patient => Patient::query()->get()->firstOrFail(fn (Patient $p): bool => $p->first_name === 'Pieter'));
    // Nobody has asked him about messages.
    expect($pieter->old_number)->toBe('A2')->and($pieter->messages)->toBeNull();
    // Found by the number of the old system.
    expect(collect(($this->props)(($this->as)()->withSession(['find' => 'A2'])->get('/centre/patients'))['patients'])->pluck('id')->all())->toBe([$pieter->id]);
    expect(($this->in)(fn (): array => Activity::query()->where('action', 'like', 'import.%')->pluck('action')->sort()->values()->all()))->toBe(['import.read', 'import.saved']);
    ($this->as)()->post("/centre/import/{$import->id}/save", ['all' => true])->assertSessionHas('message.kind', 'stopped');
});

it('takes a list back, but never a patient whom somebody has used or changed', function (): void {
    $import = ($this->checked)();
    ($this->as)()->post("/centre/import/{$import->id}/save", ['all' => true]);
    expect(($this->patients)())->toBe(4);
    $this->travel(5)->minutes();
    ($this->in)(function (): void {
        $all = Patient::query()->get()->keyBy('first_name');
        $service = Service::create(['name' => 'Visit', 'kind' => 'treatment', 'vat_kind' => 'exempt', 'minutes' => 30, 'offered' => true]);
        Visit::create(['patient_id' => $all['Nomsa']->id, 'staff_member_id' => StaffMember::query()->oldest()->firstOrFail()->id, 'service_id' => $service->id, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addMinutes(30), 'key' => (string) str()->uuid()]);
        $all['Pieter']->update(['first_name' => 'Piet']);
    });
    ($this->as)()->post("/centre/import/{$import->id}/undo")->assertSessionHas('message.title', '2 files are taken back');
    expect(($this->patients)())->toBe(2)->and(($this->list)()->state)->toBe('undone');
    $this->travel(20)->days();
    $again = ($this->checked)("Name,Surname,DOB,Gender\nNew,Person,13/02/1990,F");
    ($this->as)()->post("/centre/import/{$again->id}/save");
    $this->travel(15)->days();
    ($this->as)()->post("/centre/import/{$again->id}/undo")->assertSessionHas('message.kind', 'stopped');
});

it('counts the same ID number twice as one person, also when the zero in front is gone', function (): void {
    $import = ($this->checked)("Name,Surname,DOB,ID No\nSipho,Khumalo,,8001015009087\nS,Khumalo,,8001015009087\nLindi,Zuma,20/02/2000,0002200800083\nLindi,Zuma,20/02/2000,2200800083");
    $states = ($this->states)();
    expect($states[2])->toBe('ok')->and($states[3])->toBe('same')->and($import->state)->toBe('look');
});

it('throws away what nobody finished, and allows one open list only', function (): void {
    ($this->send)();
    ($this->send)()->assertSessionHas('message.kind', 'stopped');
    ($this->as)()->post('/centre/import/'.($this->list)()->id.'/throw')->assertSessionHas('message.kind', 'done');
    expect(($this->list)()->state)->toBe('thrown');
    $import = ($this->checked)();
    $this->travel(73)->hours();
    $this->artisan('starts:watch')->assertSuccessful();
    expect(($this->list)()->state)->toBe('thrown')->and(($this->in)(fn (): int => ImportRow::query()->whereNotNull('person')->count()))->toBe(0)->and(($this->patients)())->toBe(0);
});

it('checks and saves 2,000 lines in the time of a cup of tea', function (): void {
    $list = "Name,Surname,DOB,Gender\n";

    for ($i = 0; $i < 2000; $i++) {
        $list .= 'Person'.chr(97 + $i % 26).chr(97 + intdiv($i, 26) % 26).',Made'.chr(97 + intdiv($i, 676)).chr(97 + $i % 23).','.sprintf('%02d/%02d/%04d', 1 + $i % 28, 1 + $i % 12, 1930 + $i % 90).",F\n";
    }

    $from = microtime(true);
    $import = ($this->checked)($list);
    ($this->as)()->post("/centre/import/{$import->id}/save", ['all' => true]);
    expect(($this->patients)())->toBe(2000)->and(microtime(true) - $from)->toBeLessThan(120);
});

it('asks for the tick, the needed columns and the right person', function (): void {
    ($this->send)(more: ['may' => false])->assertSessionHasErrors('may');
    ($this->send)(phone: S_DESK)->assertForbidden();
    ($this->send)();
    $import = ($this->list)();
    ($this->as)()->post("/centre/import/{$import->id}/columns", ['fields' => ['first_name', 'first_name'], 'order' => 'dmy'])->assertSessionHasErrors('fields');
    ($this->as)()->post("/centre/import/{$import->id}/columns", ['fields' => ['first_name', 'last_name'], 'order' => 'dmy'])->assertSessionHasErrors('fields');
    ($this->as)()->post("/centre/import/{$import->id}/columns", ['fields' => ['first_name', 'illness'], 'order' => 'dmy'])->assertSessionHasErrors();
    ($this->as)(S_DOCTOR)->get("/centre/import/{$import->id}")->assertForbidden();
    $other = openCentre('Other', '0821422009');
    at($this, '0821422009', $other)->get("/centre/import/{$import->id}")->assertNotFound();
});

/* ---------- Practice ---------- */

it('lets a team practise in a centre of its own, and nothing reaches the real one or a real person', function (): void {
    ($this->enter)(S_DESK);
    $practice = ($this->practice)();
    $home = ($this->props)($this->get('/centre'));
    expect($home['practising'])->toBeTrue()->and($home['guide'])->toBeNull()->and($home['centre']['name'])->toStartWith('Practice: ');
    $this->get('/centre/practice')->assertOk();
    $this->get('/centre/patients')->assertOk();
    $this->post('/centre/patients', ['first_name' => 'Test', 'last_name' => 'Person', 'birth_date' => '1990-02-13', 'sex' => 'female', 'id_kind' => 'none', 'phone' => '0721422199', 'payer' => 'cash', 'messages' => 'yes', 'seconds' => 30])->assertSessionHasNoErrors();
    expect(($this->patients)())->toBe(0);
    // Whatever is sent there, is only written down.
    $message = ($this->in)(fn (): CentreMessage => app(Messenger::class)->toPatient('time_free', ['centre' => 'X', 'day' => 'Monday', 'time' => '10:00'], Patient::query()->whereNotNull('phone')->latest()->firstOrFail()), $practice);
    expect($message->state)->toBe('test')->and($message->reason)->toStartWith('Practice');
    $this->post('/practice/leave')->assertRedirect('/centre');
    expect(($this->props)($this->get('/centre'))['practising'])->toBeFalse();
});

it('closes what reaches real people, and keeps practice out of every list', function (): void {
    ($this->enter)();
    $practice = ($this->practice)();

    foreach (['/centre/import', '/centre/start', '/centre/safety', '/centre/work', '/centre/package', '/centre/online'] as $path) {
        $this->get($path)->assertRedirect('/centre/practice');
    }

    foreach (['/centre/team', '/centre/settings', '/centre/store'] as $path) {
        expect($this->get($path)->status())->toBeIn([302, 403, 404]);
    }

    ($this->in)(function (): void {
        $owner = StaffMember::query()->where('account_id', Account::forPhone(Phone::from(S_OWNER))->id)->firstOrFail();
        expect($owner->may(Ability::ManageTeam))->toBeFalse()->and($owner->may(Ability::RegisterPatients))->toBeTrue()
            ->and(Patient::query()->whereNotNull('phone')->count())->toBe(0);
    }, $practice);
    // The apps, the other sign-in, HQ and the commands do not know it.
    expect(app(StartReport::class)->board()['rows'])->toHaveCount(1);
    expect(json_encode(($this->props)(at($this, '0820000001')->get('/hq'))))->not->toContain('Practice: ');
    at($this, S_OWNER, $practice)->get('/centre')->assertRedirect();
    $phone = phoneOf(S_OWNER);
    expect(json_encode($this->withHeaders($phone)->getJson('/api/v1/me')->json()))->not->toContain('Practice: ');
});

it('gives the ticks by itself, and begins anew by throwing the key away', function (): void {
    ($this->enter)(S_DESK);
    $first = ($this->practice)();
    ($this->in)(fn () => app(PatientBook::class)->register(new PatientDetails('Made', 'Up', '1984-02-13', 'female', 'none', null, null, 'cash', null, null), [], 1, StaffMember::query()->where('account_id', Account::forPhone(Phone::from(S_DESK))->id)->firstOrFail()), $first);
    $page = ($this->props)($this->get('/centre/practice'))['page'];
    expect(collect($page['tasks'])->where('mine', true)->pluck('key')->all())->toBe(['register'])->and($page['people'][0]['done'])->toBe(1);

    foreach (range(1, 5) as $i) {
        $this->post('/practice/fresh')->assertRedirect('/centre/practice');
    }

    expect($first->refresh()->status)->toBe('retired')->and($first->locked_key)->toBe('')->and(($this->practice)()->id)->not->toBe($first->id);
    $this->post('/practice/fresh')->assertSessionHas('message.kind', 'stopped');
});

it('takes practice away from somebody who left the team', function (): void {
    ($this->enter)(S_DESK);
    ($this->in)(fn () => StaffMember::query()->where('account_id', Account::forPhone(Phone::from(S_DESK))->id)->update(['status' => 'stopped']));
    $this->post('/practice/fresh')->assertNotFound();
    expect($this->get('/centre/patients')->status())->not->toBe(200);
});

/* ---------- Setup guide and HQ ---------- */

it('sees by itself which steps are done, and what was done stays done', function (): void {
    $guide = fn (): array => ($this->props)(($this->as)()->get('/centre/start'))['guide'];
    $g = $guide();
    expect($g['of'])->toBe(9)->and($g['next']['key'])->toBe('prices')->and($g['ready'])->toBeFalse();
    ($this->as)()->post('/centre/start/messages', ['skip' => true])->assertSessionHas('message.kind', 'done');
    ($this->as)()->post('/centre/start/prices', ['skip' => true])->assertSessionHas('message.kind', 'stopped');
    expect(collect($guide()['steps'])->firstWhere('key', 'messages')['skipped'])->toBeTrue();
    ($this->as)(S_DESK)->get('/centre/start')->assertForbidden();
    expect(($this->props)(($this->as)(S_DESK)->get('/centre'))['guide'])->toBeNull()->and(($this->props)(($this->as)()->get('/centre'))['guide']['next']['key'])->toBe('prices');
    CentreStart::query()->whereKey($this->centre->id)->update(['done' => json_encode(['team', 'prices', 'address', 'hours', 'practice', 'patients', 'visit', 'seen'])]);
    expect($guide()['ready'])->toBeTrue()->and(($this->props)(($this->as)()->get('/centre'))['guide'])->toBeNull();
});

it('shows HQ who stands still and where, and nothing of the patients', function (): void {
    $hq = fn (): object => at($this, '0820000001');
    $this->artisan('starts:watch')->assertSuccessful();
    expect(($this->props)($hq()->get('/hq/starts'))['openStarts'])->toBe(0);
    $this->travel(6)->days();
    $page = ($this->props)($hq()->get('/hq/starts'));
    expect($page['openStarts'])->toBe(1)->and($page['board']['rows'][0])->toMatchArray(['stuck' => true, 'step' => 'Set your prices', 'quiet' => 6])->and($page['board']['where'])->toBe([['name' => 'Set your prices', 'value' => 1]]);
    $hq()->post("/hq/starts/{$this->centre->id}", ['note' => 'Helps on Friday', 'next' => now()->addDays(2)->toDateString()])->assertSessionHas('message.kind', 'done');
    expect(($this->props)($hq()->get('/hq/starts'))['openStarts'])->toBe(0);
    $this->travel(2)->days();
    expect(($this->props)($hq()->get('/hq/starts'))['board']['rows'][0]['late'])->toBeTrue();
    $hq()->post("/hq/starts/{$this->centre->id}", ['next' => '2020-01-01'])->assertSessionHasErrors('next');
    ($this->as)()->get('/hq/starts')->assertNotFound();
});

/* ---------- Switches and the door for looking around ---------- */

it('is not there while the switches are off', function (): void {
    ($this->turn)([]);

    foreach (['/centre/start', '/centre/practice', '/centre/import'] as $path) {
        ($this->as)()->get($path)->assertNotFound();
    }

    ($this->as)()->post('/practice/enter')->assertNotFound();
    expect(($this->props)(($this->as)()->get('/centre')))->toMatchArray(['guide' => null, 'practising' => false]);
});

it('has a door without a code only on the system for looking around', function (): void {
    $this->postJson('/api/v1/look-around', ['app' => 'patient'])->assertNotFound();
    config(['platform.look_around' => true, 'platform.demo' => false]);
    $this->postJson('/api/v1/look-around', ['app' => 'patient'])->assertNotFound();
    config(['platform.demo' => true]);
    app()['env'] = 'production';
    expect(LookAround::isOpen())->toBeFalse();
    app()['env'] = 'testing';
    $this->postJson('/api/v1/look-around', ['app' => 'vendor'])->assertUnprocessable();
    $token = $this->postJson('/api/v1/look-around', ['app' => 'patient'])->assertOk()->json('token');
    $this->withToken($token)->getJson('/api/v1/me/people')->assertOk();
    app('auth')->forgetGuards();
    $crew = $this->postJson('/api/v1/look-around', ['app' => 'delivery'])->assertOk()->json('token');
    app()->forgetScopedInstances();
    app('auth')->forgetGuards();
    $this->withToken($crew)->getJson('/api/v1/crew')->assertOk()->assertJsonCount(1, 'places');
});

it('has hours for practice from the first minute', function (): void {
    ($this->enter)(S_DOCTOR);
    expect(($this->in)(fn (): int => WorkHours::query()->count(), ($this->practice)()))->toBeGreaterThan(0)
        ->and(($this->in)(fn (): int => app(ImportBook::class)->forgetOld()))->toBe(0);
});
