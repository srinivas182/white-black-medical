<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Bills\BillLine;
use App\Bills\CashDesk;
use App\Bills\Drawer;
use App\Bills\Drawers;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Bills\Safe;
use App\Bills\SafeMove;
use App\Buying\BuyRequest;
use App\Buying\Order;
use App\Buying\OrderDesk;
use App\Buying\OrderLine;
use App\Buying\OrderReturn;
use App\Buying\Returns;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Finance\BankDesk;
use App\Finance\BankLine;
use App\Finance\CentreCost;
use App\Finance\Costs;
use App\Finance\MoneyAnswer;
use App\Identity\Account;
use App\Identity\Phone;
use App\Online\OnlinePayment;
use App\Online\Refund;
use App\Online\Refunds;
use App\Patients\Patient;
use App\Prices\Service;
use App\Refusal;
use App\Shop\Vendor;
use App\Shop\VendorMember;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

const MC_OWNER = '0821281001';
const MC_MONEY = '0821281002';
const MC_MANAGER = '0821281003';
const MC_DESK = '0821281004';
const MC_VENDOR = '0831281001';

/** A whole made-up month with known answers. Everything is written with the same code that people use. */
beforeEach(function (): void {
    Storage::fake('local');
    $this->on = fn (string $day, string $time = '10:00') => $this->travelTo(new DateTimeImmutable("{$day} {$time}", new DateTimeZone('Africa/Johannesburg')));
    ($this->on)('2027-04-01', '07:00');
    $this->centre = openCentre('Sunrise', MC_OWNER);
    $this->za = Country::of('ZA');
    $this->in = function (Closure $work, ?Centre $c = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($c ?? $this->centre)->id, fn () => DB::transaction($work));
    };
    $this->turn = function (string $key, string $state = 'done'): void {
        Update::query()->updateOrCreate(['key' => $key], ['state' => $state, 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        app()->forgetScopedInstances();
    };
    ($this->turn)('finance');
    ($this->turn)('money_check');
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([MC_MONEY => ['Fikile Money', 'centre-finance'], MC_MANAGER => ['Lebo Practice', 'practice-manager'], MC_DESK => ['Zanele Dube', 'receptionist']] as $phone => [$name, $role]) {
            app(Team::class)->invite(Phone::from((string) $phone), $name, [$role], $owner);
        }

        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
        $this->visit = Service::create(['name' => 'Doctor visit', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'standard'])->id;
        $this->people = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->phone => $m->id])->all();
    });
    at($this, MC_DESK, $this->centre)->post('/centre/patients', ['first_name' => 'Sipho', 'last_name' => 'Khumalo', 'birth_date' => '1975-03-30', 'sex' => 'male', 'id_kind' => 'none', 'payer' => 'cash']);
    $this->patient = ($this->in)(fn () => Patient::query()->sole()->id);
    $this->who = fn (string $phone): StaffMember => StaffMember::query()->findOrFail($this->people[(string) Phone::from($phone)]);
    $this->bill = function (int $cents, ?Bill $corrects = null): Bill {
        $bill = Bill::create(['number' => max(1000, (int) Bill::query()->max('number')) + 1, 'patient_id' => $this->patient, 'staff_member_id' => $this->people[(string) Phone::from(MC_OWNER)], 'payer' => 'cash', 'day' => $this->za->today()->toDateString(), 'total_cents' => $cents, 'vat_cents' => 0, 'discount_cents' => 0, 'corrects_id' => $corrects?->id, 'details' => ['patient' => 'Sipho Khumalo'], 'key' => (string) Str::uuid(), 'made_by' => $this->people[(string) Phone::from(MC_OWNER)]]);
        BillLine::create(['bill_id' => $bill->id, 'service_id' => $this->visit, 'name' => 'Doctor visit', 'quantity' => 1, 'price_cents' => abs($cents), 'discount_cents' => 0, 'amount_cents' => $cents, 'vat_kind' => 'standard', 'vat_rate' => 0, 'vat_cents' => 0]);

        return $bill;
    };
    $this->pay = fn (PayWay $way, int $cents = 52_000, ?Bill $bill = null, string $who = MC_DESK): Payment => app(CashDesk::class)->receive($bill ?? ($this->bill)($cents), $way, $cents, (string) Str::uuid(), $this->za, ($this->who)($who));
    $this->start = fn (int $float = 50_000): Drawer => app(Drawers::class)->start($float, $this->za, ($this->who)(MC_DESK));
    $this->finish = fn (?int $cents = null): Drawer => app(Drawers::class)->count(app(Drawers::class)->openOf(($this->who)(MC_DESK)) ?? throw new LogicException('No drawer'), [1 => $cents ?? (app(Drawers::class)->openOf(($this->who)(MC_DESK))?->expected() ?? 0)], (string) Str::uuid(), $this->za, ($this->who)(MC_DESK));
    $this->read = fn (string $text): array => app(BankDesk::class)->read("Date,Description,Amount\n{$text}", false, $this->za, ($this->who)(MC_MONEY));
    $this->line = fn (string $day, int $cents): BankLine => BankLine::query()->where(['day' => $day, 'cents' => $cents])->firstOrFail();
    $this->match = fn (string $day, int $cents, string $kind, array $ids, string $who = MC_MONEY) => app(BankDesk::class)->match(($this->line)($day, $cents)->id, $kind, $ids, $this->za, ($this->who)($who));
    $this->check = fn (string $month = '2027-04-01', string $who = MC_MONEY): array => at($this, $who, $this->centre)->get("/centre/finance/check?month={$month}")->assertOk()->viewData('page')['props']['check'];
    $this->open = fn (?array $check = null): array => array_merge(...array_map(fn (array $p): array => array_map(fn (array $i): string => explode(':', $i['target'])[0], array_values(array_filter($p['items'], fn (array $i): bool => $i['answer'] === null))), ($check ?? ($this->check)())['parts']));
    $this->item = fn (string $kind, ?array $check = null): array => collect(($check ?? ($this->check)())['parts'])->flatMap(fn (array $p): array => $p['items'])->firstOrFail(fn (array $i): bool => str_starts_with($i['target'], "{$kind}:"));

    $this->artisan('demo:shop', ['phone' => MC_VENDOR, 'name' => 'Ubuntu Medical'])->assertSuccessful();
    $this->vendor = Vendor::query()->sole();
    $this->seller = VendorMember::query()->where('account_id', Account::forPhone(Phone::from(MC_VENDOR))->id)->sole();
    /** 10 boxes for R100 each, here and not paid. */
    $this->order = function (string $pay = 'open'): Order {
        $order = Order::create(['for_centre_id' => $this->centre->id, 'vendor_id' => $this->vendor->id, 'request_id' => BuyRequest::create(['asked_by' => $this->people[(string) Phone::from(MC_OWNER)], 'why' => '', 'delivery' => ['address' => 'x', 'person' => 'x', 'phone' => 'x', 'note' => ''], 'lines' => []])->id, 'centre_name' => 'Sunrise', 'delivery' => ['address' => 'x', 'person' => 'x', 'phone' => 'x', 'note' => ''], 'total_cents' => 100_000, 'vat_cents' => 13_043, 'pay_way' => 'later', 'pay_state' => $pay, 'return_days' => 14, 'pay_days' => 30, 'store_days' => 2, 'answer_by' => now(), 'stage' => 'received', 'accepted_at' => now(), 'sent_at' => now(), 'received_at' => now()]);
        OrderLine::create(['order_id' => $order->id, 'product_id' => $this->vendor->products()->firstOrFail()->id, 'name' => 'Gloves', 'unit' => 'box', 'code' => 'G1', 'price_cents' => 10_000, 'amount' => 10, 'sterile' => false, 'warranty' => 0]);

        return $order;
    };
    $this->sendBack = fn (Order $o, int $n = 2): OrderReturn => app(Returns::class)->ask($o, 'broken', 'Torn', 'money', [$o->lines()->sole()->id => $n], ($this->who)(MC_OWNER));

    $this->month = function (): void {
        $file = '';

        // Ten working days: three in cash, two by card. Each evening the drawer is right.
        foreach (['01', '02', '05', '06', '07', '08', '09', '12', '13', '14'] as $i => $d) {
            ($this->on)("2027-04-{$d}");
            ($this->in)(function (): void {
                ($this->start)();
                array_map(fn (PayWay $w) => ($this->pay)($w), [PayWay::Cash, PayWay::Cash, PayWay::Cash, PayWay::Card, PayWay::Card]);
                ($this->finish)();
            });
            // The bank keeps R26 one time: 2.5 percent.
            $file .= '2027-04-'.str_pad((string) ((int) $d + 1), 2, '0', STR_PAD_LEFT).',CARD SETTLEMENT 0045,'.($i === 4 ? '1014.00' : '1040.00')."\n";
        }

        ($this->on)('2027-04-15');
        [$aid, $eft, $order] = ($this->in)(function (): array {
            app(Safe::class)->count(1_560_000, '', (string) Str::uuid(), $this->za, ($this->who)(MC_MANAGER));
            app(Safe::class)->deposit(1_560_000, 'DEP 1', (string) Str::uuid(), $this->za, ($this->who)(MC_MANAGER));
            $costs = app(Costs::class);
            $costs->add(['kind' => 'rent', 'name' => 'Rent', 'from' => 'Main Road Properties', 'words' => '', 'cents' => 1_850_000, 'vat' => 241_304, 'day' => '2027-04-01', 'due' => '2027-04-20', 'repeats' => false, 'key' => (string) Str::uuid()], null, $this->za, ($this->who)(MC_OWNER));
            $order = ($this->order)();
            // Two boxes were torn: they come off before anything is paid.
            $back = ($this->sendBack)($order);
            app(Returns::class)->answer($back, true, 'Sorry', $this->seller);
            $costs->fromStore($order->id, $this->centre, ($this->who)(MC_MONEY));

            return [array_map(fn (): string => ($this->pay)(PayWay::MedicalAid, 80_000)->id, [1, 2]), ($this->pay)(PayWay::BankTransfer, 65_000)->id, $order];
        });
        ($this->on)('2027-05-03');
        ($this->in)(function () use ($file, $aid, $eft, $order): void {
            ($this->read)($file."2027-04-16,CASH DEPOSIT,15600.00\n2027-04-17,DISCOVERY REMITTANCE,1600.00\n2027-04-17,EFT KHUMALO,650.00\n2027-04-18,MAIN ROAD PROPERTIES,-18500.00\n2027-04-19,UBUNTU MEDICAL 12,-800.00\n2027-04-30,MONTHLY ACCOUNT FEE,-75.50\n");
            app(OrderDesk::class)->sayPaid($order, ($this->who)(MC_OWNER));
            app(OrderDesk::class)->money($order, true, $this->seller);
            $cards = Payment::query()->where('way', PayWay::Card)->orderBy('number')->get()->groupBy('day');

            foreach ($cards as $day => $of) {
                $sum = $day === '2027-04-07' ? 101_400 : 104_000;
                ($this->match)(date('Y-m-d', (int) strtotime("{$day} +1 day")), $sum, 'payments', $of->modelKeys());
            }

            ($this->match)('2027-04-16', 1_560_000, 'deposit', [SafeMove::query()->where('kind', 'bank')->sole()->id]);
            ($this->match)('2027-04-17', 160_000, 'payments', $aid);
            ($this->match)('2027-04-17', 65_000, 'payments', [$eft]);
            ($this->match)('2027-04-18', -1_850_000, 'cost', [CentreCost::query()->where('kind', 'rent')->sole()->id]);
            ($this->match)('2027-04-19', -80_000, 'cost', [CentreCost::query()->where('kind', 'stock')->sole()->id]);
            app(BankDesk::class)->newCost(($this->line)('2027-04-30', -7_550)->id, 'bank', 'Account fee', $this->za, ($this->who)(MC_OWNER));
            $this->bought = $order->id;
        });
    };
});

