<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Bills\BillLine;
use App\Bills\Payment;
use App\Bills\SafeMove;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Finance\BankFileReader;
use App\Finance\BankLine;
use App\Finance\BankMatch;
use App\Finance\CentreCost;
use App\Finance\DoctorStatement;
use App\Finance\Months;
use App\Finance\ShareMath;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Prices\Service;
use App\Refusal;
use App\Teeth\AgreedPrices;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

const FIN_OWNER = '0821271001';
const FIN_MONEY = '0821271002';
const FIN_MANAGER = '0821271003';
const FIN_DOCTOR = '0821271004';
const FIN_DESK = '0821271005';
const FIN_SECOND = '0821271006';

beforeEach(function (): void {
    // Monday 3 May 2027: April has just ended.
    $this->travelTo(new DateTimeImmutable('2027-05-03 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', FIN_OWNER);
    $this->turn = function (string $state = 'done'): void {
        Update::query()->updateOrCreate(['key' => 'finance'], ['state' => $state, 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        app()->forgetScopedInstances();
    };
    ($this->turn)();
    $this->in = function (Closure $work, ?Centre $c = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($c ?? $this->centre)->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([FIN_MONEY => ['Fikile Money', 'centre-finance'], FIN_MANAGER => ['Lebo Practice', 'practice-manager'], FIN_DOCTOR => ['Dr Anele Mokoena', 'doctor-and-solo-gp'], FIN_DESK => ['Zanele Dube', 'receptionist'], FIN_SECOND => ['Dr Priya Naidoo', 'doctor-and-solo-gp']] as $phone => [$name, $role]) {
            app(Team::class)->invite(Phone::from((string) $phone), $name, [$role], $owner);
        }

        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
        $this->ids = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->roles[0].$m->name => $m->id])->all();
        $this->owner = $owner->id;
        $this->doctor = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->name === 'Dr Anele Mokoena')->id;
        $this->visit = Service::create(['name' => 'Doctor visit', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'standard'])->id;
        $this->blood = Service::create(['name' => 'Blood test', 'kind' => 'test', 'minutes' => 10, 'vat_kind' => 'standard'])->id;
    });
    at($this, FIN_DESK, $this->centre)->post('/centre/patients', ['first_name' => 'Sipho', 'last_name' => 'Khumalo', 'birth_date' => '1975-03-30', 'sex' => 'male', 'id_kind' => 'none', 'payer' => 'cash']);
    $this->patient = ($this->in)(fn () => Patient::query()->sole()->id);
    /** @param  list<array{0: string, 1: int, 2: int, 3?: int}>  $lines  service, quantity, amount, VAT */
    $this->bill = fn (string $day, array $lines, ?Bill $corrects = null, ?string $doctor = null): Bill => ($this->in)(function () use ($day, $lines, $corrects, $doctor): Bill {
        $bill = Bill::create(['number' => max(1000, (int) Bill::query()->max('number')) + 1, 'patient_id' => $this->patient, 'staff_member_id' => $doctor ?? $this->doctor, 'payer' => 'cash', 'day' => $day, 'total_cents' => array_sum(array_column($lines, 2)), 'vat_cents' => array_sum(array_map(fn (array $l): int => $l[3] ?? 0, $lines)), 'discount_cents' => 0, 'corrects_id' => $corrects?->id, 'details' => ['patient' => 'Sipho Khumalo'], 'key' => (string) Str::uuid(), 'made_by' => $this->owner]);

        foreach ($lines as [$service, $n, $cents]) {
            BillLine::create(['bill_id' => $bill->id, 'service_id' => $service, 'name' => $service === $this->visit ? 'Doctor visit' : 'Blood test', 'quantity' => $n, 'price_cents' => abs(intdiv($cents, $n)), 'discount_cents' => 0, 'amount_cents' => $cents, 'vat_kind' => 'standard', 'vat_rate' => 0, 'vat_cents' => $lines[0][3] ?? 0]);
        }

        return $bill;
    });
    $this->pay = fn (Bill $bill, string $day, int $cents, string $way = 'card'): Payment => ($this->in)(fn (): Payment => Payment::create(['bill_id' => $bill->id, 'number' => (int) Payment::query()->max('number') + 1, 'way' => $way, 'amount_cents' => $cents, 'day' => $day, 'key' => (string) Str::uuid(), 'received_by' => $this->owner]));
    $this->go = fn (string $path, array $data = [], string $who = FIN_MONEY) => at($this, $who, $this->centre)->from('/centre/finance')->post("/centre/finance{$path}", $data);
    $this->page = fn (string $path, string $who = FIN_MONEY): array => at($this, $who, $this->centre)->get("/centre{$path}")->assertOk()->viewData('page')['props'];
    $this->kind = fn (): ?string => session('message')['kind'] ?? null;
    $this->cost = fn (array $more = [], string $who = FIN_MONEY) => ($this->go)('/costs', [...['key' => (string) Str::uuid(), 'kind' => 'rent', 'name' => 'Rent', 'from' => 'Main Road Properties', 'words' => '', 'amount' => '18 500', 'vat' => '', 'day' => '2027-04-01', 'due' => '2027-04-07', 'back' => false, 'repeats' => false], ...$more], $who);
    $this->agree = fn (array $more = [], ?string $doctor = null) => ($this->go)('/doctors/'.($doctor ?? $this->doctor).'/terms', [...['from' => '2027-04-01', 'basis' => 'paid', 'percent' => '60', 'way' => 'none', 'fixed' => '', 'services' => [], 'words' => ''], ...$more], FIN_OWNER);
    $this->share = fn (string $month = '2027-04-01'): array => collect(($this->page)("/finance/doctors?month={$month}")['page']['doctors'])->firstWhere('id', $this->doctor);
    $this->bank = fn (string $text, array $more = [], string $who = FIN_MONEY) => ($this->go)('/bank', ['file' => UploadedFile::fake()->createWithContent('bank.csv', $text), ...$more], $who);
    $this->lines = fn (string $only = 'open'): array => ($this->page)("/finance/bank?only={$only}")['bank'];
});

