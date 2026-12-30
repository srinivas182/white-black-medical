<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\FirstHour\Arrival;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Privacy\MyData;
use App\Shelf\Pulls;
use App\Shelf\ShelfBook;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfMove;
use App\Shelf\ShelfPullPerson;
use App\Shelf\ShelfStock;
use App\Shop\Product;
use App\Shop\VendorMember;
use App\Tenancy\CentreContext;
use App\Theatre\TheatreCase;
use App\TheatreStock\TheatreTimeRule;
use App\TheatreStock\TheatreUse;
use App\TheatreStock\UsedGoods;
use App\Updates\Update;
use App\Wards\Stay;
use App\Wards\StayItem;
use App\Wards\StayList;
use App\Wards\StayListPrice;
use App\Wards\Ward;
use App\WardStock\ChargeDesk;
use App\WardStock\ChargeLink;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const TS_OWNER = '0822010001';
const TS_SURGEON = '0822010002';
const TS_NURSE = '0822010003';
const TS_BOSS = '0822010004';
const TS_WARD = '0822010005';
const TS_KEEPER = '0822010006';
const TS_PATIENT = '0822010007';
const TS_CASE = '0822010008';
const TS_VENDOR = '0822010009';

beforeEach(function (): void {
    // Thursday at ten.
    $this->travelTo(new DateTimeImmutable('2027-09-09 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', TS_OWNER, 'hospital');

    foreach (['shelf', 'wards', 'stay-ahead', 'admissions', 'stay-prices', 'stay-cases', 'ward-stock', 'theatre', 'theatre-stock'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $this->key = fn (): string => (string) str()->uuid();
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[TS_SURGEON, 'Dr Moloi', 'surgeon'], [TS_NURSE, 'Zodwa', 'theatre-nurse'], [TS_BOSS, 'Lerato', 'theatre-manager'], [TS_WARD, 'Lindiwe', 'ward-nurse'], [TS_KEEPER, 'Sam', 'stock-and-dispensary'], [TS_CASE, 'Carl', 'case-manager']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->ward = Ward::create(['name' => 'Ward A'])->id;
        $this->patient = app(PatientBook::class)->register(new PatientDetails('Nomvula', 'Sibiya', '1983-02-25', 'female', 'none', null, (string) Phone::from(TS_PATIENT), 'cash', null, 'yes'), [], 40, $owner)->id;
        $this->stay = Stay::create(['number' => 7, 'patient_id' => $this->patient, 'why' => 'x', 'state' => 'in', 'ward_id' => $this->ward, 'asked_by' => $owner->id, 'asked_at' => now()->subDay(), 'in_at' => now()->subDay(), 'key' => ($this->key)()])->id;
        $item = fn (string $name, string $code, bool $book = false): string => ShelfItem::create(['name' => $name, 'strength' => '', 'unit' => 'pieces', 'schedule' => $book ? '6' : null, 'book' => $book, 'least' => 0, 'code' => $code])->id;
        // Numbers for use inside a house. No maker has them.
        [$this->plate, $this->thread, $this->strong] = [$item('Plate', '02000001000014'), $item('Thread', '02000001000021'), $item('Strong', '02000001000038', true)];
        $keeper = StaffMember::query()->get()->firstOrFail('name', 'Sam');

        foreach ([[$this->plate, 'P-1', '2030-01-01', 5], [$this->plate, 'P-2', '2027-09-20', 2], [$this->thread, 'T-1', null, 20]] as [$what, $batch, $ends, $n]) {
            app(ShelfBook::class)->put(ShelfItem::query()->whereKey($what)->sole(), 'Theatre', $batch, $ends, $n, 'Maker', null, ($this->key)(), Country::of($this->centre->country), $keeper);
        }
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/theatre');
    $this->begin = function (array $more = []): string {
        $key = ($this->key)();
        $surgeon = ($this->in)(fn (): string => StaffMember::query()->get()->firstOrFail('name', 'Dr Moloi')->id);
        ($this->as)(TS_SURGEON)->post('/centre/theatre', ['from' => 'stay', 'who' => $this->stay, 'what' => 'Knee', 'side' => 'left', 'waits' => true, 'at' => '2027-09-09 09:00', 'surgeon' => $surgeon, 'key' => $key, ...$more])->assertSessionHasNoErrors();

        return $this->case = ($this->in)(fn (): string => TheatreCase::query()->where('key', $key)->sole()->id);
    };
    ($this->begin)();
    $this->lies = fn (string $batch): ShelfStock => ($this->in)(fn (): ShelfStock => ShelfStock::query()->where('batch', $batch)->sole());
    $this->use = fn (array $more, string $by = TS_NURSE): TestResponse => ($this->as)($by)->post("/centre/theatre/{$this->case}/used", ['way' => 'stays', 'amount' => 1, 'scanned' => false, 'key' => ($this->key)(), ...$more]);
    $this->own = fn (string $batch, array $more = []): TestResponse => ($this->use)(['stock' => ($this->lies)($batch)->id, ...$more]);
    $this->file = fn (string $by = TS_BOSS): array => ($this->as)($by)->get("/centre/theatre/{$this->case}/used")->assertOk()->viewData('page')['props']['file'];
    $this->board = fn (string $find = '', string $by = TS_BOSS): array => ($this->as)($by)->get('/centre/theatre/things?find='.urlencode($find))->assertOk()->viewData('page')['props']['board'];
    $this->sign = function (): void {
        foreach (['sleep', 'cut', 'leave'] as $m) {
            ($this->as)(TS_NURSE)->post("/centre/theatre/{$this->case}/on/{$m}", ['why' => 'No time', 'key' => ($this->key)()]);
        }

        ($this->as)(TS_SURGEON)->post("/centre/theatre/{$this->case}/note", ['sign' => true, 'side' => 'left', 'fields' => ['done' => 'a', 'found' => 'b', 'team' => 'c', 'times' => 'd', 'problems' => 'none', 'left' => 'a plate', 'after' => 'e'], 'key' => ($this->key)()])->assertSessionHas('message.title', 'Signed');
    };
    $this->link = function (): Account {
        $account = Account::forPhone(Phone::from(TS_PATIENT));
        $person = $account->people()->create(['first_name' => 'Nomvula', 'last_name' => 'Sibiya', 'birth_date' => '1983-02-25', 'relation' => 'self']);
        CareLink::create(['person_id' => $person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $this->patient, 'checked_at' => now(), 'sees_all' => true]);

        return $account;
    };
    $this->mine = fn (): array => at($this, TS_PATIENT)->get('/me/stay/implants')->assertOk()->viewData('page')['props']['page']['rows'];
    /** What the lines say is what lies there. */
    $this->fits = fn (): bool => ($this->in)(fn (): bool => ShelfStock::query()->get()->every(fn (ShelfStock $s): bool => $s->count === (int) ShelfMove::query()->where('stock_id', $s->id)->sum('amount')));
    $this->pull = fn (?string $batch, string $item = '') => ($this->in)(fn () => DB::transaction(fn () => app(Pulls::class)->start(ShelfItem::query()->whereKey($item ?: $this->plate)->sole(), $batch, 'Can break', StaffMember::query()->firstOrFail(), $this->centre)));
    $this->time = fn (string $moment, ?string $at = null): TestResponse => ($this->as)(TS_NURSE)->post("/centre/theatre/{$this->case}/time", ['moment' => $moment, 'at' => $at, 'key' => ($this->key)()]);
});

it('is gone when something it needs is off, and each person does only their part', function (): void {
    ($this->use)(['stock' => ($this->lies)('P-1')->id], TS_WARD)->assertForbidden();
    ($this->file)(TS_WARD);
    ($this->as)(TS_WARD)->get('/centre/theatre/things')->assertForbidden();
    ($this->as)(TS_NURSE)->post('/centre/theatre/things/rule', ['free' => true, 'key' => ($this->key)()])->assertForbidden();
    expect(($this->file)(TS_WARD))->toMatchArray(['may' => false, 'shelf' => [], 'costs' => null]);
    Update::query()->whereKey('shelf')->delete();
    ($this->as)(TS_NURSE)->get("/centre/theatre/{$this->case}/used")->assertNotFound();
});

it('writes an implant into the book of the shelf, once', function (): void {
    $key = ($this->key)();
    ($this->own)('P-1', ['serial' => 'S9', 'place' => 'Below the knee', 'key' => $key])->assertSessionHasNoErrors()->assertSessionHas('message.kind', 'done');
    ($this->own)('P-1', ['serial' => 'S9', 'key' => $key]);
    expect(($this->lies)('P-1')->count)->toBe(4)->and(($this->fits)())->toBeTrue()->and(($this->file)()['uses'])->toHaveCount(1)->and(($this->file)()['uses'][0])->toMatchArray(['name' => 'Plate', 'batch' => 'P-1', 'serial' => 'S9', 'place' => 'Below the knee', 'by' => 'Zodwa']);
    ($this->own)('P-1', ['amount' => 9])->assertSessionHas('message.kind', 'stopped');
    ($this->own)('P-1', ['amount' => 0])->assertSessionHasErrors('amount');
    expect(($this->lies)('P-1')->count)->toBe(4);
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => TheatreUse::query()->update(['amount' => 2]))))->toThrow(QueryException::class);
    expect((string) ($this->in)(fn (): string => (string) DB::table('theatre_uses')->value('place')))->not->toContain('knee');
});