it('is green for a month in which everything is right, with the numbers that we worked out by hand', function (): void {
    ($this->month)();
    $c = ($this->check)();
    expect(($this->open)($c))->toBe([])->and($c)->toMatchArray(['open' => 0, 'amount' => 0, 'closed' => false])
        ->and(array_column($c['parts'], 'state'))->toBe(['ok', 'ok', 'ok', 'ok', 'ok', 'ok', 'ok'])
        // 10 days of 3 x R520 in cash and 2 x R520 by card, one transfer of R650, two times R800 of a medical aid.
        ->and(array_column($c['ways'], 'cents', 'name'))->toBe(['Cash' => 1_560_000, 'Card' => 1_040_000, 'Bank transfer' => 65_000, 'Medical aid' => 160_000, 'Online' => 0])
        ->and(array_column($c['ways'], 'seen', 'name'))->toBe(array_column($c['ways'], 'cents', 'name'))
        ->and($c['exact']['inRow'])->toBe(10)->and($c['exact']['days'])->toHaveCount(10)
        ->and(array_sum(array_column($c['sums'], 'wrong')))->toBe(0)->and($c['sums'][0]['n'])->toBe(53);

    // The sheet of the month: R28 250 came. Rent R18 500, goods R800, fees R26 and R75.50 went.
    $sheet = at($this, MC_MONEY, $this->centre)->get('/centre/finance/month?month=2027-04-01')->viewData('page')['props']['page']['sheet'];
    expect($sheet)->toMatchArray(['received' => 2_825_000, 'costs' => 1_850_000 + 80_000 + 2_600 + 7_550, 'billed' => 2_825_000, 'vatIn' => 241_304 + 13_043 - 2_609]);
    // What the bank says is what we say: in and out.
    expect(($this->in)(fn () => (int) BankLine::query()->sum('cents')))->toBe($sheet['received'] - $sheet['costs']);
});