it('is closed while the switch is off, and for people who do not need it', function (): void {
    foreach ([FIN_DESK, FIN_DOCTOR] as $who) {
        foreach (['', '/costs', '/bank', '/doctors', '/month', '/month/file'] as $path) {
            at($this, $who, $this->centre)->get("/centre/finance{$path}")->assertForbidden();
        }
    }

    at($this, FIN_MANAGER, $this->centre)->get('/centre/finance/costs')->assertOk();

    // What a colleague earns is not for a practice manager.
    foreach (['/doctors', '/month/file', '/month/paper'] as $path) {
        at($this, FIN_MANAGER, $this->centre)->get("/centre/finance{$path}")->assertForbidden();
    }

    ($this->turn)('off');

    foreach (['/centre/finance', '/centre/finance/month', '/centre/my-share'] as $path) {
        at($this, FIN_OWNER, $this->centre)->get($path)->assertNotFound();
    }

    expect(at($this, FIN_OWNER, $this->centre)->get('/centre')->viewData('page')['props']['finance'])->toBeNull();
});

it('works in whole cents that add up', function (): void {
    foreach ([[33_333, 9_999], [1, 3], [52_000, 17]] as [$total, $step]) {
        $share = ShareMath::part($total, ['points' => 6_250]);
        [$sum, $paid] = [0, 0];

        while ($paid < $total) {
            $next = min($total, $paid + $step);
            $sum += ShareMath::reached($share, $next, $total) - ShareMath::reached($share, $paid, $total);
            $paid = $next;
        }

        expect($sum)->toBe($share);
    }

    expect(ShareMath::part(-333, ['points' => 3_333]))->toBe(-111)->and(ShareMath::part(30_000, ['cents' => 20_000], 2))->toBe(30_000)->and(ShareMath::days(300_000, 10, 30))->toBe(100_000)->and(ShareMath::days(-300_000, 15, 30))->toBe(-150_000);
});

it('counts a cost only after a yes of somebody else', function (): void {
    ($this->cost)();
    $cost = ($this->in)(fn () => CentreCost::query()->sole());
    expect($cost->approved_by)->toBeNull()->and(($this->page)('/finance/costs?month=2027-04-01')['page']['total'])->toBe(0);

    // Finance has no say, and the practice manager has a limit.
    ($this->go)("/costs/{$cost->id}/answer", ['yes' => true])->assertForbidden();
    ($this->go)("/costs/{$cost->id}/answer", ['yes' => true], FIN_MANAGER);
    expect(($this->kind)())->toBe('stopped');
    ($this->go)("/costs/{$cost->id}/paid", ['paid' => true]);
    expect(($this->kind)())->toBe('stopped');

    ($this->go)("/costs/{$cost->id}/answer", ['yes' => true], FIN_OWNER);
    ($this->go)("/costs/{$cost->id}/paid", ['paid' => true, 'day' => '2027-04-05']);
    $page = ($this->page)('/finance/costs?month=2027-04-01')['page'];
    expect($page['total'])->toBe(1_850_000)->and($page['costs'][0]['state'])->toBe('paid')->and($page['costs'][0]['yes'])->toBe('Owner of Sunrise');

    // The amount itself never changes, not even by a program.
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::statement('update centre_costs set cents = 1'))))->toThrow(QueryException::class);
});

