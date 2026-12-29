<?php

declare(strict_types=1);

use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Safety\NoticeDesk;
use App\Scans\Codes;
use App\Scans\ScanDesk;
use App\Scans\ScanLabel;
use App\Scans\ScanName;
use App\Scans\ScanTest;
use App\Scans\TestSheet;
use App\Scans\WardScan;
use App\Shelf\ShelfBook;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfPlace;
use App\Shelf\ShelfPull;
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
use Illuminate\Database\QueryException;

const WSCAN_OWNER = '0821970001';
const WSCAN_PHARMACY = '0821970002';
const WSCAN_NURSE = '0821970003';
const WSCAN_KEEPER = '0821970004';
const WSCAN_DOCTOR = '0821970005';
const WSCAN_DESK = '0821970006';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-20 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', WSCAN_OWNER, 'hospital');

    foreach (['shelf', 'wards', 'ward-round', 'admissions', 'stay-medicines', 'ward-stock', 'ward-scans'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $this->key = fn (): string => (string) str()->uuid();
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[WSCAN_PHARMACY, 'Palesa', ['hospital-pharmacist']], [WSCAN_NURSE, 'Grace', ['ward-nurse']], [WSCAN_KEEPER, 'Sam', ['stock-and-dispensary']], [WSCAN_DOCTOR, 'Dr Zulu', ['ward-doctor']], [WSCAN_DESK, 'Rita', ['receptionist']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        [$this->doctor, $keeper] = [StaffMember::query()->get()->firstWhere('name', 'Dr Zulu'), StaffMember::query()->get()->firstWhere('name', 'Sam')];
        $this->ward = Ward::create(['name' => 'Ward A'])->id;
        $this->safe = ShelfPlace::create(['name' => 'Trolley', 'ward_id' => $this->ward])->id;
        /** @return array{stay: string, band: string} */
        $this->person = function (string $first, string $bed) use ($owner): array {
            $p = app(PatientBook::class)->register(new PatientDetails($first, 'Dube', $bed === '1' ? '1983-02-25' : (1950 + (int) $bed).'-07-0'.(1 + (int) $bed % 9), 'female', 'none', null, null, 'cash', null, null), [], 40, $owner)->id;
            Patient::query()->whereKey($p)->update(['unchecked' => false]);
            $stay = Stay::create(['number' => (int) Stay::query()->max('number') + 1, 'patient_id' => $p, 'why' => 'A secret reason', 'state' => 'in', 'asked_by' => $owner->id, 'asked_at' => now()->subDay(), 'in_at' => now()->subDay(), 'key' => ($this->key)()])->id;
            BedTime::create(['stay_id' => $stay, 'patient_id' => $p, 'bed_id' => Bed::create(['ward_id' => $this->ward, 'name' => $bed])->id, 'from_at' => now()->subDay(), 'given_by' => $owner->id]);

            return ['stay' => $stay, 'patient' => $p, 'band' => band($stay, $owner)];
        };
        $this->item = function (string $name, string $strength, ?string $code, ?string $schedule = '3', string $batch = 'B1', string $ends = '2028-06-30') use ($keeper): ShelfItem {
            $item = ShelfItem::create(['name' => $name, 'strength' => $strength, 'unit' => 'tablets', 'schedule' => $schedule, 'book' => false, 'least' => 0, 'code' => $code]);
            app(ShelfBook::class)->put($item, 'Main shelf', $batch, $ends, 20, 'Maker', null, ($this->key)(), Country::of($this->centre->country), $keeper);

            return $item;
        };
        $this->medicine = function (array $who, string $name, string $strength): string {
            $order = MedicineOrder::query()->where('stay_id', $who['stay'])->first() ?? MedicineOrder::create(['stay_id' => $who['stay'], 'patient_id' => $who['patient'], 'key' => ($this->key)(), 'made_by' => $this->doctor->id, 'document' => 'Made up', 'signed' => 'paper', 'seal' => null]);

            return StayMedicine::create(['stay_id' => $who['stay'], 'patient_id' => $who['patient'], 'key' => ($this->key)(), 'made_by' => $this->doctor->id, 'order_id' => $order->id, 'from_day' => now()->toDateString(), 'details' => ['name' => $name, 'strength' => $strength, 'form' => 'tablet', 'amount' => '1 tablet', 'spelled' => '', 'way' => 'mouth', 'schedule' => '3', 'hours' => ['kind' => 'times', 'at' => ['08:00'], 'why' => '', 'most' => null, 'gap' => null], 'words' => '']])->id;
        };
        [$this->nomvula, $this->sipho] = [($this->person)('Nomvula', '1'), ($this->person)('Sipho', '2')];
        $this->plain = ($this->item)('Exampril', '10 mg', '06001234567899');
        ($this->medicine)($this->nomvula, 'exampril', '10MG');
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/beds/scan');
    $this->scan = fn (string $code, array $more = [], string $by = WSCAN_NURSE): array => ($this->as)($by)->postJson('/centre/beds/scan', ['code' => $code, 'key' => ($this->key)(), ...$more])->assertOk()->json('scan');
    $this->post = fn (string $path, array $said = [], string $by = WSCAN_PHARMACY) => ($this->as)($by)->post("/centre/beds/scan{$path}", ['key' => ($this->key)(), ...$said]);
    $this->setup = fn (string $by = WSCAN_PHARMACY): array => ($this->as)($by)->get('/centre/beds/scan/setup')->assertOk()->viewData('page')['props']['page'];
    /** With the batch and the last day, as a square on a box says it. */
    $this->box = fn (string $code, string $batch = 'B1', string $ends = '280630'): string => "01{$code}17{$ends}10{$batch}";
});

function band(string $stay, StaffMember $me, ?string $why = null): string
{
    $desk = app(AdmissionDesk::class);
    $of = $desk->open(null, $stay);

    return $desk->band($of->id, ['unknown' => false, 'name' => true, 'born' => $desk->patient($of)->birth_date, 'document' => 'id', 'told' => 'patient', 'words' => null, 'why' => $why], (string) str()->uuid(), $me)->code;
}

it('is gone when it is off, or when something it needs is off', function (string $key): void {
    Update::query()->whereKey($key)->delete();
    app()->forgetScopedInstances();
    ($this->as)(WSCAN_NURSE)->get('/centre/beds/scan')->assertNotFound();
    ($this->as)(WSCAN_PHARMACY)->get('/centre/beds/scan/setup')->assertNotFound();
    ($this->as)(WSCAN_NURSE)->postJson('/centre/beds/scan', ['code' => 'x', 'key' => ($this->key)()])->assertNotFound();
})->with(['wards', 'admissions', 'ward-scans']);

it('is only for people who care on a ward', function (): void {
    ($this->as)(WSCAN_DESK)->get('/centre/beds/scan')->assertForbidden();
    ($this->as)(WSCAN_DESK)->postJson('/centre/beds/scan', ['code' => 'x', 'key' => ($this->key)()])->assertForbidden();
    ($this->post)('/devices', ['name' => 'Scanner 1', 'kind' => 'scanner'], WSCAN_NURSE)->assertForbidden();
    ($this->post)('/names', [], WSCAN_NURSE)->assertForbidden();
    ($this->post)('/labels/size', [], WSCAN_NURSE)->assertForbidden();
});

describe('a band', function (): void {
    it('says who this is, also as a scanner types it', function (): void {
        foreach ([$this->nomvula['band'], ']C1'.$this->nomvula['band'], chunk_split($this->nomvula['band'], 3, ' ')] as $code) {
            $s = ($this->scan)($code);
            expect($s['result'])->toBe('patient')->and($s['patient'])->toMatchArray(['stay' => $this->nomvula['stay'], 'name' => 'Nomvula Dube', 'born' => '1983-02-25', 'place' => 'Ward A, bed 1']);
        }
    });

    it('stops for somebody else, an old one, one that nobody has, and after the stay', function (): void {
        expect(($this->scan)($this->sipho['band'], ['stay' => $this->nomvula['stay']])['result'])->toBe('other_patient');
        $new = ($this->in)(fn (): string => band($this->nomvula['stay'], StaffMember::query()->orderBy('id')->first(), 'It was wet'));
        expect(($this->scan)($this->nomvula['band'])['result'])->toBe('old_band')->and(($this->scan)($new)['result'])->toBe('patient')->and(($this->scan)('9999999998')['result'])->toBe('no_band');
        ($this->in)(fn () => Stay::query()->whereKey($this->nomvula['stay'])->update(['state' => 'gone', 'ended_at' => now()]));
        expect(($this->scan)($new)['result'])->toBe('gone');
        ($this->in)(fn () => expect(WardScan::query()->where('stopped', true)->count())->toBe(4)->and(WardScan::query()->where('stopped', false)->count())->toBe(1));
    });

    it('tells no name to somebody who does not work there now', function (): void {
        Update::query()->updateOrCreate(['key' => 'ward-access'], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        ($this->in)(fn () => WardAccessRule::create(['on' => true, 'before_minutes' => 30, 'after_minutes' => 30, 'open_minutes' => 60, 'always' => ['hospital-pharmacist'], 'words' => 'x', 'made_by' => $this->doctor->id]));
        expect(($this->scan)($this->nomvula['band']))->toMatchArray(['result' => 'other_ward', 'patient' => null]);
        ($this->as)(WSCAN_NURSE)->postJson('/centre/beds/scan', ['code' => '06001234567899', 'stay' => $this->nomvula['stay'], 'key' => ($this->key)()])->assertNotFound();
        expect(($this->scan)($this->nomvula['band'], by: WSCAN_PHARMACY)['result'])->toBe('patient');
    });
});

describe('a box beside the signed medicines', function (): void {
    beforeEach(function (): void {
        $this->for = fn (string $code, ?array $who = null): array => ($this->scan)($code, ['stay' => ($who ?? $this->nomvula)['stay']]);
    });

    it('fits only with the same name and strength', function (): void {
        $s = ($this->for)(($this->box)('06001234567899'));
        expect($s['result'])->toBe('fits')->and($s['thing'])->toMatchArray(['name' => 'Exampril 10 mg', 'batch' => 'B1', 'ends' => '2028-06-30'])->and($s['lines'][0])->toMatchArray(['name' => 'exampril', 'amount' => '1 tablet', 'state' => 'new', 'signed' => 'paper']);
        // The same box for somebody who does not get it.
        expect(($this->for)(($this->box)('06001234567899'), $this->sipho)['result'])->toBe('none');
        ($this->in)(fn () => ($this->item)('Exampril', '20 mg', '06001234567882'));
        expect(($this->for)(($this->box)('06001234567882'))['result'])->toBe('strength');
    });

    it('reads bars without a batch, and says that the batch is not known', function (): void {
        expect(($this->for)('6001234567899'))->toMatchArray(['result' => 'fits'])->and(($this->for)('6001234567899')['thing']['batch'])->toBeNull();
    });

    it('stops what was pulled back or has ended, before anything else', function (): void {
        expect(($this->for)(($this->box)('06001234567899', 'B1', '270919'))['result'])->toBe('ended')->and(($this->for)(($this->box)('06001234567899', 'B1', '270920'))['result'])->toBe('fits');
        ($this->in)(fn () => ShelfPull::create(['number' => 1, 'item_id' => $this->plain->id, 'batch' => 'B1', 'batch_plain' => NoticeDesk::plain('B1'), 'why' => 'Test']));
        expect(($this->for)(($this->box)('06001234567899'))['result'])->toBe('pulled')->and(($this->for)(($this->box)('06001234567899', 'B2'))['result'])->toBe('fits');
    });

    it('stops at the same word in the allergies, also when it is signed', function (): void {
        ($this->in)(function (): void {
            $plan = StayPlan::create(['patient_id' => $this->nomvula['patient'], 'stay_id' => $this->nomvula['stay'], 'state' => 'here', 'day' => now()->toDateString(), 'nights' => 2, 'made_by' => $this->doctor->id, 'why' => 'x', 'key' => ($this->key)()]);
            StayForm::query()->updateOrCreate(['plan_id' => $plan->id], ['health' => ['medicines' => '', 'allergies' => 'Exampril gives a rash', 'more' => ''], 'about' => ['callName' => 'x', 'callPhone' => '0', 'callWho' => '', 'food' => '', 'help' => ''], 'filled_at' => now()]);
        });
        expect(($this->for)(($this->box)('06001234567899'))['result'])->toBe('allergy');
    });

    it('stops while the pharmacist waits for an answer, and after the medicine was stopped', function (): void {
        $id = ($this->in)(fn (): string => StayMedicine::query()->sole()->id);
        ($this->as)(WSCAN_PHARMACY)->post("/centre/stays/{$this->nomvula['stay']}/medicines/{$id}/talks", ['kind' => 'stop', 'words' => 'Is it needed?', 'key' => ($this->key)()]);
        expect(($this->for)(($this->box)('06001234567899'))['result'])->toBe('asked');
        ($this->in)(fn () => StayMedicine::query()->whereKey($id)->update(['stopped_at' => now(), 'stopped_by' => $this->doctor->id]));
        expect(($this->for)(($this->box)('06001234567899'))['result'])->toBe('none');
    });

    it('says plainly when there is nothing to compare', function (): void {
        ($this->in)(fn () => ($this->item)('Gloves', '', '06001234567905', null));
        expect(($this->for)('06001234567905')['result'])->toBe('no_medicine')->and(($this->for)('06009999999993')['result'])->toBe('no_thing')->and(($this->for)('hello')['result'])->toBe('nothing');
        Update::query()->whereKey('stay-medicines')->delete();
        app()->forgetScopedInstances();
        expect(($this->for)('6001234567899')['result'])->toBe('no_list');
    });

    it('takes another name only when two people have signed the pair', function (): void {
        ($this->in)(fn () => ($this->item)('Brandopril', '10 mg', '06001234567912'));
        $item = ($this->in)(fn (): string => ShelfItem::query()->where('name', 'Brandopril')->sole()->id);
        expect(($this->for)('06001234567912')['result'])->toBe('none');
        ($this->post)('/names', ['item' => $item])->assertSessionHasErrors(['name', 'strength', 'source']);
        ($this->post)('/names', ['item' => $item, 'name' => 'Exampril', 'strength' => '10 mg', 'source' => 'Made-up leaflet'])->assertSessionHas('message.kind', 'done');
        expect(($this->for)('06001234567912')['result'])->toBe('none');
        $pair = ($this->in)(fn (): string => ScanName::query()->sole()->id);
        ($this->post)("/names/{$pair}/sign")->assertSessionHas('message.kind', 'stopped');
        ($this->post)("/names/{$pair}/sign", by: WSCAN_NURSE)->assertForbidden();
        ($this->post)("/names/{$pair}/sign", by: WSCAN_DOCTOR)->assertSessionHas('message.kind', 'done');
        expect(($this->for)('06001234567912')['result'])->toBe('fits');
        ($this->post)("/names/{$pair}/off")->assertSessionHas('message.kind', 'done');
        expect(($this->for)('06001234567912')['result'])->toBe('none');
    });
});

describe('own labels', function (): void {
    beforeEach(function (): void {
        ($this->in)(function (): void {
            $keeper = StaffMember::query()->get()->firstWhere('name', 'Sam');
            $book = app(ShelfBook::class);
            $book->oneByOne();
            $there = $book->at($this->plain, $this->safe, 'B1', '2028-06-30');
            $book->move($there, 'here', 5, $keeper, ($this->key)());
            $this->stock = $there->id;
        });
        $this->label = fn (array $said, string $by = WSCAN_NURSE) => ($this->as)($by)->post("/centre/beds/cupboards/{$this->safe}/label", ['many' => 2, ...$said]);
    });

    it('stand for one thing of one batch, and keep their code', function (): void {
        ($this->label)(['stock' => $this->stock, 'many' => 0])->assertSessionHasErrors('many');
        ($this->label)(['stock' => $this->stock]);
        ($this->label)(['stock' => $this->stock]);
        $label = ($this->in)(fn (): ScanLabel => ScanLabel::query()->sole());
        expect($label->code)->toMatch('/^T[1-9]\d{9}$/')->and($label->batch)->toBe('B1');
        ($this->as)(WSCAN_NURSE)->get("/centre/beds/scan/labels/{$label->id}?many=2")->assertOk()->assertInertia(fn ($p) => $p->component('centre/ScanLabel')->where('many', 2)->where('label.name', 'Exampril 10 mg'));
        $s = ($this->scan)(strtolower($label->code), ['stay' => $this->nomvula['stay'], 'cupboard' => $this->safe]);
        expect($s)->toMatchArray(['result' => 'fits', 'stock' => $this->stock]);
        // One wrong figure is no other thing.
        $wrong = substr($label->code, 0, 5).((int) $label->code[5] + 1) % 10 .substr($label->code, 6);
        expect(($this->scan)($wrong)['result'])->toBe('nothing');
    });

    it('open a cupboard', function (): void {
        ($this->label)([]);
        $code = ($this->in)(fn (): string => ScanLabel::query()->sole()->code);
        expect(($this->scan)($code))->toMatchArray(['result' => 'cupboard', 'cupboard' => $this->safe]);
    });

    it('have the size that the hospital wrote', function (): void {
        ($this->post)('/labels/size', ['kind' => 'roll', 'width' => 40, 'height' => 20, 'margin' => 2, 'code' => 'bars'])->assertSessionHas('message.kind', 'stopped');
        ($this->post)('/labels/size', ['kind' => 'x', 'width' => 4, 'height' => 2, 'margin' => 40, 'code' => ''])->assertSessionHasErrors(['kind', 'width', 'height', 'margin', 'code']);
        ($this->post)('/labels/size', ['kind' => 'roll', 'width' => 50, 'height' => 30, 'margin' => 2, 'code' => 'square'])->assertSessionHas('message.kind', 'done');
        ($this->as)(WSCAN_NURSE)->get('/centre/beds/scan/labels/size.css')->assertOk()->assertSee('size: 50mm 30mm', false);
    });
});

describe('testing a device', function (): void {
    beforeEach(function (): void {
        ($this->post)('/devices', ['name' => 'Scanner 1', 'kind' => 'scanner'])->assertSessionHas('message.kind', 'done');
        ($this->post)('/devices', ['name' => 'Label printer', 'kind' => 'printer']);
        [$this->device, $this->printer] = array_column(array_reverse(($this->setup)()['devices']), 'id');
        $this->try = fn (string $want, string $code, array $more = []) => ($this->as)(WSCAN_NURSE)->postJson("/centre/beds/scan/devices/{$this->device}/test", ['want' => $want, 'code' => $code, 'key' => ($this->key)(), ...$more]);
    });

    it('counts right ones in a row, and begins again after one that was read as something else', function (): void {
        $codes = TestSheet::codes();

        foreach ($codes as $n => $c) {
            ($this->try)((string) $n, $c['code'], ['printer' => $this->printer])->assertOk()->assertJsonPath('scan.result', 'right');
        }

        expect(($this->try)('1', $codes[5]['code'])->json('scan'))->toBe(['result' => 'other', 'got' => '5'])->and(($this->try)('1', $codes[1]['code'])->json('test.row'))->toBe(13);
        expect(($this->try)('1', '0482915737')->json())->toMatchArray(['scan' => ['result' => 'unread', 'got' => null]])->and(($this->try)('1', '48291573')->json('test'))->toMatchArray(['row' => 0, 'unread' => 2, 'next' => '1']);
        $this->travel(1)->seconds();
        expect(($this->try)('1', $codes[1]['code'])->json('test.row'))->toBe(1);
        $printer = collect(($this->setup)()['devices'])->firstWhere('kind', 'printer');
        expect($printer['right'])->toBe(12);
    });

    it('never keeps a code of a patient or of a box from the shelf', function (): void {
        foreach ([$this->nomvula['band'], '06001234567899'] as $code) {
            ($this->try)('1', $code)->assertStatus(409);
        }

        expect(($this->in)(fn (): int => ScanTest::query()->count()))->toBe(0);
    });

    it('takes no name twice, and forgets nothing when a device goes', function (): void {
        ($this->post)('/devices', ['name' => 'scanner 1', 'kind' => 'phone'])->assertSessionHas('message.kind', 'stopped');
        ($this->post)('/devices', ['name' => '', 'kind' => ''])->assertSessionHasErrors(['name', 'kind']);
        ($this->try)('1', TestSheet::codes()[1]['code']);
        ($this->post)("/devices/{$this->device}/off")->assertSessionHas('message.kind', 'done');
        ($this->as)(WSCAN_NURSE)->get("/centre/beds/scan/devices/{$this->device}/test")->assertNotFound();
        expect(($this->in)(fn (): int => ScanTest::query()->count()))->toBe(1);
    });

    it('has codes that belong to nobody', function (): void {
        foreach (TestSheet::codes() as $c) {
            expect(Codes::read($c['code'])->kind)->toBe('test')->and(($this->scan)($c['code'])['result'])->toBe('test');
        }

        expect(array_unique(array_column(TestSheet::codes(), 'code')))->toHaveCount(12)->and(($this->in)(fn (): int => WardScan::query()->count()))->toBe(0);
    });
});

it('goes through 200 scans of ten patients and twelve things without one wrong match', function (): void {
    mt_srand(22);
    [$people, $things, $gets] = ($this->in)(function (): array {
        $people = array_map(fn (int $i): array => ($this->person)("Person{$i}", (string) ($i + 10)), range(1, 10));
        $things = [];

        foreach (range(1, 12) as $i) {
            $twelve = '0600777'.str_pad((string) $i, 6, '0', STR_PAD_LEFT);
            $code = $twelve.array_find(range(0, 9), fn (int $d): bool => Codes::addsUp($twelve.$d));
            // Names in pairs with two strengths, so a near miss is there each time.
            [$name, $strength] = ['Medicine'.chr(65 + intdiv($i - 1, 2)), $i % 2 ? '10 mg' : '100 mg'];
            $item = ($this->item)($name, $strength, $i <= 6 ? $code : null, '3', "L{$i}");
            $label = ScanLabel::create(['item_id' => $item->id, 'batch' => "L{$i}", 'ends_on' => '2028-06-30', 'code' => Codes::fresh('T'), 'key' => ($this->key)(), 'made_by' => $this->doctor->id]);
            $things[] = ['name' => $name, 'strength' => $strength, 'scan' => $i <= 6 ? "01{$code}1728063010L{$i}" : $label->code];
        }

        $gets = [];

        foreach ($people as $p => $who) {
            foreach ([$p % 12, ($p * 5 + 3) % 12] as $t) {
                ($this->medicine)($who, $things[$t]['name'], $things[$t]['strength']);
                $gets[$p][] = $t;
            }
        }

        return [$people, $things, $gets];
    });
    $wrong = [];
    $seen = [];

    ($this->in)(function () use ($people, $things, $gets, &$wrong, &$seen): void {
        $desk = app(ScanDesk::class);
        $nurse = StaffMember::query()->get()->firstWhere('name', 'Grace');

        for ($n = 0; $n < 100; $n++) {
            $p = mt_rand(0, 9);
            // Half of the time something that this person gets.
            $t = mt_rand(0, 1) ? $gets[$p][mt_rand(0, 1)] : mt_rand(0, 11);
            $band = $desk->scan($people[$p]['band'], null, null, ($this->key)(), $this->centre, $nurse);
            $box = $desk->scan($things[$t]['scan'], $band['patient']['stay'] ?? null, null, ($this->key)(), $this->centre, $nurse);
            $same = array_filter($gets[$p], fn (int $g): bool => $things[$g]['name'] === $things[$t]['name']);
            $expected = in_array($t, $gets[$p], true) ? 'fits' : ($same !== [] ? 'strength' : 'none');
            $band['result'] === 'patient' && $band['patient']['stay'] === $people[$p]['stay'] || $wrong[] = "band {$n}";
            $box['result'] === $expected && $box['thing']['name'] === "{$things[$t]['name']} {$things[$t]['strength']}" || $wrong[] = "box {$n}: {$box['result']}, not {$expected}";
            $seen[$expected] = ($seen[$expected] ?? 0) + 1;
        }

        expect(WardScan::query()->count())->toBe(200);
    });
    expect($wrong)->toBe([])->and($seen['fits'])->toBeGreaterThan(30)->and($seen['none'])->toBeGreaterThan(20)->and($seen['strength'] ?? 0)->toBeGreaterThan(0);
});

it('counts once when sent twice, and keeps its lines', function (): void {
    $key = ($this->key)();
    ($this->scan)($this->nomvula['band'], ['key' => $key]);
    ($this->scan)($this->nomvula['band'], ['key' => $key]);
    expect(($this->in)(fn (): int => WardScan::query()->count()))->toBe(1);

    foreach ([fn () => WardScan::query()->update(['stopped' => true]), fn () => WardScan::query()->delete(), fn () => ScanLabel::query()->delete(), fn () => ScanName::query()->update(['name' => 'x'])] as $change) {
        expect(fn () => ($this->in)($change))->toThrow(QueryException::class);
    }
});

it('shows how it goes, with names only for people of the ward', function (): void {
    ($this->scan)($this->sipho['band'], ['stay' => $this->nomvula['stay']]);
    ($this->scan)(($this->box)('06001234567899'), ['stay' => $this->nomvula['stay']]);
    $page = ($this->setup)();
    expect($page['numbers'])->toBe(['scans' => 2, 'fits' => 1, 'stopped' => 1, 'unread' => 0])->and($page['stops'][0])->toMatchArray(['result' => 'other_patient', 'by' => 'Grace'])->and($page['stops'][0]['patient'])->not->toBeNull()->and(($this->setup)(WSCAN_OWNER)['stops'][0]['patient'])->toBeNull();

});