it('finds each mistake that we put into the month, with the amount, a person and a next step', function (Closure $break, string $kind, int $cents, string $name): void {
    ($this->month)();
    ($this->in)(fn () => $break->call($this));
    $c = ($this->check)();
    $item = ($this->item)($kind, $c);
    expect(array_values(array_unique(($this->open)($c))))->toBe([$kind])->and($item)->toMatchArray(['cents' => $cents, 'name' => $name])->and($item['next'])->not->toBe('')->and($c['amount'])->toBe(abs($cents) * count(($this->open)($c)));
})->with([
    'a deposit that never arrived' => [function (): void {
        ($this->on)('2027-04-20');
        app(Safe::class)->other(20_000, 'Found', (string) Str::uuid(), $this->za, ($this->who)(MC_MANAGER));
        app(Safe::class)->deposit(20_000, 'DEP 2', (string) Str::uuid(), $this->za, ($this->who)(MC_MANAGER));
        ($this->on)('2027-05-03');
    }, 'deposit', 20_000, 'Lebo Practice'],
    'a card payment that the bank never saw' => [function (): void {
        ($this->on)('2027-04-20');
        ($this->pay)(PayWay::Card, 33_000);
        ($this->on)('2027-05-03');
    }, 'payment', 33_000, 'Zanele Dube'],
    'a drawer that was never counted' => [function (): void {
        ($this->on)('2027-04-20');
        ($this->start)();
        ($this->pay)(PayWay::Cash, 41_000);
        ($this->on)('2027-05-03');
    }, 'drawer', 91_000, 'Zanele Dube'],
    'less cash for change than the day before' => [function (): void {
        ($this->on)('2027-04-20');
        ($this->start)(30_000);
        ($this->finish)();
        ($this->on)('2027-05-03');
    }, 'float', -20_000, 'Zanele Dube'],
    'money that nobody wrote down' => [function (): void {
        ($this->read)("2027-04-21,EFT MOKOENA,444.00\n");
    }, 'line', 44_400, 'File read by Fikile Money'],
    'a bill that is taken back after it was paid' => [function (): void {
        ($this->bill)(-65_000, Bill::query()->where('total_cents', 65_000)->sole());
    }, 'bill', -65_000, 'Zanele Dube'],
    'paid by card, and given back in cash' => [function (): void {
        ($this->on)('2027-04-14', '20:00');
        $bill = Payment::query()->where('way', PayWay::Card)->latest('number')->firstOrFail()->bill_id;
        ($this->bill)(-52_000, Bill::query()->findOrFail($bill));
        ($this->start)();
        app(CashDesk::class)->handBack(Bill::query()->findOrFail($bill), PayWay::Cash, 52_000, 'x', (string) Str::uuid(), $this->za, ($this->who)(MC_DESK));
        ($this->finish)(0);
        app(Drawers::class)->explain(Drawer::query()->latest('opened_at')->firstOrFail(), 'x', $this->za, ($this->who)(MC_DESK));
        app(Drawers::class)->answer(Drawer::query()->latest('opened_at')->firstOrFail(), true, null, $this->za, ($this->who)(MC_OWNER));
        ($this->on)('2027-05-03');
    }, 'other', -52_000, 'Zanele Dube'],
    'a vendor that owes money for goods that went back' => [function (): void {
        $back = ($this->sendBack)(Order::query()->findOrFail($this->bought), 1);
        app(Returns::class)->answer($back, true, 'Yes', $this->seller);
        ($this->on)('2027-04-30');
        OrderReturn::query()->whereKey($back->id)->update(['created_at' => now()]);
        ($this->on)('2027-05-03');
    }, 'return', 10_000, 'Ubuntu Medical'],
    'a cost that is late' => [function (): void {
        app(Costs::class)->add(['kind' => 'power', 'name' => 'Power', 'from' => 'City', 'words' => '', 'cents' => 99_000, 'vat' => 0, 'day' => '2027-04-10', 'due' => '2027-04-25', 'repeats' => false, 'key' => (string) Str::uuid()], null, $this->za, ($this->who)(MC_OWNER));
    }, 'late', 99_000, 'Owner of Sunrise'],
]);

