<?php

declare(strict_types=1);

use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Refusal;
use App\Safety\NoticeDesk;
use App\Shelf\ShelfBook;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfMove;
use App\Shelf\ShelfPlace;
use App\Shelf\ShelfPull;
use App\Shelf\ShelfStock;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\StayItem;
use App\Wards\StayList;
use App\Wards\StayListPrice;
use App\Wards\Ward;
use App\Wards\WardAccessRule;
use App\WardStock\ChargeLink;
use App\WardStock\StockCount;
use App\WardStock\StockTrip;
use App\WardStock\StockUse;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const WSTOCK_OWNER = '0821960001';
const WSTOCK_PHARMACY = '0821960002';
const WSTOCK_NURSE = '0821960003';
const WSTOCK_SISTER = '0821960004';
const WSTOCK_KEEPER = '0821960005';
const WSTOCK_COUNTER = '0821960006';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-20 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', WSTOCK_OWNER, 'hospital');

    foreach (['shelf', 'wards', 'stay-ahead', 'admissions', 'stay-prices', 'stay-cases', 'ward-stock'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[WSTOCK_PHARMACY, 'Pieter', ['hospital-pharmacist']], [WSTOCK_NURSE, 'Grace', ['ward-nurse']], [WSTOCK_SISTER, 'Lindi', ['ward-nurse']], [WSTOCK_KEEPER, 'Sam', ['stock-and-dispensary']], [WSTOCK_COUNTER, 'Carl', ['case-manager']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->ward = Ward::create(['name' => 'Ward A'])->id;
        $bed = Bed::create(['ward_id' => $this->ward, 'name' => '1'])->id;
        $this->patient = app(PatientBook::class)->register(new PatientDetails('Nomvula', 'Sibiya', '1983-02-25', 'female', 'none', null, '+27821960009', 'cash', null, 'yes'), [], 40, $owner)->id;
        $in = now()->subDays(1);
        $this->stay = Stay::create(['number' => 7, 'patient_id' => $this->patient, 'why' => 'A secret reason', 'state' => 'in', 'asked_by' => $owner->id, 'asked_at' => $in, 'in_at' => $in, 'key' => (string) str()->uuid()])->id;
        BedTime::create(['stay_id' => $this->stay, 'patient_id' => $this->patient, 'bed_id' => $bed, 'from_at' => $in, 'given_by' => $owner->id]);
        $item = fn (string $name, ?string $schedule, bool $book) => ShelfItem::create(['name' => $name, 'strength' => '10 mg', 'unit' => 'tablets', 'schedule' => $schedule, 'book' => $book, 'least' => 0, 'code' => null]);
        [$drip, $plain, $strong] = [$item('Dripset', null, false), $item('Exampril', '3', false), $item('Invental', '6', true)];
        [$this->drip, $this->plain, $this->strong] = [$drip->id, $plain->id, $strong->id];
        $country = Country::of($this->centre->country);
        $keeper = StaffMember::query()->get()->firstWhere('name', 'Sam');

        foreach ([[$drip, 'D1', '2028-06-30', 50], [$plain, 'LATE', '2028-06-30', 30], [$plain, 'SOON', '2027-10-10', 10], [$strong, 'S1', '2028-06-30', 20]] as [$what, $batch, $ends, $amount]) {
            app(ShelfBook::class)->put($what, 'Main shelf', $batch, $ends, $amount, 'Maker', null, (string) str()->uuid(), $country, $keeper);
        }
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/beds/cupboards');
    $this->post = fn (string $path, array $said, string $by) => ($this->as)($by)->post("/centre/beds/cupboards{$path}", ['key' => (string) str()->uuid(), ...$said]);
    $this->props = fn (string $path, string $by, string $what): array => ($this->as)($by)->get($path)->assertOk()->viewData('page')['props'][$what];
    $this->board = fn (string $by = WSTOCK_NURSE): array => ($this->props)('/centre/beds/cupboards', $by, 'board');
    $this->see = fn (string $id, string $by = WSTOCK_NURSE): array => ($this->props)("/centre/beds/cupboards/{$id}", $by, 'cupboard');
    $this->make = function (string $name, bool $locked): string {
        ($this->post)('', ['ward' => $this->ward, 'name' => $name, 'locked' => $locked], WSTOCK_PHARMACY)->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn (): string => ShelfPlace::query()->where('name', $name)->sole()->id);
    };
    $this->send = fn (string $id, string $item, int $amount, array $more = []) => ($this->post)("/{$id}/send", ['lines' => [['item' => $item, 'amount' => $amount]], ...$more], WSTOCK_PHARMACY);
    $this->trips = fn (): array => ($this->in)(fn (): array => StockTrip::query()->whereNull('received_at')->orderBy('created_at')->orderBy('id')->pluck('id')->all());
    $this->fill = function (string $id, string $item, int $amount): void {
        ($this->send)($id, $item, $amount)->assertSessionHas('message.kind', 'done');

        foreach (($this->trips)() as $trip) {
            $n = ($this->in)(fn (): int => StockTrip::query()->whereKey($trip)->sole()->amount);
            ($this->post)("/trips/{$trip}/receive", ['received' => $n], WSTOCK_NURSE)->assertSessionHas('message.kind', 'done');
        }
    };
    $this->lies = fn (string $place, string $batch): ?ShelfStock => ($this->in)(fn (): ?ShelfStock => ShelfStock::query()->where(['place_id' => $place, 'batch' => $batch])->first());
    $this->take = fn (string $place, string $batch, int $amount, array $more = [], string $by = WSTOCK_NURSE) => ($this->as)($by)->post("/centre/stays/{$this->stay}/items", ['cupboard' => $place, 'lines' => [['stock' => ($this->lies)($place, $batch)?->id, 'amount' => $amount]], 'key' => (string) str()->uuid(), ...$more]);
    /** What the lines say is what lies there. */
    $this->fits = fn (): bool => ($this->in)(fn (): bool => ShelfStock::query()->get()->every(fn (ShelfStock $s): bool => $s->count === (int) ShelfMove::query()->where('stock_id', $s->id)->sum('amount')));
});

