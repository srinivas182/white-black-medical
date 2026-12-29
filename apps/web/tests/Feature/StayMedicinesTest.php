<?php

declare(strict_types=1);

use App\Bills\BillSettings;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Connections\CentreConnection;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Privacy\MyData;
use App\Scripts\Seal;
use App\StayMedicines\HomeMedicine;
use App\StayMedicines\MedicineAnswer;
use App\StayMedicines\MedicineList;
use App\StayMedicines\MedicineOrder;
use App\StayMedicines\MedicineRiskRule;
use App\StayMedicines\MedicineTalk;
use App\StayMedicines\OrderDesk;
use App\StayMedicines\StayMedicine;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\StayForm;
use App\Wards\StayPlan;
use App\Wards\Ward;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const MED_OWNER = '0821990001';
const MED_NURSE = '0821990002';
const MED_PHARM = '0821990003';
const MED_DESK = '0821990004';
const MED_DOCTOR = '0821990005';
const MED_PATIENT = '0821990006';
const MED_OTHER = '0821990007';
const MED_SECOND = '0821990008';
const MED_LINE = ['name' => 'Testacillin', 'strength' => '500 mg', 'form' => 'capsule', 'amount' => '1 capsule', 'way' => 'mouth', 'schedule' => '4', 'kind' => 'times', 'at' => ['20:00', '08:00'], 'from' => '2027-09-20', 'until' => null];

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-20 08:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', MED_OWNER, 'hospital');

    foreach (['wards', 'ward-round', 'stay-medicines'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[MED_NURSE, 'Grace', ['ward-nurse']], [MED_PHARM, 'Palesa', ['hospital-pharmacist']], [MED_DESK, 'Rita', ['receptionist']], [MED_DOCTOR, 'Dr Zulu', ['ward-doctor']], [MED_SECOND, 'Dr Naidoo', ['ward-doctor']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        BillSettings::current()->fill(['address' => "1 Made Up Street\nSoweto"])->save();
        [$a, $b] = [Ward::create(['name' => 'Ward A'])->id, Ward::create(['name' => 'Ward B'])->id];
        $this->wardB = Bed::create(['ward_id' => $b, 'name' => '9'])->id;

        foreach ([['Nomvula', '1983-02-25', MED_PATIENT], ['Sipho', '1950-02-20', null]] as $i => [$first, $born, $phone]) {
            $p = app(PatientBook::class)->register(new PatientDetails($first, 'Dube', $born, 'female', 'none', null, $phone === null ? null : (string) Phone::from($phone), 'cash', null, $phone === null ? null : 'yes'), [], 40, $owner)->id;
            $stay = Stay::create(['number' => $i + 1, 'patient_id' => $p, 'why' => 'A secret reason', 'state' => 'in', 'asked_by' => $owner->id, 'asked_at' => now()->subDay(), 'in_at' => now()->subDay(), 'key' => (string) str()->uuid()])->id;
            BedTime::create(['stay_id' => $stay, 'patient_id' => $p, 'bed_id' => Bed::create(['ward_id' => $a, 'name' => (string) ($i + 1)])->id, 'from_at' => now()->subDay(), 'given_by' => $owner->id]);
            [$this->{$first}, $this->{"file{$first}"}] = [$stay, $p];
        }

        Patient::query()->update(['unchecked' => false]);
        $plan = StayPlan::create(['patient_id' => $this->fileNomvula, 'stay_id' => $this->Nomvula, 'state' => 'here', 'day' => now()->toDateString(), 'nights' => 2, 'made_by' => $owner->id, 'why' => 'x', 'key' => (string) str()->uuid()]);
        StayForm::query()->updateOrCreate(['plan_id' => $plan->id], ['health' => ['medicines' => "Exampril 10 mg, one in the morning\nInvental", 'allergies' => 'Samplofen', 'more' => ''], 'about' => ['callName' => 'x', 'callPhone' => '0', 'callWho' => '', 'food' => '', 'help' => ''], 'filled_at' => now()]);
    });
    $self = Account::forPhone(Phone::from(MED_PATIENT))->people()->firstOrCreate(['relation' => 'self'], ['first_name' => 'Nomvula', 'last_name' => 'Dube', 'birth_date' => '1983-02-25']);
    $this->link = CareLink::create(['person_id' => $self->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $this->fileNomvula, 'checked_at' => now(), 'sees_all' => true])->id;
    $this->key = fn (): string => (string) str()->uuid();
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/beds/medicines');
    $this->post = fn (string $by, string $path, array $said = []) => ($this->as)($by)->post("/centre/stays/{$this->Nomvula}/medicines{$path}", ['key' => ($this->key)(), ...$said]);
    $this->ready = function (string $by = MED_DOCTOR): void {
        ($this->as)($by)->putJson('/centre/scripts/me', ['qualification' => 'MBChB', 'registration' => 'MP 0123456', 'practice' => '', 'credential' => 'dr-test'])->assertOk();
    };
    $this->sign = fn (array $line = [], array $more = [], string $by = MED_DOCTOR) => ($this->as)($by)->postJson("/centre/stays/{$this->Nomvula}/medicines", ['lines' => [[...MED_LINE, ...$line]], 'replaces' => null, 'allergies' => 'Asked, none known', 'way' => 'paper', 'reasons' => [], 'sure' => true, 'key' => ($this->key)(), ...$more]);
    $this->sheet = fn (string $by = MED_PHARM): array => ($this->as)($by)->get("/centre/stays/{$this->Nomvula}/medicines")->assertOk()->viewData('page')['props']['sheet'];
    $this->board = fn (string $by = MED_PHARM): array => ($this->as)($by)->get('/centre/beds/medicines')->assertOk()->viewData('page')['props']['board'];
    $this->row = fn (): array => collect(($this->board)()['rows'])->firstWhere('id', $this->Nomvula);
    $this->mine = fn (): array => at($this, MED_PATIENT)->get('/me/stay/medicines')->assertOk()->viewData('page')['props']['page']['rows'];
    $this->points = ['name' => 'Who first', 'source' => 'Made-up paper of the hospital, version 1', 'first' => 5, 'parts' => [['kind' => 'words', 'points' => 4, 'words' => 'testa, other'], ['kind' => 'many', 'points' => 2, 'from' => 2], ['kind' => 'list', 'points' => 1]]];
});