it('takes a line back, and it lies on the shelf again', function (): void {
    ($this->own)('P-1');
    $id = ($this->file)()['uses'][0]['id'];
    ($this->as)(TS_NURSE)->post("/centre/theatre/{$this->case}/used/{$id}/undo", ['words' => ''])->assertSessionHasErrors('words');
    ($this->as)(TS_NURSE)->post("/centre/theatre/{$this->case}/used/{$id}/undo", ['words' => 'Wrong patient'])->assertSessionHas('message.kind', 'done');
    ($this->as)(TS_NURSE)->post("/centre/theatre/{$this->case}/used/{$id}/undo", ['words' => 'Wrong patient'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->lies)('P-1')->count)->toBe(5)->and(($this->fits)())->toBeTrue()->and(($this->file)()['uses'][0]['undone']['words'])->toBe('Wrong patient')->and(($this->board)('P-1')['found']['people'])->toBe(0);
    // A batch that is called back later does not call this person.
    $pull = ($this->pull)('P-1')->id;
    expect(($this->in)(fn (): int => ShelfPullPerson::query()->where('pull_id', $pull)->count()))->toBe(0);
});

describe('a stop', function (): void {
    it('is loud for a batch that was called back, and the truth can still be written', function (): void {
        ($this->pull)('P-1');
        ($this->own)('P-1')->assertSessionHas('message.kind', 'stopped');
        expect(($this->file)()['uses'])->toBe([])->and(collect(($this->file)(TS_NURSE)['shelf'])->firstWhere('batch', 'P-1')['state'])->toBe('pulled');
        ($this->own)('P-1', ['over' => 'It was in the body already'])->assertSessionHas('message.kind', 'done');
        expect(($this->file)()['uses'][0])->toMatchArray(['stop' => 'pulled', 'over' => 'It was in the body already', 'pulled' => true])->and(($this->board)()['numbers']['stopped'])->toBe(1);
    });

    it('is loud for something that has ended, from the shelf and from a vendor', function (): void {
        $this->travel(20)->days();
        ($this->own)('P-2')->assertSessionHas('message.kind', 'stopped');
        ($this->use)(['name' => 'Nail', 'batch' => 'N1', 'ends' => '2027-01-01', 'brought' => 'Bones Ltd'])->assertSessionHas('message.kind', 'stopped');
        expect(($this->fits)())->toBeTrue()->and(($this->in)(fn (): int => TheatreUse::query()->count()))->toBe(0);
    });
});