it('refuses a wrong cost with clear words', function (array $wrong, string $field): void {
    ($this->cost)($wrong)->assertSessionHasErrors($field);
})->with([[['amount' => 'abc'], 'amount'], [['amount' => '0'], 'amount'], [['day' => '2027-05-04'], 'day'], [['due' => '2027-03-31'], 'due'], [['name' => ''], 'name'], [['kind' => 'party'], 'kind']]);

it('does not take the same tap twice, nor more VAT than money', function (): void {
    $key = (string) Str::uuid();
    ($this->cost)(['key' => $key]);
    ($this->cost)(['key' => $key]);
    ($this->cost)(['vat' => '20 000']);
    expect(($this->kind)())->toBe('stopped')->and(($this->in)(fn () => CentreCost::query()->count()))->toBe(1);
});

it('brings a cost back every month, once, until somebody stops it', function (): void {
    ($this->cost)(['day' => '2027-03-31', 'due' => '2027-03-31', 'repeats' => true]);
    $run = fn () => $this->artisan('finance:watch')->assertSuccessful();
    $run();
    expect(($this->in)(fn () => CentreCost::query()->count()))->toBe(1); // No yes yet.
    ($this->go)('/costs/'.($this->in)(fn () => CentreCost::query()->sole()->id).'/answer', ['yes' => true], FIN_OWNER);
    $run();
    $run();
    // April has 30 days. May comes on the 31st.
    expect(($this->in)(fn () => CentreCost::query()->orderBy('day')->pluck('day')->all()))->toBe(['2027-03-31', '2027-04-30']);
    $repeat = ($this->page)('/finance/costs')['page']['repeats'][0]['id'];
    ($this->go)("/repeats/{$repeat}/stop");
    $this->travelTo('2027-07-05 10:00');
    $run();
    expect(($this->in)(fn () => CentreCost::query()->count()))->toBe(2);
});

it('keeps the photo of a bill locked, and shows it only to finance', function (): void {
    Storage::fake(config()->string('platform.papers_disk'));
    ($this->cost)(['photo' => UploadedFile::fake()->image('bill.jpg', 900, 1200)])->assertSessionHasNoErrors();
    $cost = ($this->in)(fn () => CentreCost::query()->sole());
    $kept = (string) Storage::disk(config()->string('platform.papers_disk'))->get($cost->path());
    expect($kept)->not->toBe('')->not->toContain('JFIF');
    at($this, FIN_MONEY, $this->centre)->get("/centre/finance/costs/{$cost->id}/photo")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    at($this, FIN_DESK, $this->centre)->get("/centre/finance/costs/{$cost->id}/photo")->assertForbidden();
});

it('gives a doctor the share of what was paid, and it adds up over two months', function (): void {
    ($this->agree)(['percent' => '62,5']);
    $bill = ($this->bill)('2027-04-10', [[$this->visit, 1, 33_333]]);
    ($this->pay)($bill, '2027-04-10', 11_111);
    ($this->pay)($bill, '2027-05-02', 22_222);
    $april = ($this->share)()['preview'];
    $may = ($this->share)('2027-05-01')['preview'];
    expect($april['total'] + $may['total'])->toBe(ShareMath::part(33_333, ['points' => 6_250]))->and($april['base'] + $may['base'])->toBe(33_333);
});

it('takes the terms of the day of the bill, own rules per service, and VAT off first', function (): void {
    ($this->agree)(['basis' => 'billed', 'percent' => '50', 'services' => [['id' => $this->blood, 'kind' => 'cents', 'value' => '30']]]);
    ($this->agree)(['basis' => 'billed', 'percent' => '70', 'from' => '2027-04-15']);
    ($this->bill)('2027-04-10', [[$this->visit, 1, 11_500, 1_500]]); // 10 000 without VAT: 5 000
    ($this->bill)('2027-04-11', [[$this->blood, 2, 10_000]]); // 2 times R30: 6 000
    $new = ($this->bill)('2027-04-20', [[$this->visit, 1, 10_000]]); // 7 000
    expect(($this->share)()['preview'])->toBe(['base' => 30_000, 'total' => 18_000]);

    // A credit note in May takes off exactly what was given.
    ($this->bill)('2027-05-02', [[$this->visit, -1, -10_000]], $new);
    expect(($this->share)('2027-05-01')['preview'])->toBe(['base' => -10_000, 'total' => -7_000]);
});