it('sees a vendor that was paid twice', function (): void {
    ($this->month)();
    ($this->in)(fn () => ($this->read)("2027-04-24,UBUNTU MEDICAL 13,-800.00\n"));
    // The same bank line is open, and it looks like the one of the 19th.
    expect(($this->open)())->toBe(['line', 'twice'])->and(($this->item)('twice'))->toMatchArray(['cents' => -80_000, 'day' => '2027-04-24']);
    // The vendor cannot be said to be paid a second time, and the finished cost takes no second line.
    expect(fn () => ($this->in)(fn () => app(OrderDesk::class)->sayPaid(Order::query()->findOrFail($this->bought), ($this->who)(MC_OWNER))))->toThrow(Refusal::class)
        ->and(fn () => ($this->in)(fn () => ($this->match)('2027-04-24', -80_000, 'cost', [CentreCost::query()->where('kind', 'stock')->sole()->id])))->toThrow(Refusal::class);
});

it('does not say that a payment is missing before the bank can know it', function (): void {
    ($this->on)('2027-04-20');
    ($this->in)(fn () => ($this->pay)(PayWay::Card));
    expect(($this->open)())->toBe([]);
    ($this->on)('2027-05-03');
    // Without a file nobody can say anything, so that is what is missing.
    expect(($this->open)())->toBe(['file']);
    ($this->in)(fn () => ($this->read)("2027-04-21,SOMETHING,1.00\n"));
    expect(($this->open)())->toBe(['file', 'line']);
});

