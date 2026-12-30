<?php

declare(strict_types=1);

use App\BillCheck\BillSide;
use App\BillCheck\Compare;
use App\BillCheck\PriceFix;
use App\Bills\Bill;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\StayFinal\StayFinal;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\StayItem;
use App\Wards\StayList;
use App\Wards\StayListPrice;
use App\Wards\Ward;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const BCHECK_OWNER = '0821990001';
const BCHECK_BILLS = '0821990002';
const BCHECK_MONEY = '0821990003';
const BCHECK_NURSE = '0821990004';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-20 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', BCHECK_OWNER, 'hospital');

    foreach (['wards', 'stay-ahead', 'admissions', 'stay-prices', 'stay-cases', 'stay-final', 'patient-money', 'match-payments', 'finance', 'claims', 'bill-check'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[BCHECK_BILLS, 'Bella', ['billing-and-claims']], [BCHECK_MONEY, 'Finn', ['centre-finance']], [BCHECK_NURSE, 'Grace', ['ward-nurse']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $ward = Ward::create(['name' => 'Ward A'])->id;
        $item = fn (string $name, string $unit, ?string $of): string => StayItem::create(['name' => $name, 'unit' => $unit, 'ward_id' => $of, 'made_by' => $owner->id])->id;
        [$this->night, $this->pack] = [$item('Night A', 'night', $ward), $item('Pack', 'once', null)];
        $this->list = StayList::create(['scheme' => null, 'plan' => null, 'starts_on' => '2027-09-01', 'made_by' => $owner->id])->id;
        StayListPrice::create(['list_id' => $this->list, 'item_id' => $this->night, 'cents' => 200_000]);
        StayListPrice::create(['list_id' => $this->list, 'item_id' => $this->pack, 'cents' => 50_001]);
        StayList::query()->whereKey($this->list)->update(['state' => 'agreed', 'sent_by' => $owner->id, 'sent_at' => now()->subDays(20), 'agreed_by' => StaffMember::query()->get()->firstWhere('name', 'Bella')->id, 'agreed_at' => now()->subDays(20)]);

        // Two people, two nights each.
        foreach (['Nomvula', 'Sipho'] as $i => $first) {
            $patient = app(PatientBook::class)->register(new PatientDetails($first, 'Dube', '1983-02-25', 'female', 'none', null, null, 'cash', null), [], 40, $owner)->id;
            [$in, $out] = [now()->subDays(2)->addHour(), now()->subHours(2 + $i)];
            $stay = Stay::create(['number' => $i + 1, 'patient_id' => $patient, 'why' => 'A secret reason', 'state' => 'gone', 'way' => 'home', 'asked_by' => $owner->id, 'asked_at' => $in, 'in_at' => $in, 'ended_at' => $out, 'ended_by' => $owner->id, 'key' => (string) str()->uuid()])->id;
            BedTime::create(['stay_id' => $stay, 'patient_id' => $patient, 'bed_id' => Bed::create(['ward_id' => $ward, 'name' => (string) $i])->id, 'from_at' => $in, 'until_at' => $out, 'given_by' => $owner->id, 'freed_by' => $owner->id]);
            $this->{$first} = $stay;
        }
    });
    $key = fn (): string => (string) str()->uuid();
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/bill-check');
    $this->write = fn (string $stay, int $packs = 1) => ($this->as)(BCHECK_BILLS)->post("/centre/stay-bills/{$stay}", ['list' => ($this->in)(fn () => StayList::query()->where('state', 'agreed')->orderByDesc('id')->firstOrFail()->id), 'lines' => [['item' => $this->night, 'count' => 2, 'why' => ''], ['item' => $this->pack, 'count' => $packs, 'why' => 'On paper']], 'left' => [], 'words' => '', 'key' => $key()])->assertSessionHasNoErrors();
    $this->old = fn (string $words, ?int $count, string $amount, ?string $item): array => ['words' => $words, 'count' => $count, 'amount' => $amount, 'item' => $item ?? 'none'];
    $this->say = fn (string $stay, array $lines, string $total, string $by = BCHECK_BILLS) => ($this->as)($by)->post("/centre/bill-check/{$stay}", ['lines' => $lines, 'total' => $total, 'key' => $key()]);
    $this->file = fn (string $stay, string $more = ''): array => ($this->as)(BCHECK_BILLS)->get("/centre/bill-check/{$stay}{$more}")->assertOk()->viewData('page')['props']['file'];
    $this->board = fn (string $by = BCHECK_BILLS): array => ($this->as)($by)->get('/centre/bill-check')->assertOk()->viewData('page')['props']['board'];
    $this->row = fn (string $stay): array => collect(($this->board)()['rows'])->firstWhere('id', $stay);
    $this->fix = fn (string $cents, string $by = BCHECK_BILLS, array $more = []) => ($this->as)($by)->post('/centre/bill-check/prices', ['list' => $this->list, 'item' => $this->night, 'cents' => $cents, 'words' => 'Agreement of September, page 2', 'key' => $key(), ...$more]);
    $this->answer = fn (string $step, array $said, string $by = BCHECK_MONEY) => ($this->as)($by)->post('/centre/bill-check/prices/'.($this->in)(fn () => PriceFix::query()->latest()->firstOrFail()->id)."/{$step}", $said);
    // The old system took R 100,50 more for a night.
    $this->higher = [($this->old)('NIGHT WARD A', 2, '4201', $this->night), ($this->old)('Pack', 1, '500,01', $this->pack)];
});