it('is gone when it is off, also on the phone of the patient', function (string $key): void {
    Update::query()->where('key', $key)->delete();
    app()->forgetScopedInstances();
    ($this->as)(MED_PHARM)->get('/centre/beds/medicines')->assertNotFound();
    ($this->as)(MED_DOCTOR)->get("/centre/stays/{$this->Nomvula}/medicines")->assertNotFound();
    ($this->sign)()->assertNotFound();
    expect(($this->mine)())->toBe([]);
})->with([OrderDesk::UPDATE, 'ward-round']);

it('gives each person only the own part', function (): void {
    ($this->ready)();
    ($this->as)(MED_DESK)->get('/centre/beds/medicines')->assertForbidden();
    ($this->sign)(by: MED_NURSE)->assertForbidden();
    ($this->sign)(by: MED_PHARM)->assertForbidden();
    ($this->sign)()->assertOk();
    $id = ($this->sheet)(MED_NURSE)['medicines'][0]['id'];
    ($this->post)(MED_NURSE, "/{$id}/talks", ['kind' => 'fine'])->assertForbidden();
    ($this->post)(MED_DOCTOR, "/{$id}/talks", ['kind' => 'fine'])->assertForbidden();
    ($this->post)(MED_PHARM, "/{$id}/stop", ['words' => 'Not needed'])->assertForbidden();
    ($this->post)(MED_NURSE, '/lists', ['lines' => []])->assertForbidden();
    ($this->as)(MED_PHARM)->get('/centre/beds/medicines')->assertDontSee('secret reason');
    ($this->as)(MED_NURSE)->get("/centre/stays/{$this->Nomvula}/medicines/paper")->assertOk();
});