it('counts nothing twice when the terms change from billed to paid', function (): void {
    ($this->agree)(['basis' => 'billed', 'percent' => '50']);
    ($this->agree)(['basis' => 'paid', 'percent' => '50', 'from' => '2027-04-15']);
    ($this->pay)(($this->bill)('2027-04-10', [[$this->visit, 1, 10_000]]), '2027-04-20', 10_000);
    ($this->bill)('2027-04-16', [[$this->visit, 1, 40_000]]); // Not paid yet
    expect(($this->share)()['preview']['total'])->toBe(5_000);
});

it('adds a fixed amount by days, and an extra with words', function (): void {
    ($this->agree)(['percent' => '100', 'way' => 'by', 'fixed' => '3 000', 'from' => '2027-04-16']);
    ($this->go)("/doctors/{$this->doctor}/extras", ['key' => (string) Str::uuid(), 'off' => true, 'amount' => '100', 'words' => 'Correction for March', 'month' => '2027-04-01']);
    $row = ($this->share)();
    expect($row['preview']['total'])->toBe(-160_000)->and($row['extras'][0]['cents'])->toBe(-10_000);
    ($this->go)("/extras/{$row['extras'][0]['id']}/back");
    expect(($this->share)()['preview']['total'])->toBe(-150_000)->and(($this->share)()['extras'])->toBe([]);
});

it('lets only the owner agree a share, and only for the care team', function (): void {
    ($this->go)("/doctors/{$this->doctor}/terms", [])->assertForbidden();
    ($this->agree)(['percent' => '101'])->assertSessionHasErrors('percent');
    ($this->agree)([], ($this->in)(fn () => StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->roles === ['receptionist'])->id));
    expect(($this->kind)())->toBe('stopped');
});

it('sends a statement that only this doctor sees, without a name of a patient', function (): void {
    ($this->agree)();
    ($this->agree)([], ($this->in)(fn () => StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->name === 'Dr Priya Naidoo')->id));
    ($this->pay)(($this->bill)('2027-04-10', [[$this->visit, 1, 50_000]]), '2027-04-10', 50_000);
    ($this->go)("/doctors/{$this->doctor}/statement", ['month' => '2027-05-01']);
    expect(($this->kind)())->toBe('stopped'); // May goes on.
    ($this->go)("/doctors/{$this->doctor}/statement", ['month' => '2027-04-01']);
    $id = ($this->in)(fn () => DoctorStatement::query()->sole()->id);
    expect(($this->page)('/my-share', FIN_DOCTOR))->toHaveKey('myShare', 1);
    $seen = at($this, FIN_DOCTOR, $this->centre)->get("/centre/statements/{$id}")->assertOk();
    expect($seen->viewData('page')['props']['statement']['body']['total'])->toBe(30_000)->and($seen->getContent())->not->toContain('Khumalo');
    at($this, FIN_SECOND, $this->centre)->get("/centre/statements/{$id}")->assertForbidden();
    at($this, FIN_MANAGER, $this->centre)->get("/centre/statements/{$id}")->assertForbidden();

    // Finance cannot say yes for the doctor.
    at($this, FIN_MONEY, $this->centre)->post("/centre/statements/{$id}/answer", ['yes' => true])->assertNotFound();
    at($this, FIN_SECOND, $this->centre)->post("/centre/statements/{$id}/answer", ['yes' => true])->assertNotFound();
    at($this, FIN_DOCTOR, $this->centre)->post("/centre/statements/{$id}/answer", ['yes' => false, 'words' => 'Where is bill 1002?']);
    expect(($this->share)()['statement']['answer'])->toBe('Where is bill 1002?');
    ($this->go)("/statements/{$id}/paid", ['paid' => true]);
    expect(($this->kind)())->toBe('stopped');

    // A new one replaces it. The first one cannot be answered any more.
    ($this->go)("/doctors/{$this->doctor}/extras", ['key' => (string) Str::uuid(), 'off' => false, 'amount' => '50', 'words' => 'Bill 1002', 'month' => '2027-04-01']);
    ($this->go)("/doctors/{$this->doctor}/statement", ['month' => '2027-04-01']);
    at($this, FIN_DOCTOR, $this->centre)->post("/centre/statements/{$id}/answer", ['yes' => true]);
    expect(($this->kind)())->toBe('stopped');
    [$second, $total] = ($this->in)(fn () => [$s = DoctorStatement::newest()->sole(), $s->total()]);
    expect($second->version)->toBe(2)->and($total)->toBe(35_000);
    at($this, FIN_DOCTOR, $this->centre)->post("/centre/statements/{$second->id}/answer", ['yes' => true]);
    ($this->go)("/doctors/{$this->doctor}/statement", ['month' => '2027-04-01']);
    expect(($this->kind)())->toBe('stopped'); // Nothing has changed.
    ($this->go)("/statements/{$second->id}/paid", ['paid' => true]);
    expect(($this->kind)())->toBe('done');
});