it('leaves a mistake out that was undone on the same day, and shows both lines of money that really went back', function (): void {
    ($this->on)('2027-04-06');
    $first = ($this->in)(function (): Payment {
        app(CashDesk::class)->undo(($this->pay)(PayWay::Card), 'Typed wrong', $this->za, ($this->who)(MC_OWNER));

        return ($this->pay)(PayWay::Card, 77_000);
    });
    ($this->on)('2027-04-08');
    $second = ($this->in)(fn (): Payment => app(CashDesk::class)->undo($first, 'Gave it back', $this->za, ($this->who)(MC_OWNER)));
    ($this->on)('2027-05-03');
    ($this->in)(fn () => ($this->read)("2027-04-07,CARD SETTLEMENT,770.00\n2027-04-09,CARD REFUND,-770.00\n2027-04-30,X,1.00\n"));
    ($this->in)(fn () => ($this->match)('2027-04-07', 77_000, 'payments', [$first->id]));
    expect(($this->open)())->toBe(['payment', 'line', 'line'])->and(($this->item)('payment')['cents'])->toBe(-77_000);
    ($this->in)(fn () => ($this->match)('2027-04-09', -77_000, 'payments', [$second->id]));
    expect(($this->open)())->toBe(['line']);
});

it('gives money back in part and in full, never more, and never twice over two ways', function (): void {
    ($this->on)('2027-04-06');
    [$bill, $try] = ($this->in)(function (): array {
        $bill = ($this->bill)(52_000);
        $paid = app(CashDesk::class)->online($bill, 52_000, (string) Str::uuid(), $this->za);
        $try = OnlinePayment::create(['bill_id' => $bill->id, 'service' => 'paystack', 'amount_cents' => 52_000, 'currency' => 'ZAR', 'state' => 'paid', 'payment_id' => $paid->id]);
        ($this->bill)(-52_000, $bill);

        return [$bill, $try];
    });
    $hand = fn (int $cents, PayWay $way = PayWay::BankTransfer) => ($this->in)(fn (): Payment => app(CashDesk::class)->handBack($bill, $way, $cents, 'x', (string) Str::uuid(), $this->za, ($this->who)(MC_OWNER)));
    $ask = fn (int $cents) => ($this->in)(fn (): Refund => app(Refunds::class)->ask($try, $cents, 'x', (string) Str::uuid(), $this->za, ($this->who)(MC_DESK)));
    expect(fn () => $hand(52_001))->toThrow(Refusal::class);
    // R200 is asked for online. So only R320 is left for the hand.
    $ask(20_000);
    expect(fn () => $hand(52_000))->toThrow(Refusal::class, 'R320');
    $hand(32_000);
    expect(fn () => $hand(1))->toThrow(Refusal::class, 'on its way back online')->and(fn () => $ask(1))->toThrow(Refusal::class)
        ->and(($this->in)(fn () => app(Refunds::class)->left($try)))->toBe(0);
});