it('is gone when it is off, or when something it needs is off', function (string $key): void {
    $id = ($this->make)('Cupboard A', false);
    Update::query()->whereKey($key)->delete();
    app()->forgetScopedInstances();

    foreach (['/centre/beds/cupboards', "/centre/beds/cupboards/{$id}", "/centre/stays/{$this->stay}/items", '/centre/beds/cupboards/prices'] as $path) {
        ($this->as)(WSTOCK_OWNER)->get($path)->assertNotFound();
    }
})->with(['shelf', 'wards', 'ward-stock']);

it('lets each person do only their part', function (): void {
    $id = ($this->make)('Cupboard A', false);
    ($this->post)('', ['ward' => $this->ward, 'name' => 'Another', 'locked' => false], WSTOCK_NURSE)->assertForbidden();
    ($this->post)("/{$id}/send", ['lines' => [['item' => $this->drip, 'amount' => 1]]], WSTOCK_NURSE)->assertForbidden();
    ($this->post)("/{$id}/levels", ['item' => $this->drip, 'least' => 1, 'full' => 2], WSTOCK_NURSE)->assertForbidden();
    ($this->fill)($id, $this->drip, 5);
    ($this->take)($id, 'D1', 1, by: WSTOCK_PHARMACY)->assertForbidden();
    ($this->as)(WSTOCK_COUNTER)->get('/centre/beds/cupboards')->assertForbidden();
    ($this->as)(WSTOCK_NURSE)->get('/centre/beds/cupboards/prices')->assertForbidden();
});

it('opens a cupboard for a ward, once for each name', function (): void {
    ($this->post)('', ['ward' => '', 'name' => 'x', 'locked' => ''], WSTOCK_PHARMACY)->assertSessionHasErrors(['ward', 'name', 'locked']);
    ($this->make)('Cupboard A', false);
    ($this->post)('', ['ward' => $this->ward, 'name' => 'cupboard a', 'locked' => true], WSTOCK_PHARMACY)->assertSessionHasErrors('name');
    expect(($this->board)()['cupboards'])->toHaveCount(1)->and(($this->board)()['cupboards'][0])->toMatchArray(['name' => 'Cupboard A', 'ward' => 'Ward A', 'locked' => false]);
});

