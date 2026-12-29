<?php

declare(strict_types=1);

use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\HospitalDay\FoodRule;
use App\Identity\Phone;
use App\MedicineRound\MedicineGive;
use App\MedicineRound\MedicineRoundRule;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Shelf\ShelfBook;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfPlace;
use App\Shelf\ShelfStock;
use App\StayMedicines\MedicineOrder;
use App\StayMedicines\StayMedicine;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\AdmissionDesk;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\StayForm;
use App\Wards\StayPlan;
use App\Wards\Ward;
use App\Wards\WardAccessRule;
use App\WardStock\StockUse;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const GIVE_OWNER = '0821980001';
const GIVE_PHARMACY = '0821980002';
const GIVE_NURSE = '0821980003';
const GIVE_SISTER = '0821980004';
const GIVE_DOCTOR = '0821980005';
const GIVE_DESK = '0821980006';
const GIVE_BOX = '010600123456789917280630'.'10B1';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-20 08:10', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', GIVE_OWNER, 'hospital');

    foreach (['shelf', 'wards', 'ward-round', 'ward-nurse', 'hospital-day', 'admissions', 'stay-medicines', 'ward-stock', 'ward-scans', 'medicine-round'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $this->key = fn (): string => (string) str()->uuid();
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[GIVE_PHARMACY, 'Palesa', ['hospital-pharmacist', 'stock-and-dispensary']], [GIVE_NURSE, 'Grace', ['ward-nurse']], [GIVE_SISTER, 'Lindi', ['ward-nurse']], [GIVE_DOCTOR, 'Dr Zulu', ['ward-doctor']], [GIVE_DESK, 'Rita', ['receptionist']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        [$this->doctor, $keeper] = [StaffMember::query()->get()->firstWhere('name', 'Dr Zulu'), StaffMember::query()->get()->firstWhere('name', 'Palesa')];
        $ward = Ward::create(['name' => 'Ward A'])->id;
        $this->patient = app(PatientBook::class)->register(new PatientDetails('Nomvula', 'Dube', '1983-02-25', 'female', 'none', null, null, 'cash', null, null), [], 40, $owner)->id;
        Patient::query()->update(['unchecked' => false]);
        $this->stay = Stay::create(['number' => 1, 'patient_id' => $this->patient, 'why' => 'A secret reason', 'state' => 'in', 'asked_by' => $owner->id, 'asked_at' => now()->subDays(3), 'in_at' => now()->subDays(3), 'key' => ($this->key)()])->id;
        BedTime::create(['stay_id' => $this->stay, 'patient_id' => $this->patient, 'bed_id' => Bed::create(['ward_id' => $ward, 'name' => '1'])->id, 'from_at' => now()->subDays(3), 'given_by' => $owner->id]);
        $desk = app(AdmissionDesk::class);
        $of = $desk->open(null, $this->stay);
        $this->bandCode = $desk->band($of->id, ['unknown' => false, 'name' => true, 'born' => '1983-02-25', 'document' => 'id', 'told' => 'patient', 'words' => null, 'why' => null], ($this->key)(), $owner)->code;
        $item = ShelfItem::create(['name' => 'Exampril', 'strength' => '10 mg', 'unit' => 'tablets', 'schedule' => '3', 'book' => false, 'least' => 0, 'code' => '06001234567899']);
        app(ShelfBook::class)->put($item, 'Main shelf', 'B1', '2028-06-30', 30, 'Maker', null, ($this->key)(), Country::of($this->centre->country), $keeper);
        $this->cupboard = ShelfPlace::create(['name' => 'Trolley', 'ward_id' => $ward])->id;
        app(ShelfBook::class)->oneByOne();
        $there = app(ShelfBook::class)->at($item, $this->cupboard, 'B1', '2028-06-30');
        app(ShelfBook::class)->move($there, 'here', 10, $keeper, ($this->key)());
        $this->stock = $there->id;
        $this->line = function (string $name, array $hours, array $more = [], int $hoursAgo = 48): string {
            $order = MedicineOrder::query()->where('stay_id', $this->stay)->first() ?? MedicineOrder::create(['stay_id' => $this->stay, 'patient_id' => $this->patient, 'key' => ($this->key)(), 'made_by' => $this->doctor->id, 'document' => 'Made up', 'signed' => 'paper', 'seal' => null]);
            $m = new StayMedicine(['stay_id' => $this->stay, 'patient_id' => $this->patient, 'key' => ($this->key)(), 'made_by' => $this->doctor->id, 'order_id' => $order->id, 'from_day' => now()->subHours($hoursAgo)->toDateString(),
                'details' => ['name' => $name, 'strength' => '10 mg', 'form' => 'tablet', 'amount' => '1 tablet', 'spelled' => '', 'way' => 'mouth', 'schedule' => '3', 'words' => '', ...$more, 'hours' => ['kind' => 'times', 'at' => [], 'why' => '', 'most' => null, 'gap' => null, ...$hours]]]);
            $m->created_at = now()->subHours($hoursAgo);
            $m->save();

            return $m->id;
        };
        $this->morning = ($this->line)('Exampril', ['at' => ['08:00', '20:00']]);
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/beds/medicine-round');
    $this->scan = function (string $code, string $by = GIVE_NURSE): string {
        $key = ($this->key)();
        ($this->as)($by)->postJson('/centre/beds/scan', ['code' => $code, 'stay' => $code === $this->bandCode ? null : $this->stay, 'key' => $key])->assertOk();

        return $key;
    };
    $this->scans = fn (string $by = GIVE_NURSE): array => ['band' => ($this->scan)($this->bandCode, $by), 'box' => ($this->scan)(GIVE_BOX, $by)];
    $this->write = fn (array $more = [], string $by = GIVE_NURSE) => ($this->as)($by)->post("/centre/stays/{$this->stay}/give", ['medicine' => $this->morning, 'due' => '2027-09-20T08:00', 'kind' => 'given', 'key' => ($this->key)(), ...$more]);
    $this->step = fn (string $id, string $step, array $said = [], string $by = GIVE_NURSE) => ($this->as)($by)->post("/centre/stays/{$this->stay}/give/{$id}/{$step}", $said);
    $this->sheet = fn (string $by = GIVE_NURSE): array => ($this->as)($by)->get("/centre/stays/{$this->stay}/give")->assertOk()->viewData('page')['props']['sheet'];
    $this->board = fn (string $by = GIVE_NURSE): array => ($this->as)($by)->get('/centre/beds/medicine-round')->assertOk()->viewData('page')['props']['round'];
    $this->last = fn (): MedicineGive => ($this->in)(fn (): MedicineGive => MedicineGive::query()->orderByDesc('created_at')->orderByDesc('id')->firstOrFail());
    $this->noScan = ['reasons' => ['scan' => 'The scanner is broken']];
    $this->rule = function (array $said): void {
        ($this->as)(GIVE_PHARMACY)->post('/centre/beds/medicine-round/rule', ['source' => 'Made-up paper, version 1', 'schedules' => [], 'key' => ($this->key)(), ...$said])->assertSessionHas('message.kind', 'done');
        $id = ($this->in)(fn (): string => MedicineRoundRule::query()->whereNull('signed_at')->sole()->id);
        ($this->as)(GIVE_DOCTOR)->post("/centre/beds/medicine-round/rule/{$id}/sign")->assertSessionHas('message.kind', 'done');
    };
});

it('is gone when it is off, or when something it needs is off', function (string $key): void {
    Update::query()->whereKey($key)->delete();
    app()->forgetScopedInstances();
    ($this->as)(GIVE_NURSE)->get('/centre/beds/medicine-round')->assertNotFound();
    ($this->as)(GIVE_NURSE)->get("/centre/stays/{$this->stay}/give")->assertNotFound();
    ($this->write)()->assertNotFound();
})->with(['wards', 'stay-medicines', 'medicine-round']);

it('gives each person only the own part', function (): void {
    ($this->as)(GIVE_DESK)->get('/centre/beds/medicine-round')->assertForbidden();
    ($this->as)(GIVE_PHARMACY)->get('/centre/beds/medicine-round')->assertOk();
    ($this->write)(by: GIVE_PHARMACY)->assertForbidden();
    ($this->as)(GIVE_NURSE)->post('/centre/beds/medicine-round/rule', [])->assertForbidden();
});

describe('the times', function (): void {
    it('are the signed ones, each with one answer', function (): void {
        $slots = ($this->sheet)()['lines'][0]['slots'];
        expect(array_map(fn (array $s): array => [$s['due'], $s['state']], $slots))->toBe([['2027-09-19T20:00', 'due'], ['2027-09-20T08:00', 'due'], ['2027-09-20T20:00', 'soon']]);
        ($this->write)([...($this->scans)()])->assertRedirect("/centre/stays/{$this->stay}/give")->assertSessionHas('message.kind', 'done');
        ($this->write)([...($this->scans)()])->assertSessionHas('message.kind', 'stopped');
        ($this->write)(['due' => '2027-09-20T09:00'])->assertSessionHas('message.kind', 'stopped');
        ($this->write)(['due' => '2027-09-21T08:00'])->assertSessionHas('message.kind', 'stopped');
        $g = ($this->last)();
        expect($g)->toMatchArray(['kind' => 'given', 'band' => true, 'box' => true, 'batch' => 'B1', 'reasons' => null])->and($g->done_at)->not->toBeNull()->and(($this->sheet)()['lines'][0]['slots'][1]['state'])->toBe('given');
    });

    it('do not begin before the line was signed, and end when it is stopped', function (): void {
        $id = ($this->in)(fn (): string => ($this->line)('Demozol', ['at' => ['06:00', '10:00', '14:00']], hoursAgo: 0));
        $of = fn (): array => array_column(collect(($this->sheet)()['lines'])->firstWhere('id', $id)['slots'] ?? [], 'due');
        expect($of())->toBe(['2027-09-20T10:00', '2027-09-20T14:00']);
        $this->travel(3)->hours();
        ($this->in)(fn () => StayMedicine::query()->whereKey($id)->update(['stopped_at' => now(), 'stopped_by' => $this->doctor->id]));
        expect(array_column(($this->sheet)()['loose'], 'due'))->toBe(['2027-09-20T10:00']);
        ($this->write)(['medicine' => $id, 'due' => '2027-09-20T10:00', ...$this->noScan])->assertSessionHas('message.kind', 'stopped');
        ($this->write)(['medicine' => $id, 'due' => '2027-09-20T10:00', 'kind' => 'not', 'why' => 'away', 'at' => '2027-09-20T10:05', 'reasons' => ['after' => 'Forgotten to write']])->assertSessionHas('message.kind', 'done');
    });

    it('are late or missed only by the signed rule of the hospital', function (): void {
        ($this->rule)(['late' => 5, 'missed' => 60, 'early' => 30]);
        expect(array_column(($this->sheet)()['lines'][0]['slots'], 'state'))->toBe(['missed', 'late', 'soon']);
        $this->travel(700)->minutes();
        expect(($this->sheet)()['lines'][0]['slots'][2]['state'])->toBe('due');
        ($this->as)(GIVE_PHARMACY)->post('/centre/beds/medicine-round/rule', ['source' => 'x', 'late' => 60, 'missed' => 30, 'schedules' => ['9'], 'key' => ($this->key)()])->assertSessionHasErrors(['source', 'schedules.0']);
        ($this->as)(GIVE_PHARMACY)->post('/centre/beds/medicine-round/rule', ['source' => 'xxx', 'late' => 60, 'missed' => 30, 'schedules' => [], 'key' => ($this->key)()])->assertSessionHasErrors('missed');
    });
});

describe('what is in the way', function (): void {
    it('wants words without both scans, and does not believe a scan of somebody else', function (): void {
        ($this->write)()->assertSessionHasErrors('reasons.scan');
        ($this->write)(['band' => ($this->scan)($this->bandCode)])->assertSessionHasErrors('reasons.scan');
        ($this->write)([...($this->scans)(GIVE_SISTER)])->assertSessionHasErrors('reasons.scan');
        $scans = ($this->scans)();
        $this->travel(31)->minutes();
        ($this->write)([...$scans])->assertSessionHasErrors('reasons.scan');
        ($this->write)($this->noScan)->assertSessionHas('message.kind', 'done');
        expect((array) ($this->sheet)()['gives'][0]['reasons'])->toBe(['scan' => 'The scanner is broken'])->and(($this->sheet)()['gives'][0]['scanned'])->toBeFalse()->and(($this->board)()['day'])->toMatchArray(['given' => 1, 'scanned' => 0]);
    });

    it('asks no words for a scan when scanning is off', function (): void {
        Update::query()->whereKey('ward-scans')->delete();
        app()->forgetScopedInstances();
        ($this->write)()->assertSessionHas('message.kind', 'done');
    });

    it('wants words for a box that fits another line', function (): void {
        $id = ($this->in)(fn (): string => ($this->line)('Demozol', ['at' => ['08:00']]));
        ($this->write)(['medicine' => $id, ...($this->scans)()])->assertSessionHasErrors('reasons.scan');
    });

    it('wants words when it is too early, for an allergy, and for nothing by mouth', function (): void {
        ($this->write)(['due' => '2027-09-20T20:00', ...($this->scans)()])->assertSessionHasErrors('reasons.early');
        ($this->in)(function (): void {
            $plan = StayPlan::create(['patient_id' => $this->patient, 'stay_id' => $this->stay, 'state' => 'here', 'day' => now()->toDateString(), 'nights' => 2, 'made_by' => $this->doctor->id, 'why' => 'x', 'key' => ($this->key)()]);
            StayForm::query()->updateOrCreate(['plan_id' => $plan->id], ['health' => ['medicines' => '', 'allergies' => 'Exampril gives a rash', 'more' => ''], 'about' => ['callName' => 'x', 'callPhone' => '0', 'callWho' => '', 'food' => '', 'help' => ''], 'filled_at' => now()]);
            FoodRule::create(['stay_id' => $this->stay, 'patient_id' => $this->patient, 'key' => ($this->key)(), 'eats' => false, 'made_by' => $this->doctor->id]);
        });
        expect(($this->sheet)()['lines'][0]['inTheWay'])->toBe(['allergy', 'mouth']);
        $scans = ($this->scans)();
        ($this->write)([...$scans])->assertSessionHasErrors('reasons.allergy');
        ($this->write)([...$scans, 'reasons' => ['allergy' => 'Dr Zulu knows it, was mild']])->assertSessionHasErrors('reasons.mouth');
        ($this->write)([...$scans, 'reasons' => ['allergy' => 'Dr Zulu knows it, was mild', 'mouth' => 'Dr Zulu, with a sip of water']])->assertSessionHas('message.kind', 'done');
        // To say that it was not given needs none of it.
        ($this->write)(['due' => '2027-09-19T20:00', 'kind' => 'not', 'why' => 'mouth'])->assertSessionHas('message.kind', 'done');
    });

    it('stops at an open question of the pharmacist', function (): void {
        ($this->as)(GIVE_PHARMACY)->post("/centre/stays/{$this->stay}/medicines/{$this->morning}/talks", ['kind' => 'dose', 'words' => 'Less?', 'source' => 'Made-up book', 'key' => ($this->key)()]);
        expect(($this->sheet)()['lines'][0]['closed'])->toBe('asked')->and(($this->board)()['rows'][0]['slots'][0]['closed'])->toBe('asked');
        ($this->write)($this->noScan)->assertSessionHas('message.kind', 'stopped');
        ($this->write)(['kind' => 'not', 'why' => 'doctor', 'words' => 'We wait for the doctor'])->assertSessionHas('message.kind', 'done');
    });
});

describe('only when needed', function (): void {
    beforeEach(function (): void {
        $this->pain = ($this->in)(fn (): string => ($this->line)('Samplofen', ['kind' => 'need', 'why' => 'for pain', 'most' => 2, 'gap' => 4]));
        $this->need = fn () => ($this->write)(['medicine' => $this->pain, 'due' => null, ...$this->noScan]);
        $this->info = fn (): array => collect(($this->sheet)()['lines'])->firstWhere('id', $this->pain)['need'];
    });

    it('counts what the doctor signed: the hours between, and the most in a day', function (): void {
        expect(($this->info)())->toBe(['given' => 0, 'most' => 2, 'last' => null, 'next' => null]);
        ($this->need)()->assertSessionHas('message.kind', 'done');
        ($this->need)()->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, '12:10'));
        $this->travel(4)->hours();
        $this->travel(1)->minutes();
        ($this->need)()->assertSessionHas('message.kind', 'done');
        $this->travel(5)->hours();
        ($this->need)()->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, '08:10'));
        expect(($this->info)())->toMatchArray(['given' => 2, 'next' => '2027-09-21 08:10']);
    });

    it('counts a changed line together with the one before, and not what was taken back', function (): void {
        ($this->need)();
        $first = ($this->last)()->id;
        $new = ($this->in)(function (): string {
            $old = StayMedicine::query()->whereKey($this->pain)->sole();
            $old->update(['stopped_at' => now(), 'stopped_by' => $this->doctor->id]);

            return StayMedicine::create([...$old->only(['stay_id', 'patient_id', 'made_by', 'order_id', 'details', 'from_day']), 'replaces_id' => $old->id, 'key' => ($this->key)()])->id;
        });
        $again = fn () => ($this->write)(['medicine' => $new, 'due' => null, ...$this->noScan]);
        $again()->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, '12:10'));
        ($this->step)($first, 'undo', ['words' => ''])->assertSessionHasErrors('words');
        ($this->step)($first, 'undo', ['words' => 'Wrong patient'])->assertSessionHas('message.kind', 'done');
        ($this->step)($first, 'undo', ['words' => 'Wrong patient'])->assertSessionHas('message.kind', 'stopped');
        $again()->assertSessionHas('message.kind', 'done');
    });
});