it('does not undo a payment that the bank shows', function (): void {
    ($this->month)();
    $id = ($this->in)(fn () => Payment::query()->where('way', PayWay::BankTransfer)->sole());
    at($this, MC_OWNER, $this->centre)->from('/x')->post("/centre/bills/{$id->bill_id}/payments/{$id->id}/undo", ['reason' => 'x'])->assertSessionHas('message.kind', 'stopped');
    expect(session('message')['text'])->toContain('The bank shows this money');
});

it('writes money that goes back after a closed month into the new month', function (): void {
    ($this->month)();
    at($this, MC_MONEY, $this->centre)->from('/x')->post('/centre/finance/month/close', ['month' => '2027-04-01', 'sure' => true])->assertSessionHas('message.kind', 'done');
    $before = ($this->check)();
    expect($before['closed'])->toBeTrue()->and(collect($before['sums'])->firstWhere('title', 'A closed month still has the numbers of the day it was closed'))->toMatchArray(['n' => 1, 'wrong' => 0]);
    $day = ($this->in)(function (): array {
        $bill = Bill::query()->where('total_cents', 65_000)->sole();
        $note = ($this->bill)(-65_000, $bill);

        return [$note->day, app(CashDesk::class)->handBack($bill, PayWay::BankTransfer, 65_000, 'x', (string) Str::uuid(), $this->za, ($this->who)(MC_OWNER))->day];
    });
    expect($day)->toBe(['2027-05-03', '2027-05-03'])->and(($this->open)())->toBe([])->and(array_sum(array_column(($this->check)()['sums'], 'wrong')))->toBe(0);
});

it('asks why when money goes back another way than it came', function (): void {
    ($this->on)('2027-04-06');
    $bill = ($this->in)(function (): Bill {
        $bill = ($this->bill)(52_000);
        ($this->pay)(PayWay::Card, 52_000, $bill);
        ($this->bill)(-52_000, $bill);

        return $bill;
    });
    $send = fn (array $more = [], string $way = 'cash') => at($this, MC_OWNER, $this->centre)->from('/x')->post("/centre/bills/{$bill->id}/hand-back", ['key' => (string) Str::uuid(), 'way' => $way, 'amount' => '100', ...$more]);
    $send()->assertSessionHasErrors('why');
    $send([], 'card')->assertSessionHas('message.kind', 'done');
    $send(['why' => 'The card is closed'])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn () => Payment::query()->latest('number')->firstOrFail()->note))->toBe('Given back another way: The card is closed');
    ($this->turn)('money_check', 'off');
    $send()->assertSessionHas('message.kind', 'done');
});