it('writes what somebody brought, wants to be able to find it, and lists it until it is ordered', function (): void {
    ($this->use)(['name' => 'Nail', 'brought' => 'Bones Ltd'])->assertSessionHasErrors('batch');
    ($this->use)(['name' => 'Nail', 'batch' => 'N1'])->assertSessionHasErrors('brought');
    ($this->use)(['name' => 'Nail', 'batch' => 'N1', 'brought' => 'Bones Ltd'])->assertSessionHas('message.kind', 'done');
    // The same words are the same thing.
    ($this->use)(['name' => 'nail', 'serial' => 'X1', 'brought' => 'Bones Ltd'])->assertSessionHas('message.kind', 'done');
    // Used up: no batch is needed.
    ($this->use)(['name' => 'Glue', 'way' => 'used', 'brought' => 'Bones Ltd'])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): int => ShelfItem::query()->whereRaw("lower(name) = 'nail'")->count()))->toBe(1)->and(($this->fits)())->toBeTrue()->and(($this->in)(fn (): int => (int) ShelfStock::query()->whereRelation('item', 'name', 'Nail')->sum('count')))->toBe(0);
    $open = ($this->board)()['open'];
    expect($open)->toHaveCount(3);
    ($this->as)(TS_NURSE)->post("/centre/theatre/things/{$open[0]['id']}/settle", ['words' => 'Bill 7'])->assertForbidden();
    ($this->as)(TS_BOSS)->post("/centre/theatre/things/{$open[0]['id']}/settle", ['words' => 'Bill 7'])->assertSessionHas('message.kind', 'done');
    ($this->as)(TS_KEEPER)->post("/centre/theatre/things/{$open[0]['id']}/settle", ['words' => 'Bill 8'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->board)()['open'])->toHaveCount(2)->and(($this->board)()['done'][0]['settled']['words'])->toBe('Bill 7');
    // Taken back: it goes to the vendor again, and not on our shelf.
    ($this->as)(TS_NURSE)->post("/centre/theatre/{$this->case}/used/{$open[1]['id']}/undo", ['words' => 'Not opened']);
    expect(($this->fits)())->toBeTrue()->and(($this->in)(fn (): int => (int) ShelfStock::query()->whereRelation('item', 'name', 'Nail')->sum('count')))->toBe(0);
});