describe('from the shelf to the ward', function (): void {
    it('takes what ends first, and needs two people', function (): void {
        $id = ($this->make)('Cupboard A', false);
        ($this->send)($id, $this->plain, 12)->assertSessionHas('message.kind', 'done');
        // 10 of the batch that ends soon, 2 of the later one.
        $trips = ($this->in)(fn () => StockTrip::query()->orderByDesc('amount')->get());
        expect($trips->pluck('amount')->all())->toBe([10, 2])->and(($this->lies)($id, 'SOON'))->toBeNull();
        // The shelf has it no more, and the ward not yet.
        ($this->in)(fn () => expect(app(ShelfBook::class)->good(ShelfItem::query()->whereKey($this->plain)->sole(), Country::of($this->centre->country))->sum('count'))->toBe(28));
        ($this->post)("/trips/{$trips[0]->id}/receive", ['received' => 10], WSTOCK_PHARMACY)->assertSessionHas('message.kind', 'stopped');
        ($this->post)("/trips/{$trips[0]->id}/receive", ['received' => 10], WSTOCK_NURSE)->assertSessionHas('message.kind', 'done');
        ($this->post)("/trips/{$trips[0]->id}/receive", ['received' => 10], WSTOCK_SISTER)->assertSessionHas('message.kind', 'stopped');
        expect(($this->lies)($id, 'SOON')?->count)->toBe(10)->and(($this->fits)())->toBeTrue()->and(($this->board)()['receive'])->toHaveCount(1);
    });

    it('counts once when tapped twice', function (): void {
        $id = ($this->make)('Cupboard A', false);
        $key = (string) str()->uuid();
        ($this->send)($id, $this->drip, 5, ['key' => $key]);
        ($this->send)($id, $this->drip, 5, ['key' => $key])->assertSessionHas('message.kind', 'done');
        expect(($this->trips)())->toHaveCount(1);
    });

    it('writes nothing down when one thing is not there', function (): void {
        $id = ($this->make)('Cupboard A', false);
        ($this->post)("/{$id}/send", ['lines' => [['item' => $this->drip, 'amount' => 5], ['item' => $this->plain, 'amount' => 500]]], WSTOCK_PHARMACY)->assertSessionHas('message.kind', 'stopped');
        ($this->post)("/{$id}/send", ['lines' => []], WSTOCK_PHARMACY)->assertSessionHasErrors('lines');
        expect(($this->trips)())->toBe([])->and(($this->in)(fn (): int => ShelfStock::query()->where('batch', 'D1')->sum('count')))->toBe(50);
    });

    it('keeps in sight what did not arrive, until the shelf says what came out', function (string $end, int $shelf): void {
        $id = ($this->make)('Cupboard A', false);
        ($this->send)($id, $this->drip, 10);
        $trip = ($this->trips)()[0];
        ($this->post)("/trips/{$trip}/receive", ['received' => 11], WSTOCK_NURSE)->assertSessionHasErrors('received');
        ($this->post)("/trips/{$trip}/receive", ['received' => 7], WSTOCK_NURSE)->assertSessionHasErrors('words');
        ($this->post)("/trips/{$trip}/{$end}", ['words' => 'Too early'], WSTOCK_PHARMACY)->assertSessionHas('message.kind', 'stopped');
        ($this->post)("/trips/{$trip}/receive", ['received' => 7, 'words' => 'Only seven in the box'], WSTOCK_NURSE)->assertSessionHas('message.kind', 'done');
        expect(($this->board)(WSTOCK_PHARMACY)['missing'])->toHaveCount(1)->and(($this->board)()['missing'])->toBe([]);
        ($this->post)("/trips/{$trip}/{$end}", ['words' => 'x'], WSTOCK_PHARMACY)->assertSessionHasErrors('words');
        ($this->post)("/trips/{$trip}/{$end}", ['words' => 'Looked in the trolley'], WSTOCK_NURSE)->assertForbidden();
        ($this->post)("/trips/{$trip}/{$end}", ['words' => 'Looked in the trolley'], WSTOCK_PHARMACY)->assertSessionHas('message.kind', 'done');
        ($this->post)("/trips/{$trip}/{$end}", ['words' => 'Looked in the trolley'], WSTOCK_PHARMACY)->assertSessionHas('message.kind', 'stopped');
        ($this->in)(fn () => expect(ShelfStock::query()->whereNotIn('place_id', ShelfPlace::wards())->where('batch', 'D1')->sum('count'))->toBe($shelf)->and(ShelfStock::query()->whereIn('place_id', ShelfPlace::query()->select('id')->where('way', true))->sum('count'))->toBe(0));
        expect(($this->lies)($id, 'D1')?->count)->toBe(7)->and(($this->fits)())->toBeTrue()->and(($this->board)(WSTOCK_PHARMACY)['missing'])->toBe([]);
    })->with([['found', 43], ['lost', 40]]);

    it('goes back to where it came from, also with two people', function (): void {
        $id = ($this->make)('Cupboard A', false);
        ($this->fill)($id, $this->drip, 10);
        $stock = ($this->lies)($id, 'D1')->id;
        ($this->post)("/{$id}/back", ['stock' => $stock, 'amount' => 11], WSTOCK_NURSE)->assertSessionHasErrors('amount');
        ($this->post)("/{$id}/back", ['stock' => $stock, 'amount' => 10], WSTOCK_NURSE)->assertSessionHas('message.kind', 'done');
        $trip = ($this->trips)()[0];
        ($this->post)("/trips/{$trip}/receive", ['received' => 10], WSTOCK_SISTER)->assertSessionHas('message.kind', 'stopped');
        ($this->post)("/trips/{$trip}/receive", ['received' => 10], WSTOCK_KEEPER)->assertSessionHas('message.kind', 'done');
        ($this->in)(fn () => expect(ShelfStock::query()->with('place')->where('count', '>', 0)->where('batch', 'D1')->get()->map(fn (ShelfStock $s): array => [$s->place->name, $s->count])->all())->toBe([['Main shelf', 50]]));
        ($this->post)("/{$id}/close", [], WSTOCK_PHARMACY)->assertSessionHas('message.kind', 'done');
        ($this->as)(WSTOCK_NURSE)->get("/centre/beds/cupboards/{$id}")->assertNotFound();
    });

    it('does not close while something lies there or is on the way', function (): void {
        $id = ($this->make)('Cupboard A', false);
        ($this->send)($id, $this->drip, 1);
        ($this->post)("/{$id}/close", [], WSTOCK_PHARMACY)->assertSessionHas('message.kind', 'stopped');
        ($this->post)('/trips/'.($this->trips)()[0].'/receive', ['received' => 1], WSTOCK_NURSE);
        ($this->post)("/{$id}/close", [], WSTOCK_PHARMACY)->assertSessionHas('message.kind', 'stopped');
    });
});