describe('two people', function (): void {
    beforeEach(fn () => ($this->rule)(['schedules' => ['3'], 'words' => 'insul, exam']));

    it('look before it is given, never the same person twice', function (): void {
        ($this->write)([...($this->scans)()])->assertSessionHas('message.title', 'It is prepared');
        $id = ($this->last)()->id;
        expect(($this->sheet)()['lines'][0]['slots'][1]['state'])->toBe('ready')->and(($this->board)(GIVE_SISTER)['ready'][0])->toMatchArray(['mine' => false, 'second' => null])->and(($this->last)()->done_at)->toBeNull();
        ($this->step)($id, 'second')->assertSessionHas('message.kind', 'stopped');
        ($this->step)($id, 'done')->assertSessionHasErrors('alone');
        ($this->step)($id, 'done', by: GIVE_SISTER)->assertSessionHas('message.kind', 'stopped');
        ($this->step)($id, 'second', by: GIVE_SISTER)->assertSessionHas('message.kind', 'done');
        ($this->step)($id, 'done')->assertSessionHas('message.kind', 'done');
        ($this->step)($id, 'done')->assertSessionHas('message.kind', 'stopped');
        expect(($this->sheet)()['gives'][0])->toMatchArray(['kind' => 'given', 'by' => 'Grace', 'second' => 'Lindi']);
    });

    it('can be one with a reason, and that is counted', function (): void {
        ($this->write)([...($this->scans)()]);
        ($this->step)(($this->last)()->id, 'done', ['alone' => 'Alone at night'])->assertSessionHas('message.kind', 'done');
        expect(($this->board)()['day']['alone'])->toBe(1);
    });

    it('stop when the doctor stopped it in between', function (): void {
        ($this->write)([...($this->scans)()]);
        $id = ($this->last)()->id;
        ($this->step)($id, 'second', by: GIVE_SISTER);
        ($this->in)(fn () => StayMedicine::query()->whereKey($this->morning)->update(['stopped_at' => now(), 'stopped_by' => $this->doctor->id]));
        ($this->step)($id, 'done')->assertSessionHas('message.kind', 'stopped');
        ($this->step)($id, 'undo', ['words' => 'Not given, doctor stopped it'])->assertSessionHas('message.kind', 'done');
    });
});