it('keeps controlled medicines out of here', function (): void {
    ($this->use)(['item' => $this->strong, 'way' => 'used', 'batch' => 'S1', 'brought' => 'Somebody'])->assertSessionHas('message.kind', 'stopped');
});

it('reads a label: what it is, batch, end and number', function (): void {
    $look = fn (string $code): array => ($this->as)(TS_NURSE)->postJson('/centre/theatre/things/look', ['code' => $code])->assertOk()->json('thing');
    expect($look('(01)02000001000014(17)300101(10)P-1(21)S77'))->toMatchArray(['state' => 'good', 'name' => 'Plate', 'batch' => 'P-1', 'serial' => 'S77', 'stock' => ($this->lies)('P-1')->id, 'left' => 5]);
    // Known, and this batch does not lie here: somebody brought it.
    expect($look('(01)02000001000014(17)300101(10)P-9'))->toMatchArray(['state' => 'good', 'stock' => null, 'item' => $this->plate]);
    expect($look('(01)02000001000045(17)300101(10)Z1'))->toMatchArray(['state' => 'unknown', 'item' => null, 'batch' => 'Z1', 'ends' => '2030-01-01', 'code' => '02000001000045']);
    ($this->pull)('P-1');
    expect($look('(01)02000001000014(17)300101(10)P-1')['state'])->toBe('pulled')->and($look('hello'))->toMatchArray(['state' => 'unknown', 'code' => null]);
});