describe('signing', function (): void {
    it('needs the numbers of the doctor, a second look and complete lines', function (): void {
        ($this->sign)()->assertJsonPath('message.kind', 'stopped');
        ($this->ready)();
        ($this->sign)(more: ['sure' => false])->assertJsonValidationErrors('sure');
        expect(($this->in)(fn (): int => MedicineOrder::query()->count()))->toBe(0);
        ($this->sign)()->assertJsonPath('message.kind', 'done');
        $m = ($this->sheet)()['medicines'][0];
        expect($m)->toMatchArray(['name' => 'Testacillin', 'by' => 'Dr Zulu', 'state' => 'new', 'signed' => ['way' => 'paper', 'by' => null, 'fits' => true]])->and($m['hours']['at'])->toBe(['08:00', '20:00']);
    });

    it('refuses what is missing', function (array $line, string $field): void {
        ($this->ready)();
        ($this->sign)($line)->assertJsonValidationErrors("lines.0.{$field}");
    })->with([
        'no time' => [['at' => []], 'at'], 'two times for once' => [['kind' => 'once'], 'at'], 'needed for what' => [['kind' => 'need', 'most' => 4], 'why'], 'needed without a limit' => [['kind' => 'need', 'why' => 'Pain'], 'most'],
        'yesterday' => [['from' => '2027-09-19'], 'from'], 'ends before it begins' => [['from' => '2027-09-22', 'until' => '2027-09-21'], 'until'], 'schedule 6 only in figures' => [['schedule' => '6'], 'spelled'], 'an unknown way' => [['way' => 'rocket'], 'way'],
    ]);

    it('compares words with the allergies, also with those that somebody wrote elsewhere, and with the list', function (): void {
        ($this->ready)();
        $said = ($this->sign)(['name' => 'Samplofen'])->assertJsonPath('signed', null)->json('warnings');
        expect($said)->toHaveCount(1)->and($said[0]['kind'])->toBe('allergy');
        ($this->sign)(['name' => 'Samplofen'], ['reasons' => [$said[0]['id'] => 'Talked with the patient, it was another one']])->assertJsonPath('message.kind', 'done');
        expect(($this->sheet)()['medicines'][0]['same'])->toBe(['samplofen'])->and(($this->row)()['allergy'])->toBeTrue();
        expect(($this->sign)(['name' => 'Samplofen forte'])->json('warnings.*.kind'))->toContain('double');
    });

    it('counts two taps once, and is never changed, also not in the database', function (): void {
        ($this->ready)();
        $key = ($this->key)();
        ($this->sign)(more: ['key' => $key])->assertOk();
        ($this->sign)(more: ['key' => $key])->assertOk();
        ($this->in)(function (): void {
            expect(StayMedicine::query()->count())->toBe(1);

            foreach (["update stay_medicines set from_day = '2020-01-01'", "update medicine_orders set signed = 'service'", 'delete from stay_medicines', 'delete from medicine_talks', "update medicine_answers set answer = 'go'"] as $sql) {
                expect(fn () => DB::transaction(fn () => DB::statement($sql)))->toThrow(QueryException::class);
            }
        });
        expect(($this->in)(fn () => DB::table('stay_medicines')->value('details')))->not->toContain('Testacillin');
    });

    it('is checked by us when a signature service signs, and says when it is only practice', function (): void {
        ($this->ready)();
        ($this->sign)(more: ['way' => 'service', 'pin' => '1234'])->assertJsonPath('message.kind', 'stopped');
        ($this->in)(fn () => CentreConnection::create(['kind' => 'sign', 'service' => 'test', 'keys' => ['word' => 'yes'], 'test_ok' => true, 'tested_at' => now()]));
        ($this->sign)(more: ['way' => 'service', 'pin' => '1234'])->assertJsonPath('message.kind', 'done');
        expect(($this->sheet)()['medicines'][0]['signed'])->toMatchArray(['way' => 'practice', 'fits' => true]);
        $o = ($this->in)(fn (): array => [($o = MedicineOrder::query()->sole())->document, $o->seal]);
        expect(Seal::look($o[0], $o[1])['fits'])->toBeTrue()->and(Seal::look(str_replace('1 capsule', '9 capsule', $o[0]), $o[1])['fits'])->toBeFalse();
    });

    it('changes only with a new line, and stops with a reason', function (): void {
        ($this->ready)();
        ($this->sign)();
        $old = ($this->sheet)()['medicines'][0]['id'];
        ($this->post)(MED_PHARM, "/{$old}/talks", ['kind' => 'fine'])->assertSessionHas('message.kind', 'done');
        ($this->sign)(['amount' => '2 capsules'], ['replaces' => $old])->assertJsonPath('message.kind', 'done');
        $s = ($this->sheet)();
        expect($s['medicines'])->toHaveCount(1)->and($s['medicines'][0])->toMatchArray(['amount' => '2 capsules', 'before' => true, 'state' => 'new'])->and($s['before'][0]['end']['words'])->toContain('Changed');
        ($this->sign)(['amount' => '3 capsules'], ['replaces' => $old])->assertJsonPath('message.kind', 'stopped');
        $new = $s['medicines'][0]['id'];
        ($this->post)(MED_DOCTOR, "/{$new}/stop", ['words' => ''])->assertSessionHasErrors('words');
        ($this->post)(MED_DOCTOR, "/{$new}/stop", ['words' => 'Not needed any more'])->assertSessionHas('message.kind', 'done');
        ($this->post)(MED_DOCTOR, "/{$new}/stop", ['words' => 'Not needed any more'])->assertSessionHas('message.kind', 'stopped');
        expect(($this->sheet)()['medicines'])->toBe([]);
    });

    it('ends by itself after the last day, and "once" is one day', function (): void {
        ($this->ready)();
        ($this->sign)(['kind' => 'once', 'at' => ['10:00']]);
        ($this->sign)(['name' => 'Invental', 'until' => '2027-09-21']);
        expect(($this->sheet)()['medicines'])->toHaveCount(2);
        $this->travel(1)->days();
        expect(($this->sheet)()['medicines'])->toHaveCount(1);
        $this->travel(1)->days();
        expect(($this->sheet)()['medicines'])->toBe([])->and(($this->sheet)()['before'])->toHaveCount(2);
    });

    it('is stopped when a colleague has signed in the same moment, because the warnings were about another list', function (): void {
        ($this->ready)();
        ($this->sign)();
        $done = false;
        DB::listen(function (QueryExecuted $q) use (&$done): void {
            // We hold the lock now. This line came in just before.
            if (! $done && str_contains($q->sql, 'pg_advisory_xact_lock') && str_starts_with((string) $q->bindings[0], 'medicine:')) {
                $done = true;
                $old = StayMedicine::query()->sole();
                StayMedicine::create([...$old->only(['stay_id', 'patient_id', 'made_by', 'order_id', 'details', 'from_day']), 'key' => (string) str()->uuid()]);
            }
        });
        ($this->sign)(['name' => 'Invental'])->assertJsonPath('message.kind', 'stopped');
        expect($done)->toBeTrue()->and(($this->sheet)()['medicines'])->toHaveCount(1);
    });

    it('is not possible after the stay', function (): void {
        ($this->ready)();
        ($this->in)(fn () => Stay::query()->whereKey($this->Nomvula)->update(['state' => 'gone', 'ended_at' => now()]));
        ($this->sign)()->assertJsonPath('message.kind', 'stopped');
    });
});