it('compares in cents, and the lines together are the difference of the totals', function (): void {
    $ours = [['item' => 'a', 'name' => 'A', 'unit' => 'night', 'count' => 3, 'cents' => 100, 'found' => 3, 'why' => ''], ['item' => 'b', 'name' => 'B', 'unit' => 'once', 'count' => 1, 'cents' => 777, 'found' => 0, 'why' => ''], ['item' => 'c', 'name' => 'C', 'unit' => 'once', 'count' => 2, 'cents' => 50, 'found' => 2, 'why' => ''], ['item' => 'd', 'name' => 'D', 'unit' => 'once', 'count' => 1, 'cents' => 9, 'found' => 1, 'why' => ''], ['item' => 'z', 'name' => 'Z', 'unit' => 'once', 'count' => 0, 'cents' => 9, 'found' => 1, 'why' => 'x']];
    $theirs = [['words' => 'a one', 'count' => 1, 'cents' => 110, 'item' => 'a'], ['words' => 'a two', 'count' => 2, 'cents' => 220, 'item' => 'a'], ['words' => 'C', 'count' => 3, 'cents' => 150, 'item' => 'c'], ['words' => 'D', 'count' => null, 'cents' => 9, 'item' => 'd'], ['words' => 'Strange', 'count' => 1, 'cents' => -40, 'item' => null], ['words' => 'strange ', 'count' => 1, 'cents' => 1, 'item' => null]];
    $rows = Compare::of($ours, $theirs);
    expect(array_column($rows, 'state', 'name'))->toBe(['A' => 'price', 'B' => 'ours', 'C' => 'count', 'D' => 'same', 'Strange' => 'theirs'])
        ->and(array_column($rows, 'off', 'name'))->toBe(['A' => 30, 'B' => -777, 'C' => 50, 'D' => 0, 'Strange' => -39])
        ->and(array_sum(array_column($rows, 'off')))->toBe(array_sum(array_column($theirs, 'cents')) - array_sum(array_map(fn (array $l): int => $l['count'] * $l['cents'], $ours)))
        ->and($rows[0]['each'])->toBe(110)->and($rows[0]['words'])->toBe(['a one', 'a two']);
    // Not a whole number of cents for one: nobody guesses a price.
    expect(Compare::of([], [['words' => 'x', 'count' => 3, 'cents' => 100, 'item' => 'a']])[0]['each'])->toBeNull();
});

it('is gone when it is off, and closed for whoever does not work with bills', function (): void {
    ($this->as)(BCHECK_NURSE)->get('/centre/bill-check')->assertForbidden();
    ($this->as)(BCHECK_NURSE)->get("/centre/bill-check/{$this->Nomvula}")->assertForbidden();
    ($this->write)($this->Nomvula);
    expect(json_encode(($this->file)($this->Nomvula)))->not->toContain('secret');
    Update::query()->where('key', 'bill-check')->update(['state' => 'back']);
    ($this->as)(BCHECK_BILLS)->get('/centre/bill-check')->assertNotFound();
    ($this->fix)('2100')->assertNotFound();
});