describe('who carries it', function (): void {
    it('is found by batch, serial number, name and label, and the log says who looked', function (string $find): void {
        ($this->own)('P-1', ['serial' => 'S9']);
        ($this->own)('T-1', ['way' => 'used']);
        $found = ($this->board)($find)['found'];
        expect($found)->toMatchArray(['people' => 1, 'more' => false])->and($found['rows'])->toHaveCount(1)->and($found['rows'][0])->toMatchArray(['patient' => 'Nomvula Sibiya', 'batch' => 'P-1']);
        expect(($this->in)(fn (): int => DB::table('activities')->where('action', 'theatre.found')->count()))->toBe(1);
    })->with(['p-1', 's9', 'plate', '(01)02000001000014(17)300101(10)P-1']);

    it('is found when the batch is called back, also who had no name in the operation', function (): void {
        ($this->own)('P-1');
        // Opened and not used: nobody carries it.
        ($this->own)('P-1', ['way' => 'opened']);
        $arrival = ($this->in)(fn (): string => Arrival::create(['key' => ($this->key)(), 'number' => 1, 'who' => ['name' => '', 'age' => '40', 'sex' => 'male'], 'what' => 'x', 'way' => 'ambulance', 'came_at' => now(), 'made_by' => ($s = StaffMember::query()->firstOrFail()->id), 'with_id' => $s, 'unnamed' => true])->id);
        ($this->begin)(['from' => 'arrival', 'who' => $arrival, 'waits' => false, 'urgent' => 'Bleeds', 'at' => null]);
        ($this->own)('P-1', ['amount' => 2])->assertSessionHas('message.kind', 'done');
        // He gets a file only after the operation.
        $file = ($this->in)(fn (): string => app(PatientBook::class)->register(new PatientDetails('Themba', 'Khumalo', '1987-01-01', 'male', 'none', null, null, 'cash', null, 'yes'), [], 40, StaffMember::query()->firstOrFail())->id);
        ($this->in)(fn () => Arrival::query()->whereKey($arrival)->update(['patient_id' => $file]));
        $pull = ($this->pull)('P-1')->id;
        $people = ($this->in)(fn (): array => ShelfPullPerson::query()->where('pull_id', $pull)->pluck('amount', 'patient_id')->all());
        expect($people)->toEqualCanonicalizing([$this->patient => 1, $file => 2])->and(($this->board)('P-1')['found']['people'])->toBe(2);
    });
});