describe('the pharmacist', function (): void {
    beforeEach(function (): void {
        ($this->ready)();
        ($this->sign)();
        $this->id = ($this->sheet)()['medicines'][0]['id'];
        $this->talk = fn (): array => ($this->sheet)()['medicines'][0]['talks'][0];
        $this->state = fn (): string => ($this->sheet)()['medicines'][0]['state'];
    });

    it('asks, the doctor answers, and somebody looks once more', function (): void {
        ($this->post)(MED_PHARM, "/{$this->id}/talks", ['kind' => 'ask'])->assertSessionHasErrors('words');
        ($this->post)(MED_PHARM, "/{$this->id}/talks", ['kind' => 'ask', 'words' => 'Is this meant for the evening too?'])->assertSessionHas('message.kind', 'done');
        ($this->post)(MED_PHARM, "/{$this->id}/talks", ['kind' => 'stop', 'words' => 'Again'])->assertSessionHas('message.kind', 'stopped');
        expect(($this->state)())->toBe('ask')->and(($this->row)())->toMatchArray(['asks' => 1, 'open' => 0])->and(($this->board)(MED_DOCTOR)['rows'][0]['mine'] + ($this->board)(MED_DOCTOR)['rows'][1]['mine'])->toBe(1);
        $talk = ($this->talk)()['id'];
        ($this->post)(MED_PHARM, "/talks/{$talk}/said", ['words' => 'Yes'])->assertForbidden();
        ($this->post)(MED_DOCTOR, "/talks/{$talk}/said", ['words' => 'Yes, both times'])->assertSessionHas('message.kind', 'done');
        ($this->post)(MED_SECOND, "/talks/{$talk}/said", ['words' => 'No'])->assertSessionHas('message.kind', 'stopped');
        expect(($this->state)())->toBe('again');
        ($this->post)(MED_PHARM, "/{$this->id}/talks", ['kind' => 'fine']);
        expect(($this->state)())->toBe('fine');
    });

    it('proposes a dose only with a source, and nothing changes until a doctor has signed', function (): void {
        ($this->post)(MED_PHARM, "/{$this->id}/talks", ['kind' => 'dose', 'words' => '1 capsule, once a day'])->assertSessionHasErrors('source');
        ($this->post)(MED_PHARM, "/{$this->id}/talks", ['kind' => 'dose', 'words' => '1 capsule, once a day', 'source' => 'Made-up book, page 12']);
        $talk = ($this->talk)();
        expect($talk)->toMatchArray(['kind' => 'dose', 'source' => 'Made-up book, page 12', 'end' => null])->and(($this->sheet)()['medicines'][0]['amount'])->toBe('1 capsule');
        // "Yes" without a signature is not possible.
        ($this->post)(MED_DOCTOR, "/talks/{$talk['id']}/said", ['words' => 'Yes'])->assertSessionHas('message.kind', 'stopped');
        ($this->sign)(['at' => ['08:00']], ['replaces' => $this->id])->assertJsonPath('message.kind', 'done');
        $s = ($this->sheet)();
        expect($s['medicines'][0])->toMatchArray(['state' => 'new'])->and($s['before'][0]['talks'][0]['end'])->toMatchArray(['as' => 'done', 'by' => 'Dr Zulu']);
    });

    it('hears "no" with a reason, and can take a question back', function (): void {
        ($this->post)(MED_PHARM, "/{$this->id}/talks", ['kind' => 'stop', 'words' => 'Is it still needed?']);
        ($this->post)(MED_DOCTOR, "/talks/{$this->talk->__invoke()['id']}/no", ['words' => 'Two more days'])->assertSessionHas('message.kind', 'done');
        expect(($this->talk)()['end'])->toMatchArray(['as' => 'no', 'words' => 'Two more days']);
        ($this->post)(MED_PHARM, "/{$this->id}/talks", ['kind' => 'ask', 'words' => 'And after that?']);
        ($this->post)(MED_PHARM, "/{$this->id}/talks", ['kind' => 'fine']);
        expect(($this->state)())->toBe('fine')->and(($this->in)(fn (): int => MedicineTalk::query()->where('kind', '<>', 'fine')->whereNull('end_at')->count()))->toBe(0);
    });

    it('never looks at the own signature', function (): void {
        ($this->in)(fn () => StaffMember::query()->get()->firstWhere('name', 'Dr Zulu')->update(['roles' => ['ward-doctor', 'hospital-pharmacist']]));
        ($this->post)(MED_DOCTOR, "/{$this->id}/talks", ['kind' => 'fine'])->assertSessionHas('message.kind', 'stopped');
    });

    it('works with the care app too', function (): void {
        ($this->as)(MED_PHARM)->postJson("/centre/stays/{$this->Nomvula}/medicines/{$this->id}/talks", ['kind' => 'fine', 'key' => ($this->key)()])->assertOk()->assertJsonPath('message.kind', 'done');
        ($this->as)(MED_PHARM)->getJson('/centre/beds/medicines')->assertOk()->assertJsonPath('page.rows.0.medicines', 1);
    });
});