describe('levels', function (): void {
    it('says what runs low, and how many fill it up', function (): void {
        $id = ($this->make)('Cupboard A', false);
        ($this->post)("/{$id}/levels", ['item' => $this->drip, 'least' => 5, 'full' => 4], WSTOCK_PHARMACY)->assertSessionHasErrors('full');
        ($this->post)("/{$id}/levels", ['item' => $this->drip, 'least' => 5, 'full' => 20], WSTOCK_PHARMACY)->assertSessionHas('message.kind', 'done');
        expect(($this->board)()['cupboards'][0]['low'])->toHaveCount(1);
        ($this->fill)($id, $this->drip, 6);
        expect(($this->board)()['cupboards'][0]['low'])->toBe([]);
        ($this->send)($id, $this->drip, 3);
        $row = collect(($this->see)($id, WSTOCK_PHARMACY)['shelf'])->firstWhere('id', $this->drip);
        expect($row)->toMatchArray(['there' => 41, 'ask' => 11]);
    });
});

describe('taken for a patient', function (): void {
    it('counts down at once, stands with the patient, and can be taken back', function (): void {
        $id = ($this->make)('Cupboard A', false);
        ($this->fill)($id, $this->drip, 10);
        $key = (string) str()->uuid();
        ($this->take)($id, 'D1', 3, ['key' => $key])->assertRedirect("/centre/stays/{$this->stay}/items")->assertSessionHas('message.kind', 'done');
        ($this->take)($id, 'D1', 3, ['key' => $key]);
        expect(($this->lies)($id, 'D1')->count)->toBe(7);
        $move = ($this->in)(fn (): ShelfMove => ShelfMove::query()->where('kind', 'ward')->sole());
        expect($move->patient_id)->toBe($this->patient)->and($move->amount)->toBe(-3);
        $page = ($this->props)("/centre/stays/{$this->stay}/items", WSTOCK_NURSE, 'items');
        expect($page['uses'])->toHaveCount(1)->and($page['uses'][0])->toMatchArray(['amount' => 3, 'batch' => 'D1', 'by' => 'Grace', 'day' => '2027-09-20', 'undone' => null]);
        $undo = fn (string $words) => ($this->as)(WSTOCK_NURSE)->post("/centre/stays/{$this->stay}/items/{$page['uses'][0]['id']}/undo", ['words' => $words]);
        $undo('')->assertSessionHasErrors('words');
        $undo('Wrong patient')->assertSessionHas('message.kind', 'done');
        $undo('Wrong patient')->assertSessionHas('message.kind', 'stopped');
        expect(($this->lies)($id, 'D1')->count)->toBe(10)->and(($this->fits)())->toBeTrue();
    });

    it('stops when it is not there, has ended, or was pulled back', function (): void {
        $id = ($this->make)('Cupboard A', false);
        ($this->fill)($id, $this->plain, 10);
        ($this->take)($id, 'SOON', 11)->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'Only 10'));
        ($this->take)($id, 'SOON', 0)->assertSessionHasErrors();
        ($this->in)(fn () => ShelfPull::create(['number' => 1, 'item_id' => $this->plain, 'batch' => 'SOON', 'batch_plain' => NoticeDesk::plain('SOON'), 'why' => 'Test']));
        ($this->take)($id, 'SOON', 1)->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'pulled back'));
        expect(($this->see)($id)['stock'][0]['state'])->toBe('pulled');
        expect(($this->lies)($id, 'SOON')->count)->toBe(10);
    });

    it('stops when it has ended', function (): void {
        $id = ($this->make)('Cupboard A', false);
        ($this->fill)($id, $this->plain, 10);
        $this->travelTo(new DateTimeImmutable('2027-10-11 10:00', new DateTimeZone('Africa/Johannesburg')));
        ($this->take)($id, 'SOON', 1)->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'has ended'));
        expect(($this->board)()['cupboards'][0]['bad'])->toBe(1);
    });

    it('stops when the stay is over', function (): void {
        $id = ($this->make)('Cupboard A', false);
        ($this->fill)($id, $this->drip, 5);
        ($this->in)(fn () => Stay::query()->whereKey($this->stay)->update(['state' => 'gone', 'ended_at' => now()]));
        ($this->take)($id, 'D1', 1)->assertSessionHas('message.kind', 'stopped');
        expect(($this->lies)($id, 'D1')->count)->toBe(5);
    });

    it('takes nothing out of the shelf itself, and nothing out of another cupboard', function (): void {
        [$a, $b] = [($this->make)('Cupboard A', false), ($this->make)('Cupboard B', false)];
        ($this->fill)($b, $this->drip, 5);
        $main = ($this->in)(fn (): string => ShelfPlace::query()->where('name', 'Main shelf')->sole()->id);
        ($this->take)($main, 'D1', 1)->assertNotFound();
        ($this->as)(WSTOCK_NURSE)->post("/centre/stays/{$this->stay}/items", ['cupboard' => $a, 'lines' => [['stock' => ($this->lies)($b, 'D1')->id, 'amount' => 1]], 'key' => (string) str()->uuid()])->assertNotFound();
        expect(($this->lies)($b, 'D1')->count)->toBe(5);
    });
});