describe('the patient', function (): void {
    it('reads what stays in the body once the note is signed, and has it in "my data"', function (): void {
        $account = ($this->link)();
        ($this->own)('P-1', ['serial' => 'S9', 'place' => 'Below the knee']);
        ($this->own)('T-1', ['way' => 'used']);
        expect(($this->mine)())->toBe([])->and(at($this, TS_PATIENT)->get('/me')->viewData('page')['props']['implants'])->toBeNull();
        ($this->sign)();
        expect(($this->mine)())->toHaveCount(1)->and(($this->mine)()[0])->toMatchArray(['name' => 'Plate', 'batch' => 'P-1', 'serial' => 'S9', 'place' => 'Below the knee', 'side' => 'Left', 'surgeon' => 'Dr Moloi', 'told' => false]);
        expect(app(MyData::class)->collect($account)['implants'][0]['batch'])->toBe('P-1')->and(at($this, TS_PATIENT)->get('/me')->viewData('page')['props']['implants'])->toBe(1);
        // What somebody carries stays readable, also when the hospital goes back.
        Update::query()->whereIn('key', ['theatre-stock', 'theatre'])->delete();
        expect(($this->mine)())->toHaveCount(1);
    });

    it('does not carry it any more after it was taken out', function (): void {
        ($this->link)();
        ($this->own)('P-1');
        ($this->sign)();
        $id = ($this->file)()['uses'][0]['id'];
        ($this->begin)();
        expect(($this->file)()['carries'])->toHaveCount(1);
        ($this->as)(TS_NURSE)->post("/centre/theatre/{$this->case}/out/{$id}", ['words' => ''])->assertSessionHasErrors('words');
        ($this->as)(TS_NURSE)->post("/centre/theatre/{$this->case}/out/{$id}", ['words' => 'Broken, to the maker'])->assertSessionHas('message.kind', 'done');
        ($this->as)(TS_NURSE)->post("/centre/theatre/{$this->case}/out/{$id}", ['words' => 'Broken, to the maker'])->assertSessionHas('message.kind', 'stopped');
        expect(($this->mine)())->toBe([])->and(($this->file)()['carries'])->toBe([])->and(($this->board)('P-1')['found']['rows'][0]['out']['words'])->toBe('Broken, to the maker');
    });

    it('does not learn from this page first that a batch was called back', function (): void {
        ($this->link)();
        ($this->own)('P-1');
        ($this->sign)();
        $pull = ($this->pull)('P-1')->id;
        expect(($this->mine)()[0]['told'])->toBeFalse();
        ($this->in)(fn () => ShelfPullPerson::query()->where('pull_id', $pull)->update(['reached_at' => now(), 'reached_by' => StaffMember::query()->firstOrFail()->id]));
        expect(($this->mine)()[0]['told'])->toBeTrue();
    });
});

describe('times and costs', function (): void {
    beforeEach(function (): void {
        ($this->in)(function (): void {
            $by = StaffMember::query()->firstOrFail()->id;
            $item = fn (string $name, string $unit): string => StayItem::create(['name' => $name, 'unit' => $unit, 'made_by' => $by])->id;
            [$this->minute, $this->piece] = [$item('Theatre', 'minute'), $item('Material', 'once')];
            $list = StayList::create(['starts_on' => '2027-01-01', 'made_by' => $by]);
            StayListPrice::create(['list_id' => $list->id, 'item_id' => $this->minute, 'cents' => 100]);
            StayListPrice::create(['list_id' => $list->id, 'item_id' => $this->piece, 'cents' => 5000]);
            $list->update(['state' => 'agreed', 'sent_by' => $by, 'sent_at' => now(), 'agreed_by' => StaffMember::query()->whereKeyNot($by)->firstOrFail()->id, 'agreed_at' => now()]);
        });
        $this->rule = fn (array $more = []): TestResponse => ($this->as)(TS_CASE)->post('/centre/theatre/things/rule', ['free' => false, 'item' => $this->minute, 'since' => 'room', 'till' => 'out', 'step' => 15, 'least' => 30, 'key' => ($this->key)(), ...$more]);
    });

    it('fit to each other, and the newest one counts', function (): void {
        ($this->time)('room', '2027-09-09 08:00')->assertSessionHas('message.kind', 'done');
        ($this->time)('cut', '2027-09-09 07:50')->assertSessionHas('message.kind', 'stopped');
        ($this->time)('cut', '2027-09-09 11:00')->assertSessionHas('message.kind', 'stopped');
        ($this->time)('out', '2027-09-09 09:10')->assertSessionHas('message.kind', 'done');
        ($this->time)('room', '2027-09-09 08:05')->assertSessionHas('message.kind', 'done');
        expect(($this->file)())->toMatchArray(['room' => 65, 'cut' => null]);
    });

    it('offers pieces and minutes with the prices of the hospital, and bills nothing', function (): void {
        ($this->own)('P-1', ['amount' => 2]);
        ($this->own)('T-1', ['way' => 'used']);
        ($this->own)('P-2', ['way' => 'opened']);
        ($this->time)('room', '2027-09-09 08:00');
        ($this->time)('out', '2027-09-09 09:01');
        // Nobody has said how it counts, and what it costs.
        expect(($this->file)()['costs'])->toMatchArray(['cents' => 0, 'without' => 2]);
        ($this->rule)(['item' => $this->piece])->assertSessionHas('message.kind', 'stopped');
        ($this->rule)(['since' => 'out', 'till' => 'room'])->assertSessionHasErrors('till');
        ($this->rule)()->assertSessionHas('message.kind', 'done');
        ($this->in)(fn () => ChargeLink::create(['item_id' => $this->plate, 'stay_item_id' => $this->piece, 'key' => ($this->key)(), 'made_by' => StaffMember::query()->firstOrFail()->id]));
        // 61 minutes count as 75. Two plates, and the opened one is not in it.
        expect(($this->file)()['costs'])->toMatchArray(['cents' => 2 * 5000 + 75 * 100, 'without' => 1, 'stay' => $this->stay]);
        expect(($this->in)(fn (): array => app(ChargeDesk::class)->used($this->stay)))->toEqualCanonicalizing([$this->piece => 2, $this->minute => 75])->and(($this->in)(fn (): int => app(ChargeDesk::class)->waiting()))->toBe(1);
        expect(DB::table('bills')->count())->toBe(0);
        ($this->rule)(['free' => true]);
        expect(($this->file)()['costs']['cents'])->toBe(10000)->and(($this->in)(fn (): ?string => TheatreTimeRule::now()?->stay_item_id))->toBeNull();
    });
});