it('shows ours only after somebody has typed the old one', function (): void {
    expect(($this->row)($this->Nomvula)['state'])->toBe('bill');
    ($this->say)($this->Nomvula, $this->higher, '4701,01')->assertSessionHas('message.kind', 'stopped');
    ($this->write)($this->Nomvula);
    expect(($this->row)($this->Nomvula))->toMatchArray(['state' => 'todo', 'ours' => null])->and(($this->file)($this->Nomvula))->toMatchArray(['ours' => null, 'rows' => []]);
    ($this->say)($this->Nomvula, $this->higher, '4701')->assertSessionHasErrors('total');
    ($this->say)($this->Nomvula, [($this->old)('Night', 2, '1,520', $this->night)], '1520')->assertSessionHasErrors('lines.0.amount');
    ($this->say)($this->Nomvula, [($this->old)('Night', 2, '1520', '')], '1520')->assertSessionHasErrors('lines.0.item');
    ($this->say)($this->Nomvula, $this->higher, '4701,01')->assertSessionHasNoErrors();
    $file = ($this->file)($this->Nomvula);
    expect($file)->toMatchArray(['ours' => 450_001])->and($file['theirs']['total'])->toBe(470_101)->and(array_column($file['rows'], 'state'))->toBe(['price', 'same'])->and(array_column($file['rows'], 'off'))->toBe([20_100, 0])
        ->and((array) $file['names'])->toMatchArray(['night ward a' => $this->night]);
});

it('takes a reason as long as both say the same', function (): void {
    ($this->write)($this->Nomvula);
    ($this->say)($this->Nomvula, $this->higher, '4701,01');
    $reason = fn (string $print, string $why, string $words = '') => ($this->as)(BCHECK_BILLS)->post("/centre/bill-check/{$this->Nomvula}/reason", ['print' => $print, 'reason' => $why, 'words' => $words]);
    [$night, $pack] = array_column(($this->file)($this->Nomvula)['rows'], 'print');
    $reason($night, 'theirs')->assertSessionHasErrors('words');
    $reason($pack, 'open')->assertSessionHas('message.kind', 'stopped');
    $reason($night, 'price')->assertSessionHasNoErrors();
    expect(($this->row)($this->Nomvula)['state'])->toBe('open');
    $reason($night, 'theirs', 'Old price of last year')->assertSessionHasNoErrors();
    expect(($this->row)($this->Nomvula)['state'])->toBe('clear')->and(($this->board)()['signs'])->toBe([]);
    // The other system says something new.
    ($this->say)($this->Nomvula, [($this->old)('Night ward a', 2, '4300', $this->night), $this->higher[1]], '4800,01');
    expect(($this->row)($this->Nomvula)['state'])->toBe('open');
    $reason($night, 'theirs', 'Old price')->assertSessionHas('message.kind', 'stopped');
});