describe('a locked cupboard', function (): void {
    it('is the only place for medicines of the book', function (): void {
        $open = ($this->make)('Cupboard A', false);
        ($this->send)($open, $this->strong, 2)->assertSessionHas('message.kind', 'stopped');
        ($this->post)("/{$open}/levels", ['item' => $this->strong, 'least' => 1, 'full' => 2], WSTOCK_PHARMACY)->assertSessionHasErrors('item');
        $locked = ($this->make)('Safe A', true);
        ($this->fill)($locked, $this->strong, 6);
        expect(($this->lies)($locked, 'S1')?->count)->toBe(6);
        ($this->post)("/{$locked}/waste", ['stock' => ($this->lies)($locked, 'S1')->id, 'amount' => 1, 'why' => 'broken'], WSTOCK_NURSE)->assertSessionHas('message.kind', 'stopped');
    });

    it('needs a second name, never of the same person, and keeps the balance', function (): void {
        $id = ($this->make)('Safe A', true);
        ($this->fill)($id, $this->strong, 6);
        ($this->take)($id, 'S1', 2);
        $move = ($this->in)(fn (): int => ShelfMove::query()->where('kind', 'ward')->sole()->id);
        expect(($this->board)()['seconds'])->toBe([])->and(($this->board)(WSTOCK_SISTER)['seconds'])->toHaveCount(1);
        ($this->post)("/lines/{$move}/second", [], WSTOCK_NURSE)->assertSessionHas('message.kind', 'stopped');
        ($this->post)("/lines/{$move}/second", [], WSTOCK_SISTER)->assertSessionHas('message.kind', 'done');
        ($this->post)("/lines/{$move}/second", [], WSTOCK_PHARMACY)->assertSessionHas('message.kind', 'stopped');
        $lines = ($this->see)($id)['lines'];
        expect(array_column($lines, 'balance'))->toBe([4, 6])->and($lines[0])->toMatchArray(['second' => 'Lindi', 'waits' => false, 'patient' => 'Nomvula Sibiya']);
    });
});