it('does not reach back into a month with a statement', function (): void {
    ($this->agree)();
    ($this->pay)(($this->bill)('2027-04-10', [[$this->visit, 1, 50_000]]), '2027-04-10', 50_000);
    ($this->go)("/doctors/{$this->doctor}/statement", ['month' => '2027-04-01']);
    ($this->agree)(['percent' => '10', 'from' => '2027-04-20']);
    expect(($this->kind)())->toBe('stopped');
    ($this->agree)(['percent' => '10', 'from' => '2027-05-01']);
    expect(($this->kind)())->toBe('done');
});

it('reads the files of the banks', function (string $text, array $first, ?string $account): void {
    $found = BankFileReader::read($text);
    expect($found['lines'][0])->toBe($first)->and($found['account'])->toBe($account);
})->with([
    'day first, with words above' => ["Account Number:,62012345678\nBalance:,100.00\n\nDate,Amount,Balance,Description\n05/04/2027,-18500.00,100.00,MAGTAPE DEBIT RENT\n", ['day' => '2027-04-05', 'cents' => -1_850_000, 'words' => 'MAGTAPE DEBIT RENT'], '62012345678'],
    'empty first line, two columns, semicolon' => ["\r\nTransaction Date;Description;Debit;Credit\r\n2027/04/05;CARD SETTLEMENT;;1 234,56\r\n", ['day' => '2027-04-05', 'cents' => 123_456, 'words' => 'CARD SETTLEMENT'], null],
    'year first, below zero in brackets' => ["Date,Description,Amount\n2027-04-05,\"Fees, monthly\",(75.50)\nTotal,,1.00\n", ['day' => '2027-04-05', 'cents' => -7_550, 'words' => 'Fees, monthly'], null],
    'month as a word' => ["\"Date\",\"Details\",\"Amount\"\n\"05 Apr 2027\",\"PAYMENT 62012345678 REF 1023\",\"520.00\"\n", ['day' => '2027-04-05', 'cents' => 52_000, 'words' => 'PAYMENT …5678 REF 1023'], null],
    'OFX without closing marks' => ["OFXHEADER:100\n<OFX><BANKACCTFROM><ACCTID>62012345678\n<BANKTRANLIST>\n <STMTTRN>\n <TRNTYPE>CREDIT\n <DTPOSTED>20270405120000[+2:SAST]\n <TRNAMT>520.00\n <FITID>1\n <NAME>S KHUMALO &amp; CO\n </STMTTRN></BANKTRANLIST></OFX>", ['day' => '2027-04-05', 'cents' => 52_000, 'words' => 'S KHUMALO & CO'], '62012345678'],
    'OFX as XML' => ['<?xml version="1.0"?><OFX><ACCTID>62012345678</ACCTID><STMTTRN><DTPOSTED>20270405</DTPOSTED><TRNAMT>-9,50</TRNAMT><NAME>FEE</NAME><MEMO>FEE</MEMO></STMTTRN></OFX>', ['day' => '2027-04-05', 'cents' => -950, 'words' => 'FEE'], '62012345678'],
]);

it('does not guess at a file', function (string $text): void {
    expect(fn () => BankFileReader::read($text))->toThrow(Refusal::class);
})->with(['month first' => "Date,Amount\n04/13/2027,5\n", 'no columns' => "a,b\n1,2\n", 'words for money' => "Date,Amount\n05/04/2027,five\n", 'empty' => '', 'picture' => "\x89PNG\0\0\0", 'only columns' => "Date,Amount\n"]);