it('lets a bill of a vendor be paid in parts, and several with one transfer', function (): void {
    ($this->on)('2027-04-06');
    [$rent, $order] = ($this->in)(function (): array {
        $rent = app(Costs::class)->add(['kind' => 'rent', 'name' => 'Rent', 'from' => 'Main Road', 'words' => '', 'cents' => 100_000, 'vat' => 0, 'day' => '2027-04-01', 'due' => '2027-04-07', 'repeats' => false, 'key' => (string) Str::uuid()], null, $this->za, ($this->who)(MC_OWNER));
        $order = ($this->order)();
        app(Costs::class)->fromStore($order->id, $this->centre, ($this->who)(MC_OWNER));

        return [$rent->id, $order];
    });
    ($this->on)('2027-05-03');
    ($this->in)(fn () => ($this->read)("2027-04-08,MAIN ROAD,-400.00\n2027-04-09,MAIN ROAD,-700.00\n2027-04-10,MAIN ROAD,-600.00\n2027-04-12,MAIN ROAD,50.00\n2027-04-20,UBUNTU,-900.00\n2027-04-30,X,-1.00\n"));
    ($this->in)(fn () => ($this->match)('2027-04-08', -40_000, 'cost', [$rent]));
    $rest = fn () => ($this->in)(fn (): array => [CentreCost::query()->findOrFail($rent)->rest(), CentreCost::query()->findOrFail($rent)->paid_on]);
    expect($rest())->toBe([60_000, null])->and(($this->item)('late')['text'])->toContain('only R400 is paid')->and(($this->item)('late')['cents'])->toBe(60_000);
    // More than the rest, and money in the other direction: no.
    expect(fn () => ($this->in)(fn () => ($this->match)('2027-04-09', -70_000, 'cost', [$rent])))->toThrow(Refusal::class, 'R600')
        ->and(fn () => ($this->in)(fn () => ($this->match)('2027-04-12', 5_000, 'cost', [$rent])))->toThrow(Refusal::class);
    // The rest is suggested as the sure one.
    $page = at($this, MC_MONEY, $this->centre)->get('/centre/finance/bank')->viewData('page')['props']['bank'];
    expect(collect($page['lines'])->firstWhere('cents', -60_000)['suggestions'][0])->toMatchArray(['kind' => 'cost', 'ids' => [$rent], 'sure' => true]);
    ($this->in)(fn () => ($this->match)('2027-04-10', -60_000, 'cost', [$rent]));
    expect($rest())->toBe([0, '2027-04-10']);
    // One part is undone: the bill is open again with that part.
    ($this->in)(fn () => app(BankDesk::class)->undo(($this->line)('2027-04-08', -40_000)->id, $this->za, ($this->who)(MC_MONEY)));
    expect($rest())->toBe([40_000, null]);

    // One box went back after the order was a cost: R1 000 less R100 is what the bank shows.
    ($this->on)('2027-05-04');
    $back = ($this->in)(function () use ($order): OrderReturn {
        $back = ($this->sendBack)($order, 1);
        app(Returns::class)->answer($back, true, 'Yes', $this->seller);

        return $back;
    });
    expect(($this->item)('credit')['cents'])->toBe(10_000);
    at($this, MC_MONEY, $this->centre)->from('/x')->post("/centre/finance/returns/{$back->id}")->assertSessionHas('message.kind', 'done');
    at($this, MC_MONEY, $this->centre)->from('/x')->post("/centre/finance/returns/{$back->id}")->assertSessionHas('message.kind', 'stopped');
    $line = collect(at($this, MC_MONEY, $this->centre)->get('/centre/finance/bank')->viewData('page')['props']['bank']['lines'])->firstWhere('cents', -90_000);
    expect($line['suggestions'][0])->toMatchArray(['title' => 'All open bills of Ubuntu Medical', 'sure' => false]);
    ($this->in)(fn () => ($this->match)('2027-04-20', -90_000, 'cost', $line['suggestions'][0]['ids']));
    expect(($this->in)(fn () => CentreCost::query()->where('kind', 'stock')->orderBy('cents')->get()->map(fn (CentreCost $c): array => [$c->cents, $c->vat_cents, $c->rest()])->all()))->toBe([[-10_000, -1_304, 0], [100_000, 13_043, 0]]);
    // Paid, and the vendor does not know it.
    expect(($this->item)('told')['cents'])->toBe(100_000);

    ($this->turn)('money_check', 'off');
    expect(fn () => ($this->in)(fn () => ($this->match)('2027-04-08', -40_000, 'cost', [CentreCost::query()->where('kind', 'bank')->first()->id ?? $rent])))->not->toThrow(QueryException::class);
});

it('takes money back from a vendor when the centre paid between asking and the yes', function (): void {
    ($this->on)('2027-04-06');
    [$order, $back] = ($this->in)(function (): array {
        $order = ($this->order)();
        $back = ($this->sendBack)($order);

        return [$order, $back];
    });
    expect($back->off)->toBeTrue();
    ($this->in)(function () use ($order, $back): void {
        app(OrderDesk::class)->sayPaid($order, ($this->who)(MC_OWNER));
        app(OrderDesk::class)->money($order, true, $this->seller);
        app(Returns::class)->answer($back, true, 'Yes', $this->seller);
    });
    // Before this fix it said "took it off what is to pay", and R200 of the centre were gone.
    expect($back->refresh()->off)->toBeFalse()->and(($this->item)('return')['cents'])->toBe(20_000);
});