it('finds the price behind many bills, and repairs it with two people', function (): void {
    foreach ([$this->Nomvula, $this->Sipho] as $stay) {
        ($this->write)($stay);
        ($this->say)($stay, $this->higher, '4701,01');
    }

    expect(($this->board)()['signs'])->toHaveCount(1)->and(($this->board)()['signs'][0])->toMatchArray(['name' => 'Night A', 'ours' => 200_000, 'theirs' => 210_050, 'bills' => 2, 'off' => 40_200])->and(($this->board)()['row'])->toBe(0);
    ($this->fix)('2000')->assertSessionHasErrors('cents');
    ($this->fix)('2100,50', BCHECK_NURSE)->assertForbidden();
    ($this->fix)('2100,50')->assertSessionHasNoErrors();
    ($this->fix)('2200')->assertSessionHas('message.kind', 'stopped');
    // Whoever says yes types it from the paper, and does not read it here.
    expect(($this->board)(BCHECK_MONEY)['fixes'][0]['cents'])->toBeNull()->and(($this->board)()['fixes'][0]['cents'])->toBe(210_050)->and(($this->board)()['signs'])->toBe([]);
    ($this->answer)('yes', ['cents' => '2100,50'], BCHECK_BILLS)->assertForbidden();
    ($this->answer)('yes', ['cents' => '2100'])->assertSessionHasErrors('cents');
    ($this->answer)('yes', ['cents' => '2100,50'])->assertSessionHasNoErrors();
    ($this->answer)('no', ['words' => 'Too late'])->assertSessionHas('message.kind', 'stopped');
    // The old list stays as it was, the new one counts from the same day.
    [$old, $new] = ($this->in)(fn (): array => [StayListPrice::query()->where(['list_id' => $this->list, 'item_id' => $this->night])->sole()->cents, StayList::query()->where('from_id', $this->list)->sole()]);
    expect($old)->toBe(200_000)->and($new)->starts_on->toBe('2027-09-01')->state->toBe('agreed')->and(($this->in)(fn () => StayListPrice::query()->where('list_id', $new->id)->pluck('cents', 'item_id')->all()))->toEqual([$this->night => 210_050, $this->pack => 50_001]);
    expect(($this->row)($this->Nomvula))->toMatchArray(['state' => 'open', 'old' => true])->and(($this->board)()['signs'])->toBe([]);

    foreach ([$this->Nomvula, $this->Sipho] as $stay) {
        ($this->as)(BCHECK_BILLS)->post("/centre/bill-check/{$stay}/again", ['key' => (string) str()->uuid()])->assertSessionHasNoErrors();
    }

    expect(($this->row)($this->Nomvula))->toMatchArray(['state' => 'same', 'ours' => 470_101, 'theirs' => 470_101, 'old' => false])->and(($this->board)()['row'])->toBe(2)->and(array_sum(($this->board)()['chart']['same']))->toBe(2)
        ->and(($this->in)(fn () => StayFinal::query()->where('stay_id', $this->Nomvula)->count()))->toBe(2);
    ($this->as)(BCHECK_BILLS)->post("/centre/bill-check/{$this->Nomvula}/again", ['key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'stopped');
});

it('lets nobody say yes to the own repair, also when the role could', function (): void {
    ($this->fix)('2100,50', BCHECK_MONEY)->assertSessionHasNoErrors();
    ($this->answer)('yes', ['cents' => '2100,50'])->assertSessionHas('message.kind', 'stopped');
    ($this->answer)('no', ['words' => 'The paper says 2000'], BCHECK_OWNER)->assertSessionHasNoErrors();
    expect(($this->board)()['fixes'][0])->toMatchArray(['state' => 'no'])->and(($this->in)(fn () => StayList::query()->count()))->toBe(1);
});

it('never changes a bill that is made', function (): void {
    ($this->write)($this->Nomvula);
    ($this->as)(BCHECK_BILLS)->post("/centre/stay-bills/{$this->Nomvula}/close", ['draft' => ($this->in)(fn () => StayFinal::query()->sole()->id), 'read' => true, 'others' => true, 'billTo' => ''])->assertSessionHasNoErrors();
    ($this->say)($this->Nomvula, $this->higher, '4701,01');
    ($this->fix)('2100,50');
    ($this->answer)('yes', ['cents' => '2100,50']);
    expect(($this->row)($this->Nomvula))->toMatchArray(['made' => true, 'old' => true, 'state' => 'open']);
    ($this->as)(BCHECK_BILLS)->post("/centre/bill-check/{$this->Nomvula}/again", ['key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'stopped');
    expect(($this->in)(fn () => Bill::query()->sole()->total_cents))->toBe(450_001);
});

it('tries the amounts with made-up medical aids, and sends no name', function (): void {
    ($this->write)($this->Nomvula);
    ($this->say)($this->Nomvula, $this->higher, '4701,01');
    expect(($this->file)($this->Nomvula)['aids'])->toBe(['here' => true, 'rows' => null]);
    $rows = ($this->file)($this->Nomvula, '?aids=1')['aids']['rows'];
    expect($rows)->toHaveCount(3)->and(array_column($rows, 'good'))->toBe([true, true, true])->and(array_map(fn (array $r): int => $r['paid'] + $r['own'], $rows))->toBe([450_001, 450_001, 450_001])->and($rows[1]['paid'])->toBe(320_000 + 40_000);
});

it('is kept by the database: nothing typed is changed, and one person is never two', function (): void {
    ($this->write)($this->Nomvula);
    ($this->say)($this->Nomvula, $this->higher, '4701,01');
    ($this->fix)('2100,50');
    $try = fn (Closure $work) => fn () => ($this->in)(fn () => DB::transaction($work));
    expect($try(fn () => BillSide::query()->update(['total_cents' => 1])))->toThrow(QueryException::class)
        ->and($try(fn () => PriceFix::query()->update(['cents' => 1])))->toThrow(QueryException::class)
        ->and($try(fn () => PriceFix::query()->update(['state' => 'yes', 'answered_by' => PriceFix::query()->sole()->made_by, 'answered_at' => now(), 'new_list_id' => $this->list])))->toThrow(QueryException::class);
    $theirs = openCentre('Theirs', '0821990099', 'hospital');
    at($this, '0821990099', $theirs)->get("/centre/bill-check/{$this->Nomvula}")->assertNotFound();
});