it('takes the same file twice without a double, also as another kind of file', function (): void {
    $csv = "Account,62012345678\nDate,Description,Amount\n05/04/2027,PARKING,10.00\n05/04/2027,PARKING,10.00\n06/04/2027,RENT,-500.00\n";
    ($this->bank)($csv);
    ($this->bank)($csv);
    ($this->bank)('<OFX><ACCTID>62012345678<STMTTRN><DTPOSTED>20270405<TRNAMT>10.00<NAME>OTHER WORDS<STMTTRN><DTPOSTED>20270407<TRNAMT>7.00<NAME>NEW</OFX>');
    expect(($this->in)(fn () => BankLine::query()->count()))->toBe(4)->and(($this->lines)()['files'][1])->toMatchArray(['added' => 0, 'known' => 3, 'account' => '5678']);

    // Another account needs a tick.
    $other = "Account,99900001111\nDate,Description,Amount\n05/04/2027,X,10.00\n";
    ($this->bank)($other)->assertSessionHasErrors('other');
    ($this->bank)($other, ['other' => true])->assertSessionHasNoErrors();
    expect(($this->in)(fn () => BankLine::query()->count()))->toBe(5);

    // What the bank wrote is locked in the database.
    expect(($this->in)(fn () => DB::table('bank_lines')->pluck('words')->implode(' ')))->not->toContain('PARKING');
});

it('finds where a line belongs, and is sure only when one thing fits', function (): void {
    $bill = ($this->bill)('2027-04-10', [[$this->visit, 1, 52_000]]);
    ($this->pay)($bill, '2027-04-10', 52_000, 'bank_transfer');
    ($this->pay)(($this->bill)('2027-04-12', [[$this->visit, 1, 30_000]]), '2027-04-12', 30_000);
    ($this->pay)(($this->bill)('2027-04-12', [[$this->visit, 1, 20_000]]), '2027-04-12', 20_000);
    ($this->pay)(($this->bill)('2027-04-20', [[$this->visit, 1, 100_000]]), '2027-04-20', 100_000);
    $open = ($this->bill)('2027-04-21', [[$this->visit, 1, 44_400]]);
    ($this->cost)([], FIN_OWNER);
    ($this->bank)("Date,Description,Amount\n11/04/2027,EFT S KHUMALO,520.00\n13/04/2027,CARD SETTLEMENT,500.00\n21/04/2027,CARD SETTLEMENT,975.00\n22/04/2027,EFT INV {$open->number},444.00\n07/04/2027,MAIN ROAD PROPERTIES,-18500.00\n30/04/2027,MONTHLY FEE,-75.50\n");
    $by = collect(($this->lines)()['lines'])->keyBy('cents');
    expect($by[52_000]['suggestions'][0])->toMatchArray(['kind' => 'payments', 'sure' => true])
        ->and($by[50_000]['suggestions'][0])->toMatchArray(['sure' => true, 'fee' => 0])->and($by[50_000]['suggestions'][0]['ids'])->toHaveCount(2)
        ->and($by[97_500]['suggestions'][0])->toMatchArray(['sure' => false, 'fee' => 2_500])
        ->and($by[44_400]['suggestions'][0])->toMatchArray(['kind' => 'bill', 'sure' => false])
        ->and($by[-1_850_000]['suggestions'][0])->toMatchArray(['kind' => 'cost', 'sure' => true])
        ->and($by[-7_550]['suggestions'])->toBe([]);

    ($this->go)('/bank/sure');
    expect(($this->lines)()['numbers']['open'])->toBe(3)->and(($this->in)(fn () => CentreCost::query()->sole()->paid_on))->toBe('2027-04-07');

    // The fee becomes a cost. The payment of the open bill is written down.
    ($this->go)("/bank/{$by[97_500]['id']}/match", ['kind' => 'payments', 'ids' => $by[97_500]['suggestions'][0]['ids']]);
    ($this->go)("/bank/{$by[44_400]['id']}/match", ['kind' => 'bill', 'ids' => [$open->id]]);
    ($this->go)("/bank/{$by[-7_550]['id']}/cost", ['kind' => 'bank', 'name' => 'Monthly fee']);
    expect(($this->in)(fn () => [$open->refresh()->open(), CentreCost::query()->where('kind', 'bank')->orderByDesc('cents')->pluck('cents')->all(), Payment::query()->orderByDesc('number')->firstOrFail()->day]))->toBe([0, [7_550, 2_500], '2027-05-03']);

    // Every line adds up to what the bank says.
    expect(($this->in)(fn () => DB::select('select l.id from bank_lines l join bank_matches m on m.line_id = l.id and m.undone_at is null group by l.id, l.cents having sum(m.cents) <> l.cents')))->toBe([]);
});