it('counts by hand, and wants a reason for each difference', function (): void {
    $id = ($this->make)('Cupboard A', false);
    ($this->fill)($id, $this->drip, 10);
    $stock = ($this->lies)($id, 'D1')->id;
    ($this->post)("/{$id}/count", ['lines' => [$stock => ['found' => null]]], WSTOCK_NURSE)->assertSessionHas('message.kind', 'stopped');
    ($this->post)("/{$id}/count", ['lines' => [$stock => ['found' => 9]]], WSTOCK_NURSE)->assertSessionHasErrors("lines.{$stock}");
    $key = (string) str()->uuid();
    ($this->post)("/{$id}/count", ['lines' => [$stock => ['found' => 9, 'why' => 'One was open']], 'key' => $key], WSTOCK_NURSE)->assertSessionHas('message.kind', 'done');
    ($this->post)("/{$id}/count", ['lines' => [$stock => ['found' => 8, 'why' => 'One was open']], 'key' => $key], WSTOCK_NURSE);
    expect(($this->lies)($id, 'D1')->count)->toBe(9)->and(($this->board)()['cupboards'][0]['counted'])->toMatchArray(['by' => 'Grace', 'differences' => 1]);
});

it('throws away with a reason', function (): void {
    $id = ($this->make)('Cupboard A', false);
    ($this->fill)($id, $this->drip, 10);
    $stock = ($this->lies)($id, 'D1')->id;
    ($this->post)("/{$id}/waste", ['stock' => $stock, 'amount' => 2, 'why' => ''], WSTOCK_NURSE)->assertSessionHasErrors('why');
    ($this->post)("/{$id}/waste", ['stock' => $stock, 'amount' => 2, 'why' => 'broken'], WSTOCK_NURSE)->assertSessionHas('message.kind', 'done');
    expect(($this->lies)($id, 'D1')->count)->toBe(8)->and(array_sum(($this->board)()['chart']['thrown']))->toBe(1);
});