it('tells the vendor which goods were used, and never for whom', function (): void {
    Artisan::call('demo:shop', ['phone' => TS_VENDOR, 'name' => 'Demo Bones']);
    $member = VendorMember::query()->latest('id')->firstOrFail();
    $product = Product::query()->where('vendor_id', $member->vendor_id)->whereNotNull('approved_at')->firstOrFail();
    Update::query()->updateOrCreate(['key' => 'used-goods'], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    ($this->in)(fn () => ShelfItem::query()->whereKey($this->plate)->update(['product_id' => $product->id]));
    ($this->own)('P-1', ['serial' => 'S9', 'place' => 'Below the knee']);
    ($this->own)('T-1', ['way' => 'used']);
    $shop = fn () => at($this, TS_VENDOR)->withSession(['vendor_id' => $member->vendor_id])->from('/vendor');
    $page = $shop()->get('/vendor/used')->assertOk()->viewData('page')['props'];
    expect($page['rows'])->toHaveCount(1)->and($page['rows'][0])->toMatchArray(['centre' => 'Hillside', 'name' => 'Plate', 'batch' => 'P-1', 'serial' => 'S9', 'seen' => null]);
    expect(json_encode($page['rows']))->not->toContain('Nomvula')->not->toContain('knee')->not->toContain('Knee')->not->toContain('Moloi')->not->toContain($this->case);
    $id = $page['rows'][0]['id'];
    $shop()->post("/vendor/used/{$id}/seen", ['answer' => 'New one, order 88'])->assertSessionHas('message.kind', 'done');
    $use = ($this->in)(fn (): string => TheatreUse::query()->where('item_id', $this->plate)->sole()->id);
    expect(UsedGoods::query()->sole()->answer)->toBe('New one, order 88')->and($use)->not->toBe($id);
    // Another vendor sees nothing of it, and cannot answer.
    Artisan::call('demo:shop', ['phone' => '0822010010', 'name' => 'Other Shop']);
    $other = VendorMember::query()->latest('id')->firstOrFail();
    at($this, '0822010010')->withSession(['vendor_id' => $other->vendor_id])->post("/vendor/used/{$id}/seen")->assertNotFound();
    expect(at($this, '0822010010')->withSession(['vendor_id' => $other->vendor_id])->get('/vendor/used')->viewData('page')['props']['rows'])->toBe([]);
});