it('uses a payment for one line only, and undoes a match', function (): void {
    $payment = ($this->pay)(($this->bill)('2027-04-10', [[$this->visit, 1, 52_000]]), '2027-04-10', 52_000, 'bank_transfer');
    ($this->bank)("Date,Description,Amount\n11/04/2027,EFT KHUMALO,520.00\n12/04/2027,EFT KHUMALO,520.00\n13/04/2027,EFT KHUMALO,510.00\n");
    [$third, $second, $first] = ($this->lines)()['lines'];
    expect($first['suggestions'][0]['sure'])->toBeFalse(); // Two lines, one payment.
    $match = ['kind' => 'payments', 'ids' => [$payment->id]];
    ($this->go)("/bank/{$third['id']}/match", $match);
    expect(($this->kind)())->toBe('stopped'); // R10 less is no fee for a transfer.
    ($this->go)("/bank/{$first['id']}/match", $match);
    ($this->go)("/bank/{$second['id']}/match", $match);
    expect(($this->kind)())->toBe('stopped');
    ($this->go)("/bank/{$first['id']}/undo");
    ($this->go)("/bank/{$second['id']}/match", $match);
    expect(($this->kind)())->toBe('done')->and(($this->in)(fn () => BankMatch::query()->count()))->toBe(2);

    // Also when a program tries it.
    expect(fn () => ($this->in)(fn () => BankMatch::create(['line_id' => $first['id'], 'kind' => 'payment', 'target_id' => $payment->id, 'cents' => 52_000, 'made_by' => $this->owner])))->toThrow(QueryException::class);
});

it('leaves the own deposit to somebody else', function (): void {
    ($this->in)(fn () => SafeMove::create(['kind' => 'bank', 'amount_cents' => -300_000, 'day' => '2027-04-09', 'key' => (string) Str::uuid(), 'moved_by' => StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->roles === ['centre-finance'])->id]));
    ($this->bank)("Date,Description,Amount\n10/04/2027,CASH DEPOSIT,3000.00\n");
    ($this->go)('/bank/sure');
    expect(($this->lines)()['numbers']['open'])->toBe(1);
    ($this->go)('/bank/sure', [], FIN_MANAGER);
    expect(($this->lines)()['numbers']['open'])->toBe(0);
});

it('closes a month, and then nothing gets in any more', function (): void {
    ($this->agree)();
    ($this->pay)(($this->bill)('2027-04-10', [[$this->visit, 1, 50_000]]), '2027-04-10', 50_000);
    ($this->cost)();
    $close = fn (string $who = FIN_MONEY, string $month = '2027-04-01') => ($this->go)('/month/close', ['month' => $month, 'sure' => true], $who);
    $must = fn (): array => array_column(array_filter(($this->page)('/finance/month?month=2027-04-01')['page']['checks'], fn (array $c): bool => $c['must']), 'title');
    expect($must())->toBe(['A cost waits for a yes', 'A doctor has no statement yet']);
    $close();
    expect(($this->kind)())->toBe('stopped');
    ($this->go)('/costs/'.($this->in)(fn () => CentreCost::query()->sole()->id).'/answer', ['yes' => true], FIN_OWNER);
    ($this->go)("/doctors/{$this->doctor}/statement", ['month' => '2027-04-01']);
    expect($must())->toBe([]);
    $close(FIN_MONEY, '2027-05-01');
    expect(($this->kind)())->toBe('stopped'); // May goes on.
    $close(FIN_MANAGER)->assertForbidden();
    ($this->go)('/month/close', ['month' => '2027-04-01'])->assertSessionHasErrors('sure');
    $close();
    $page = ($this->page)('/finance/month?month=2027-04-01')['page'];
    expect($page['closed']['by'])->toBe('Fikile Money')->and($page['sheet'])->toMatchArray(['received' => 50_000, 'costs' => 1_850_000, 'shares' => 30_000, 'left' => 50_000 - 1_850_000 - 30_000]);

    // The pages refuse with words, and the database refuses every program.
    ($this->cost)(['day' => '2027-04-20', 'due' => '2027-04-20'], FIN_OWNER);
    expect(($this->kind)())->toBe('stopped');
    ($this->go)('/costs/'.($this->in)(fn () => CentreCost::query()->sole()->id).'/out', ['why' => 'x'], FIN_OWNER);
    expect(($this->kind)())->toBe('stopped');
    ($this->go)("/doctors/{$this->doctor}/extras", ['key' => (string) Str::uuid(), 'off' => false, 'amount' => '50', 'words' => 'Late', 'month' => '2027-04-01']);
    expect(($this->kind)())->toBe('stopped')->and(fn () => ($this->bill)('2027-04-30', [[$this->visit, 1, 100]]))->toThrow(QueryException::class, 'closed');
    expect(($this->bill)('2027-05-01', [[$this->visit, 1, 100]])->day)->toBe('2027-05-01');

    // Only the owner opens it, with a reason, and both stay in the list.
    ($this->go)('/month/open', ['month' => '2027-04-01', 'why' => 'x'])->assertForbidden();
    ($this->go)('/month/open', ['month' => '2027-04-01'], FIN_OWNER)->assertSessionHasErrors('why');
    ($this->go)('/month/open', ['month' => '2027-04-01', 'why' => 'A bill of the laboratory was forgotten'], FIN_OWNER);
    expect(array_column(($this->page)('/finance/month?month=2027-04-01')['page']['history'], 'kind'))->toBe(['opened', 'closed'])->and(($this->bill)('2027-04-30', [[$this->visit, 1, 100]])->day)->toBe('2027-04-30');
});