it('writes a refusal, a reason, and what comes later', function (): void {
    ($this->write)(['kind' => 'later'])->assertSessionHasErrors('words');
    ($this->write)(['kind' => 'later', 'words' => 'Is at the X-ray'])->assertSessionHas('message.kind', 'done');
    expect(($this->sheet)()['lines'][0]['slots'][1])->toMatchArray(['state' => 'due', 'later' => 'Is at the X-ray']);
    ($this->write)(['kind' => 'not'])->assertSessionHasErrors('why');
    ($this->write)(['kind' => 'not', 'why' => 'other'])->assertSessionHasErrors('words');
    ($this->write)(['kind' => 'refused'])->assertSessionHas('message.title', 'Written down: refused');
    expect(($this->board)()['day'])->toMatchArray(['given' => 0, 'refused' => 1]);
    ($this->write)(['kind' => 'dance'])->assertSessionHasErrors('kind');
});

it('writes later what was given before, with the time and a reason', function (): void {
    ($this->write)(['at' => '2027-09-20T09:00', ...$this->noScan])->assertSessionHasErrors('at');
    ($this->write)(['at' => '2027-09-20T08:02', ...$this->noScan])->assertSessionHasErrors('reasons.after');
    ($this->write)(['at' => '2027-09-20T08:02', 'reasons' => ['scan' => 'No network', 'after' => 'From the paper']])->assertSessionHas('message.kind', 'done');
    expect(($this->sheet)()['gives'][0])->toMatchArray(['at' => '2027-09-20 08:02', 'written' => '2027-09-20 08:10']);
});