it('keeps the shelf and the wards apart', function (): void {
    $id = ($this->make)('Cupboard A', false);
    ($this->fill)($id, $this->plain, 40);
    $stock = ($this->lies)($id, 'LATE')->id;
    ($this->as)(WSTOCK_OWNER)->post('/centre/shelf/waste', [])->assertStatus(404);
    // Everything lies on the ward now. The shelf has nothing to give.
    ($this->in)(function () use ($stock): void {
        expect(app(ShelfBook::class)->good(ShelfItem::query()->whereKey($this->plain)->sole(), Country::of($this->centre->country)))->toHaveCount(0);
        $me = StaffMember::query()->orderBy('id')->first();
        expect(fn () => app(ShelfBook::class)->waste(ShelfStock::query()->whereKey($stock)->sole(), 1, 'broken', '', (string) str()->uuid(), $me))->toThrow(Refusal::class);
        expect(fn () => app(ShelfBook::class)->bring(ShelfStock::query()->where('batch', 'D1')->sole(), 'cupboard a', 1, (string) str()->uuid(), $me))->toThrow(Refusal::class);
    });
});

describe('what is charged', function (): void {
    beforeEach(function (): void {
        $this->box = ($this->make)('Cupboard A', false);
        ($this->fill)($this->box, $this->drip, 10);
        ($this->fill)($this->box, $this->plain, 10);
        ($this->in)(function (): void {
            $owner = StaffMember::query()->get()->firstWhere('phone', (string) Phone::from(WSTOCK_OWNER));
            $other = StaffMember::query()->get()->firstWhere('name', 'Grace')->id;
            $this->price = StayItem::create(['name' => 'Drip set', 'unit' => 'once', 'ward_id' => null, 'made_by' => $owner->id])->id;
            $this->minute = StayItem::create(['name' => 'Theatre', 'unit' => 'minute', 'ward_id' => null, 'made_by' => $owner->id])->id;
            $list = StayList::create(['scheme' => null, 'plan' => null, 'starts_on' => '2027-09-01', 'made_by' => $owner->id])->id;
            StayListPrice::create(['list_id' => $list, 'item_id' => $this->price, 'cents' => 12_550]);
            StayList::query()->whereKey($list)->update(['state' => 'agreed', 'sent_by' => $owner->id, 'sent_at' => now(), 'agreed_by' => $other, 'agreed_at' => now()]);
        });
        $this->list = fn (): array => ($this->props)('/centre/beds/cupboards/prices', WSTOCK_OWNER, 'list');
    });

    it('says what has no price, and counts with the list of the hospital', function (): void {
        ($this->take)($this->box, 'D1', 2);
        ($this->take)($this->box, 'SOON', 3);
        $costs = fn (): array => ($this->props)("/centre/stays/{$this->stay}/items", WSTOCK_OWNER, 'items')['costs'];
        expect($costs())->toMatchArray(['cents' => 0, 'without' => 2])->and(($this->list)()['stays'][0])->toMatchArray(['cents' => 0, 'without' => 2])->and(($this->board)(WSTOCK_OWNER)['charges'])->toBe(2);
        ($this->post)('/prices', ['item' => $this->drip], WSTOCK_OWNER)->assertSessionHasErrors('price');
        ($this->post)('/prices', ['item' => $this->drip, 'price' => $this->minute], WSTOCK_OWNER)->assertSessionHas('message.kind', 'stopped');
        ($this->post)('/prices', ['item' => $this->drip, 'price' => $this->price], WSTOCK_OWNER)->assertSessionHas('message.kind', 'done');
        ($this->post)('/prices', ['item' => $this->plain, 'free' => true], WSTOCK_OWNER)->assertSessionHas('message.kind', 'done');
        expect($costs())->toMatchArray(['cents' => 25_100, 'without' => 0])->and(($this->list)()['stays'][0]['today'])->toBe(25_100)->and(($this->board)(WSTOCK_OWNER)['charges'])->toBe(0);
        // The newest word counts, and the older one stays.
        ($this->post)('/prices', ['item' => $this->drip, 'free' => true], WSTOCK_OWNER);
        expect($costs()['cents'])->toBe(0)->and(($this->in)(fn (): int => ChargeLink::query()->count()))->toBe(3);
    });

    it('is not shown to a nurse, and stands ready for whoever counts the costs', function (): void {
        ($this->take)($this->box, 'D1', 2);
        ($this->post)('/prices', ['item' => $this->drip, 'price' => $this->price], WSTOCK_OWNER);
        expect(($this->props)("/centre/stays/{$this->stay}/items", WSTOCK_NURSE, 'items')['costs'])->toBeNull();
        $make = ($this->props)("/centre/stays/{$this->stay}/case", WSTOCK_COUNTER, 'file')['costs']['make'];
        expect((array) $make['used'])->toBe([$this->price => 2]);
        Update::query()->whereKey('ward-stock')->delete();
        app()->forgetScopedInstances();
        expect(($this->props)("/centre/stays/{$this->stay}/case", WSTOCK_COUNTER, 'file')['costs']['make']['used'])->toBeNull();
    });
});