describe('who first', function (): void {
    it('has no points of ours: without a signed list the oldest stands first', function (): void {
        ($this->ready)();
        ($this->sign)();
        expect(($this->board)()['rule'])->toBeNull()->and(($this->row)())->toMatchArray(['risk' => null, 'first' => false, 'open' => 1]);
    });

    it('counts the points of the hospital after a second person has signed, and says why', function (): void {
        ($this->ready)();
        ($this->sign)();
        ($this->as)(MED_NURSE)->post('/centre/beds/medicines/points', $this->points)->assertForbidden();
        ($this->as)(MED_PHARM)->post('/centre/beds/medicines/points', $this->points)->assertSessionHas('message.kind', 'done');
        $id = ($this->in)(fn (): string => MedicineRiskRule::query()->sole()->id);
        ($this->as)(MED_PHARM)->post("/centre/beds/medicines/points/{$id}/sign", ['as' => 'Head of pharmacy', 'read' => true])->assertSessionHas('message.kind', 'stopped');
        expect(($this->row)()['risk'])->toBeNull();
        ($this->as)(MED_DOCTOR)->post("/centre/beds/medicines/points/{$id}/sign", ['as' => 'Clinical lead', 'read' => true])->assertSessionHas('message.kind', 'done');
        expect(($this->row)())->toMatchArray(['first' => true, 'risk' => ['points' => 5, 'why' => [['words' => 'On your list: Testacillin', 'points' => 4], ['words' => 'The list from home is not compared yet', 'points' => 1]]]]);
        ($this->sign)(['name' => 'Invental']);
        expect(($this->row)()['risk']['points'])->toBe(7);
        ($this->as)(MED_PHARM)->post("/centre/beds/medicines/points/{$id}/off")->assertSessionHas('message.kind', 'done');
        expect(($this->board)()['rule'])->toBeNull();
    });

    it('wants a number and words where they are needed', function (): void {
        ($this->as)(MED_PHARM)->post('/centre/beds/medicines/points', [...$this->points, 'parts' => [['kind' => 'many', 'points' => 2]]])->assertSessionHasErrors('parts.0.from');
        ($this->as)(MED_PHARM)->post('/centre/beds/medicines/points', [...$this->points, 'parts' => [['kind' => 'words', 'points' => 2, 'words' => ' , ']]])->assertSessionHasErrors('parts.0.words');
    });
});