it('takes from the cupboard once, and gives it back with a mistake', function (): void {
    $count = fn (): int => ($this->in)(fn (): int => ShelfStock::query()->whereKey($this->stock)->sole()->count);
    $key = ($this->key)();
    $said = [...($this->scans)(), 'cupboard' => $this->cupboard, 'stock' => $this->stock, 'pieces' => 1, 'key' => $key];
    ($this->write)([...$said, 'pieces' => 11])->assertSessionHas('message.kind', 'stopped');
    expect(($this->in)(fn (): int => MedicineGive::query()->count()))->toBe(0);
    ($this->write)($said);
    ($this->write)($said)->assertSessionHas('message.kind', 'done');
    expect($count())->toBe(9)->and(($this->in)(fn (): int => StockUse::query()->count()))->toBe(1);
    ($this->step)(($this->last)()->id, 'undo', ['words' => 'Not given at all'])->assertSessionHas('message.kind', 'done');
    expect($count())->toBe(10)->and(($this->sheet)()['lines'][0]['slots'][1]['state'])->toBe('due')->and(($this->sheet)()['gives'][0]['undone']['words'])->toBe('Not given at all');
});

it('shows nobody a ward where they do not work now', function (): void {
    Update::query()->updateOrCreate(['key' => 'ward-access'], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    ($this->in)(fn () => WardAccessRule::create(['on' => true, 'before_minutes' => 30, 'after_minutes' => 30, 'open_minutes' => 60, 'always' => ['hospital-pharmacist'], 'words' => 'x', 'made_by' => $this->doctor->id]));
    app()->forgetScopedInstances();
    expect(($this->board)())->toMatchArray(['rows' => [], 'elsewhere' => 1]);
    $before = ($this->in)(fn (): int => MedicineGive::query()->count());
    ($this->write)($this->noScan);
    expect(($this->in)(fn (): int => MedicineGive::query()->count()))->toBe($before);
});

it('works in the app of the care team, and is locked in the database', function (): void {
    $api = fn (string $method, string $path, array $said = []) => ($this->as)(GIVE_NURSE)->{$method.'Json'}($path, $said);
    $api('get', '/centre/beds/medicine-round')->assertOk()->assertJsonPath('page.rows.0.slots.0.state', 'due');
    $api('post', "/centre/stays/{$this->stay}/give", ['medicine' => $this->morning, 'due' => '2027-09-20T08:00', 'kind' => 'refused', 'words' => 'Says it makes sick', 'key' => ($this->key)()])->assertOk()->assertJsonPath('message.title', 'Written down: refused');
    $api('get', "/centre/stays/{$this->stay}/give")->assertOk()->assertJsonPath('page.gives.0.words', 'Says it makes sick');
    expect((string) ($this->in)(fn () => DB::table('medicine_gives')->value('words')))->not->toContain('sick');

    foreach ([fn () => MedicineGive::query()->delete(), fn () => MedicineGive::query()->update(['kind' => 'given']), fn () => MedicineGive::query()->update(['second_by' => DB::raw('made_by')]), fn () => MedicineRoundRule::query()->update(['late' => 5])] as $change) {
        expect(fn () => ($this->in)($change))->toThrow(QueryException::class);
    }
});