it('lets somebody else look at it and write why, and only for this amount', function (): void {
    ($this->month)();
    ($this->on)('2027-04-20');
    ($this->in)(fn () => ($this->pay)(PayWay::Card, 33_000, null, MC_MANAGER));
    ($this->on)('2027-05-03');
    $target = ($this->item)('payment')['target'];
    $say = fn (string $who, string $why = 'The machine was off. She pays on Friday.') => at($this, $who, $this->centre)->from('/x')->post('/centre/finance/check?month=2027-04-01', ['target' => $target, 'why' => $why]);
    $say(MC_MONEY, '')->assertSessionHasErrors('why');
    $say(MC_MANAGER)->assertSessionHas('message.text', 'Somebody else has to look at what you wrote down.');
    $say(MC_DESK)->assertForbidden();
    expect(($this->item)('payment', ($this->check)('2027-04-01', MC_MANAGER)))->toMatchArray(['mayAnswer' => false, 'own' => true]);
    $say(MC_MONEY)->assertSessionHas('message.kind', 'done');
    $say(MC_OWNER)->assertSessionHas('message.kind', 'stopped');
    $c = ($this->check)();
    expect($c['open'])->toBe(0)->and($c['parts'][2])->toMatchArray(['state' => 'ok', 'open' => 0])->and(($this->item)('payment', $c)['answer'])->toMatchArray(['by' => 'Fikile Money', 'words' => 'The machine was off. She pays on Friday.']);

    // Locked in the database, never changed, and open again when somebody takes it back.
    $row = ($this->in)(fn () => DB::table('money_answers')->sole());
    expect($row->words)->not->toContain('machine')->and(fn () => ($this->in)(fn () => DB::table('money_answers')->update(['cents' => 1])))->toThrow(QueryException::class);
    at($this, MC_MANAGER, $this->centre)->from('/x')->post("/centre/finance/check/{$row->id}/back")->assertSessionHas('message.kind', 'done');
    expect(($this->check)()['open'])->toBe(1);
});

it('gives the accountant a list without names of patients', function (): void {
    ($this->month)();
    ($this->in)(fn () => ($this->read)("2027-04-21,EFT KHUMALO,444.00\n"));
    $file = at($this, MC_MONEY, $this->centre)->get('/centre/finance/check/file?month=2027-04-01')->assertOk()->getContent();
    expect($file)->toContain('Money check')->toContain('444.00')->toContain('15600.00')->not->toContain('KHUMALO')->not->toContain('Khumalo');
    at($this, MC_MONEY, $this->centre)->get('/centre/finance/check/paper?month=2027-04-01')->assertOk();
    expect(json_encode(($this->check)()))->not->toContain('KHUMALO');
});

it('is closed while the switch is off, and for people who do not need it', function (): void {
    foreach (['', '/file', '/paper'] as $path) {
        at($this, MC_DESK, $this->centre)->get("/centre/finance/check{$path}")->assertForbidden();
        at($this, MC_MANAGER, $this->centre)->get("/centre/finance/check{$path}")->assertOk();
    }

    ($this->turn)('money_check', 'off');

    foreach (['', '/file', '/paper'] as $path) {
        at($this, MC_MONEY, $this->centre)->get("/centre/finance/check{$path}")->assertNotFound();
    }

    ($this->turn)('money_check');
    ($this->turn)('finance', 'off');
    at($this, MC_MONEY, $this->centre)->get('/centre/finance/check')->assertNotFound();
});

it('keeps the money of one centre away from the next', function (): void {
    ($this->month)();
    $other = openCentre('Moonlight', '0821281099');
    $page = at($this, '0821281099', $other)->get('/centre/finance/check?month=2027-04-01')->assertOk()->viewData('page')['props']['check'];
    expect($page['open'])->toBe(0)->and(array_sum(array_column($page['ways'], 'cents')))->toBe(0)->and($page['exact']['days'])->toBe([])
        ->and(($this->in)(fn () => MoneyAnswer::query()->count(), $other))->toBe(0);
});