describe('both lists', function (): void {
    beforeEach(function (): void {
        ($this->ready)();
        $this->homes = fn (string $name, string $by = MED_NURSE) => ($this->post)($by, '/home', ['name' => $name, 'strength' => '10 mg', 'how' => '1 in the morning', 'source' => 'box']);
        $this->pairs = fn (): array => array_map(fn (array $r): array => [$r['home']['name'] ?? null, $r['medicine'], $r['answer']['is'] ?? null], ($this->sheet)()['rows']);
        $this->doctor = ($this->in)(fn (): string => StaffMember::query()->get()->firstWhere('name', 'Dr Zulu')->id);
    });

    it('shows what was written at home, and takes nothing over by itself', function (): void {
        $s = ($this->sheet)();
        expect(array_column($s['told'], 'words'))->toBe(['Exampril 10 mg, one in the morning', 'Invental'])->and($s['rows'])->toBe([])->and($s['needs'])->toBe('in');
        ($this->homes)('Exampril');
        expect(array_column(($this->sheet)()['told'], 'words'))->toBe(['Invental']);
    });

    it('puts the same words side by side, and wants an answer of a doctor for each line', function (): void {
        ($this->homes)('Exampril');
        ($this->homes)('Invental');
        ($this->sign)(['name' => 'Exampril']);
        ($this->sign)();
        [$a, $b] = array_column(($this->sheet)()['medicines'], 'id');
        expect(($this->pairs)())->toBe([['Exampril', $a, null], ['Invental', null, null], [null, $b, null]]);
        $rows = ($this->sheet)()['rows'];
        $say = fn (string $by, array $said) => ($this->post)($by, '/answers', ['phase' => 'in', ...$said]);
        $say(MED_PHARM, ['home' => $rows[0]['home']['id'], 'medicine' => $a, 'answer' => 'go'])->assertSessionHasErrors('doctor');
        $say(MED_PHARM, ['home' => $rows[0]['home']['id'], 'medicine' => $a, 'answer' => 'go', 'doctor' => $this->doctor])->assertSessionHas('message.kind', 'done');
        $say(MED_DOCTOR, ['home' => $rows[1]['home']['id'], 'answer' => 'stopped'])->assertSessionHasErrors('words');
        $say(MED_DOCTOR, ['home' => $rows[1]['home']['id'], 'answer' => 'go'])->assertSessionHasErrors('answer');
        $say(MED_DOCTOR, ['home' => $rows[1]['home']['id'], 'answer' => 'stopped', 'words' => 'Paused for the operation']);
        ($this->post)(MED_PHARM, '/compared', ['source' => 'box'])->assertSessionHas('message.kind', 'stopped');
        $say(MED_DOCTOR, ['medicine' => $b, 'answer' => 'new', 'words' => 'Infection']);
        ($this->post)(MED_PHARM, '/compared', ['source' => 'box'])->assertSessionHas('message.kind', 'done');
        expect(($this->sheet)()['compared'][0])->toMatchArray(['moment' => 'in', 'lines' => 3, 'differences' => 2, 'by' => 'Palesa'])->and(($this->row)()['needs'])->toBeNull();
        // Changed later: this line is open again.
        ($this->sign)(['name' => 'Exampril', 'amount' => '2'], ['replaces' => $a]);
        expect(collect(($this->sheet)()['rows'])->whereNull('answer'))->toHaveCount(1);
    });

    it('does not take an empty list for "takes nothing"', function (): void {
        ($this->post)(MED_PHARM, '/compared', ['source' => 'patient'])->assertSessionHasErrors('nothing');
        ($this->post)(MED_PHARM, '/compared', ['source' => 'patient', 'nothing' => true])->assertSessionHas('message.kind', 'done');
        ($this->post)(MED_PHARM, '/compared', ['source' => 'patient', 'nothing' => true])->assertSessionHas('message.kind', 'stopped');
    });

    it('wants it again on another ward, and before going home', function (): void {
        ($this->post)(MED_PHARM, '/compared', ['source' => 'patient', 'nothing' => true]);
        ($this->in)(function (): void {
            BedTime::query()->where('stay_id', $this->Nomvula)->update(['until_at' => now()]);
            BedTime::create(['stay_id' => $this->Nomvula, 'patient_id' => $this->fileNomvula, 'bed_id' => $this->wardB, 'from_at' => now(), 'given_by' => $this->doctor]);
        });
        expect(($this->row)()['needs'])->toBe('move');
        ($this->post)(MED_PHARM, '/compared', ['source' => 'patient', 'nothing' => true]);
        expect(($this->row)()['needs'])->toBeNull();
        $this->travel(1)->hours();
        ($this->in)(fn () => Stay::query()->whereKey($this->Nomvula)->update(['ready_at' => now()]));
        expect(($this->row)()['needs'])->toBe('out');
    });

    it('crosses out what was wrong, and it stays readable', function (): void {
        ($this->homes)('Examplix');
        $id = ($this->sheet)()['rows'][0]['home']['id'];
        ($this->post)(MED_NURSE, "/home/{$id}/gone", ['words' => 'Belongs to her sister'])->assertSessionHas('message.kind', 'done');
        expect(($this->sheet)()['rows'])->toBe([])->and(($this->sheet)()['gone'][0])->toMatchArray(['name' => 'Examplix', 'why' => 'Belongs to her sister']);
    });

    it('goes to the phone only when a person has released every line, in words for the patient', function (): void {
        ($this->sign)();
        expect(($this->mine)())->toBe([]);
        $m = ($this->sheet)()['medicines'][0]['id'];
        $line = ['home' => null, 'medicine' => $m, 'how' => '1 in the morning and 1 in the evening', 'for' => 'Against the infection'];
        ($this->post)(MED_PHARM, '/lists', ['lines' => [$line]])->assertSessionHasErrors('read');
        ($this->post)(MED_PHARM, '/lists', ['lines' => [[...$line, 'how' => '']], 'read' => true])->assertSessionHasErrors('lines.0.how');
        ($this->post)(MED_PHARM, '/lists', ['lines' => [$line], 'read' => true])->assertSessionHas('message.kind', 'done');
        $row = ($this->mine)()[0];
        expect($row['list'])->toMatchArray(['kind' => 'now', 'by' => 'Palesa', 'old' => false, 'lines' => [['state' => 'now', 'name' => 'Testacillin 500 mg', 'how' => '1 in the morning and 1 in the evening', 'for' => 'Against the infection']]]);
        expect(at($this, MED_PATIENT)->get('/me')->viewData('page')['props']['medicineLists'])->toBe(1);
        $this->travel(1)->minutes();
        ($this->sign)(['name' => 'Invental']);
        expect(($this->mine)()[0]['list']['old'])->toBeTrue();
        // One line is missing: somebody signed it in between.
        ($this->post)(MED_PHARM, '/lists', ['lines' => [$line], 'read' => true])->assertSessionHas('message.kind', 'stopped');
        ($this->post)(MED_PHARM, "/lists/{$row['list']['id']}/back")->assertSessionHas('message.kind', 'done');
        expect(($this->mine)())->toBe([]);
    });

    it('makes the list for home from the answers of the doctor, with what to stop', function (): void {
        ($this->homes)('Exampril');
        ($this->homes)('Invental');
        ($this->sign)();
        ($this->in)(fn () => Stay::query()->whereKey($this->Nomvula)->update(['ready_at' => now()]));
        $answer = function (string $phase): void {
            foreach (($this->sheet)()['rows'] as $r) {
                $first = ($r['home']['name'] ?? '') === 'Exampril';
                ($this->post)(MED_DOCTOR, '/answers', ['phase' => $phase, 'home' => $r['home']['id'] ?? null, 'medicine' => $r['medicine'], 'answer' => $r['home'] === null ? 'new' : ($first && $phase === 'out' ? 'go' : 'stopped'), 'words' => 'Made-up reason'])->assertSessionHas('message.kind', 'done');
            }

            ($this->post)(MED_PHARM, '/compared', ['source' => 'box'])->assertSessionHas('message.kind', 'done');
        };
        $answer('in');
        expect(($this->sheet)()['needs'])->toBe('out')->and(($this->sheet)()['draft']['kind'])->toBe('now');
        $answer('out');
        $draft = ($this->sheet)()['draft'];
        expect($draft['kind'])->toBe('home')->and(array_column($draft['lines'], 'state', 'name'))->toBe(['Exampril 10 mg' => 'go', 'Invental 10 mg' => 'stopped', 'Testacillin 500 mg' => 'new']);
        $lines = array_map(fn (array $l): array => ['home' => $l['home'], 'medicine' => $l['medicine'], 'how' => $l['state'] === 'stopped' ? '' : 'One in the morning', 'for' => 'Made-up words', 'stopped' => $l['state'] === 'stopped'], $draft['lines']);
        ($this->post)(MED_DOCTOR, '/lists', ['lines' => $lines, 'read' => true])->assertSessionHas('message.kind', 'done');
        ($this->in)(fn () => Stay::query()->whereKey($this->Nomvula)->update(['state' => 'gone', 'ended_at' => now()]));
        $row = ($this->mine)()[0];
        expect($row['inside'])->toBeFalse()->and($row['list']['kind'])->toBe('home')->and($row['list']['lines'][1])->toMatchArray(['state' => 'stopped', 'how' => '']);
    });
});