it('works in the app of the care team', function (): void {
    $id = ($this->make)('Safe A', true);
    ($this->fill)($id, $this->drip, 10);
    $api = fn (string $method, string $path, array $said = [], string $by = WSTOCK_NURSE) => ($this->as)($by)->withHeaders(['Accept' => 'application/json'])->{$method.'Json'}($path, $said);
    $api('get', '/centre/beds/cupboards')->assertOk()->assertJsonPath('page.cupboards.0.name', 'Safe A');
    $stock = $api('get', "/centre/beds/cupboards/{$id}")->assertOk()->json('page.stock.0.id');
    $api('post', "/centre/stays/{$this->stay}/items", ['cupboard' => $id, 'lines' => [['stock' => $stock, 'amount' => 1]], 'key' => (string) str()->uuid()])->assertOk()->assertJsonPath('message.kind', 'done');
    $line = $api('get', '/centre/beds/cupboards', by: WSTOCK_SISTER)->json('page.seconds.0.id');
    $api('post', "/centre/beds/cupboards/lines/{$line}/second", by: WSTOCK_SISTER)->assertOk();
    $api('post', "/centre/beds/cupboards/{$id}/count", ['lines' => [$stock => ['found' => 9]], 'key' => (string) str()->uuid()])->assertOk()->assertJsonPath('message.text', 'Everything fits.');
});

it('keeps its lines', function (): void {
    $id = ($this->make)('Cupboard A', false);
    ($this->fill)($id, $this->drip, 10);
    ($this->take)($id, 'D1', 2);

    foreach ([fn () => StockUse::query()->delete(), fn () => StockUse::query()->update(['amount' => 1]), fn () => StockTrip::query()->update(['amount' => 1]), fn () => StockTrip::query()->delete(), fn () => StockTrip::query()->update(['received_by' => DB::raw('made_by')]), fn () => StockCount::query()->delete(), fn () => ChargeLink::query()->update(['stay_item_id' => null])] as $change) {
        expect(fn () => ($this->in)($change))->toThrow(QueryException::class);
    }
});

it('hides what lies on a ward from somebody who does not work there now', function (): void {
    $id = ($this->make)('Cupboard A', false);
    ($this->fill)($id, $this->drip, 10);
    Update::query()->updateOrCreate(['key' => 'ward-access'], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    ($this->in)(fn () => WardAccessRule::create(['on' => true, 'before_minutes' => 30, 'after_minutes' => 30, 'open_minutes' => 60, 'always' => ['hospital-pharmacist'], 'words' => 'x', 'made_by' => StaffMember::query()->first()->id]));
    app()->forgetScopedInstances();
    $stock = ($this->lies)($id, 'D1')->id;
    ($this->as)(WSTOCK_NURSE)->get("/centre/beds/cupboards/{$id}")->assertNotFound();
    ($this->post)("/{$id}/waste", ['stock' => $stock, 'amount' => 1, 'why' => 'broken'], WSTOCK_NURSE)->assertNotFound();
    ($this->post)("/{$id}/back", ['stock' => $stock, 'amount' => 1], WSTOCK_NURSE)->assertNotFound();
    ($this->post)("/{$id}/count", ['lines' => [$stock => ['found' => 1, 'why' => 'xxxx']]], WSTOCK_NURSE)->assertNotFound();
    expect(($this->board)()['cupboards'])->toBe([])->and(($this->board)(WSTOCK_KEEPER)['cupboards'])->toHaveCount(1)->and(($this->lies)($id, 'D1')->count)->toBe(10);
});