it('puts a late fee of a closed month into this month', function (): void {
    ($this->pay)(($this->bill)('2027-04-29', [[$this->visit, 1, 100_000]]), '2027-04-29', 100_000);
    ($this->go)('/month/close', ['month' => '2027-04-01', 'sure' => true]);
    ($this->bank)("Date,Description,Amount\n30/04/2027,CARD,970.00\n");
    $line = ($this->lines)()['lines'][0];
    ($this->go)("/bank/{$line['id']}/match", ['kind' => 'payments', 'ids' => $line['suggestions'][0]['ids']]);
    expect(($this->in)(fn () => CentreCost::query()->sole()->day))->toBe('2027-05-03');
});

it('hides the shares from a practice manager, also in the month', function (): void {
    ($this->agree)();
    ($this->pay)(($this->bill)('2027-04-10', [[$this->visit, 1, 50_000]]), '2027-04-10', 50_000);
    $sheet = ($this->page)('/finance/month?month=2027-04-01', FIN_MANAGER)['page']['sheet'];
    expect($sheet['shares'])->toBeNull()->and($sheet['left'])->toBeNull()->and($sheet['doctors'])->toBe([])->and(($this->page)('/finance', FIN_MANAGER)['money'])->toMatchArray(['shares' => null, 'left' => null, 'doctors' => null]);
});

it('gives the accountant a sheet without sums that run and without patients', function (): void {
    ($this->pay)(($this->bill)('2027-04-10', [[$this->visit, 1, 50_000]]), '2027-04-10', 50_000);
    ($this->cost)(['name' => '=HYPERLINK("http://bad")'], FIN_OWNER);
    $text = (string) at($this, FIN_MONEY, $this->centre)->get('/centre/finance/month/file?month=2027-04-01')->assertOk()->assertDownload('month-2027-04.csv')->getContent();
    expect($text)->toContain('"Payment","2027-04-10"', '"500.00"', 'Rent and rooms: =HYPERLINK', '"-18500.00"', 'Not closed')->not->toContain('Khumalo', '"=');
});

it('keeps the money of one centre away from the next', function (): void {
    ($this->cost)();
    $cost = ($this->in)(fn () => CentreCost::query()->sole()->id);
    $next = openCentre('Moonlight', '0821271009');
    at($this, '0821271009', $next)->post("/centre/finance/costs/{$cost}/answer", ['yes' => true])->assertNotFound();
    expect(($this->in)(fn () => CentreCost::query()->count(), $next))->toBe(0);

    // A closed month of one centre does not close the next one.
    ($this->go)('/month/close', ['month' => '2027-03-01', 'sure' => true]);
    expect(($this->in)(fn () => app(Months::class)->closed(), $next))->toBe([])->and(($this->in)(fn () => app(Months::class)->closed()))->toBe(['2027-03-01']);
});

it('puts the price of the plan on the bill', function (): void {
    expect(AgreedPrices::parts(3, [80_000, 80_000]))->toBe([['quantity' => 2, 'price' => 80_000], ['quantity' => 1, 'price' => null]])
        ->and(AgreedPrices::parts(1, [80_000, 90_000]))->toBe([['quantity' => 1, 'price' => 80_000]])->and(AgreedPrices::parts(2, []))->toBe([['quantity' => 2, 'price' => null]]);
});