it('shows a list to nobody else, and puts it into "my data"', function (): void {
    ($this->ready)();
    ($this->sign)();
    ($this->post)(MED_PHARM, '/lists', ['lines' => [['home' => null, 'medicine' => ($this->sheet)()['medicines'][0]['id'], 'how' => 'One each time', 'for' => 'Against the infection']], 'read' => true]);
    Account::forPhone(Phone::from(MED_OTHER));
    expect(at($this, MED_OTHER)->get('/me/stay/medicines')->viewData('page')['props']['page']['rows'])->toBe([]);
    $data = app(MyData::class)->collect(Account::forPhone(Phone::from(MED_PATIENT)));
    expect($data['medicine_lists_of_a_stay'][0])->toMatchArray(['for' => 'in hospital', 'released_by' => 'Palesa']);
    CareLink::query()->whereKey($this->link)->update(['sees_all' => false]);
    expect(($this->mine)())->toBe([]);
});

it('keeps two hospitals apart', function (): void {
    ($this->ready)();
    ($this->sign)();
    ($this->post)(MED_NURSE, '/home', ['name' => 'Exampril', 'source' => 'box']);
    $other = openCentre('Valley', MED_OTHER, 'hospital');
    assert($other instanceof Centre);
    app()->forgetScopedInstances();
    app(CentreContext::class)->run($other->id, function (): void {
        expect([MedicineOrder::query()->count(), StayMedicine::query()->count(), HomeMedicine::query()->count(), MedicineAnswer::query()->count(), MedicineList::query()->count()])->toBe([0, 0, 0, 0, 0]);
    });
});
