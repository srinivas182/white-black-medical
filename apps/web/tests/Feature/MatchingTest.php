<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Claims\ClaimAnswer;
use App\Country\Country;
use App\Demo\DemoAnswers;
use App\Files\Table;
use App\Finance\BankLine;
use App\Finance\BankMatch;
use App\Finance\Matcher;
use App\Finance\MoneyFinder;
use App\Matching\FileShape;
use App\Matching\LetGo;
use App\Matching\PayPlan;
use App\Matching\Remit;
use App\Matching\RemitLine;
use App\Matching\RemitNote;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const PM_OWNER = '0821655001';
const PM_CLERK = '0821655002';
const PM_MOTHER = '0821655003';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-15 10:00', new DateTimeZone('Africa/Johannesburg')));
    config(['platform.demo' => true]);
    // Bills, claims and people of the demo, without its payments.
    $this->artisan('demo:centre', ['phone' => PM_OWNER, 'name' => 'Sunrise', '--claims' => PM_CLERK, '--link' => true, '--money' => PM_MOTHER])->assertSuccessful();
    $this->centre = Centre::query()->where('name', 'Sunrise')->sole();
    $this->turn = function (array $off = []): void {
        foreach (['finance', 'money_check', 'claims', 'claims-answers', 'patient-money', 'proof-pack', 'match-payments'] as $k) {
            Update::query()->updateOrCreate(['key' => $k], ['state' => in_array($k, $off, true) ? 'off' : 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        }

        in_array('match-payments', $off, true) && Update::query()->where('key', 'match-payments')->delete();
        app()->forgetScopedInstances();
    };
    ($this->turn)();
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $this->as = function (string $phone = PM_OWNER): object {
        $this->flushSession();

        return at($this, $phone, $this->centre);
    };
    $this->props = fn (TestResponse $r): array => $r->assertOk()->viewData('page')['props'];
    $this->csv = fn (array $rows): UploadedFile => UploadedFile::fake()->createWithContent('list.csv', implode("\n", array_map(fn (array $r): string => implode(',', array_map(fn (mixed $c): string => Table::cell((string) $c), $r)), $rows)));
    /** Claims that were sent. Each one of a patient with a medical aid. */
    $this->claims = function (int $many, string $scheme = 'Demo Scheme Blue'): array {
        return ($this->in)(function () use ($many, $scheme): array {
            $owner = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner());
            $patients = Patient::query()->orderBy('file_number')->get()->filter(fn (Patient $p): bool => ($p->medical_aid['scheme'] ?? '') === $scheme)->values();
            $out = [];

            for ($i = 0; $i < $many; $i++) {
                $claim = app(DemoAnswers::class)->claim($patients[$i % $patients->count()], ['Doctor visit'], $this->centre, Country::of('ZA'), $owner);
                $claim->forceFill(['state' => 'given', 'given' => ['way' => 'site', 'on' => '2027-09-01', 'reference' => 'W', 'by' => 'x']])->save();
                $out[] = ['id' => $claim->bill_id, 'number' => $claim->bill->number, 'member' => (string) $claim->bill->details['medicalAid']['member'], 'day' => $claim->bill->day, 'cents' => $claim->bill->total_cents, 'name' => $claim->bill->details['patient']];
            }

            return $out;
        });
    };
    $this->list = function (array $claims, array $change = [], string $ref = 'PAY 1', string $on = '2027-09-14'): UploadedFile {
        return ($this->csv)([['Payment reference', 'Payment date', 'Your reference', 'Member number', 'Patient name', 'Service date', 'Claimed', 'Paid', 'Reason'], ...array_map(fn (array $c, int $i): array => array_values([...['ref' => $ref, 'on' => $on, 'number' => $c['number'], 'member' => $c['member'], 'name' => $c['name'], 'day' => $c['day'], 'asked' => Table::money($c['cents']), 'paid' => Table::money($c['cents']), 'why' => ''], ...($change[$i] ?? [])]), $claims, array_keys($claims))]);
    };
    $this->bank = fn (array $lines, string $who = PM_OWNER): TestResponse => ($this->as)($who)->post('/centre/finance/bank', ['file' => ($this->csv)([['Account Number', '62000004417'], ['Date', 'Description', 'Amount'], ...array_map(fn (array $l): array => [$l[0], $l[1], Table::money($l[2])], $lines)])]);
    $this->read = fn (UploadedFile $file, string $scheme = 'Demo Scheme Blue', array $more = [], string $who = PM_CLERK): TestResponse => ($this->as)($who)->post('/centre/matching', ['file' => $file, 'scheme' => $scheme, ...$more]);
    $this->open = fn (string $id): int => ($this->in)(fn (): int => Bill::query()->with(['payments', 'creditNote'])->findOrFail($id)->open());
    /** Every matched line of the bank still is the sum of what belongs to it. */
    $this->adds = fn (): int => ($this->in)(fn (): int => collect(app(MoneyFinder::class)->sums('2027-09-01', '2027-12-31', Country::of('ZA')))->sum('wrong'));
});

it('splits one payment over many claims by itself, when the bank shows it', function (): void {
    $c = ($this->claims)(4);
    $sum = array_sum(array_column($c, 'cents'));
    ($this->read)(($this->list)($c))->assertSessionHas('message.kind', 'done');
    // Without the bank nothing is written down.
    expect(($this->open)($c[0]['id']))->toBe($c[0]['cents'])->and(($this->in)(fn () => Remit::query()->sole()->only(['many', 'cents', 'line_id'])))->toBe(['many' => 4, 'cents' => $sum, 'line_id' => null]);
    ($this->bank)([['2027-09-14', 'DEMO SCHEME BLUE PAY 1', $sum], ['2027-09-14', 'SOMETHING', 100]])->assertSessionHas('message.kind', 'done');

    foreach ($c as $x) {
        expect(($this->open)($x['id']))->toBe(0);
    }

    ($this->in)(function () use ($c): void {
        expect(RemitLine::query()->where(['state' => 'done', 'how' => 'itself'])->count())->toBe(4)->and(ClaimAnswer::query()->whereNotNull('confirmed_at')->whereIn('claim_id', Claim::query()->whereIn('bill_id', array_column($c, 'id'))->select('id'))->count())->toBe(4)
            ->and(BankMatch::query()->where('kind', 'payment')->whereNull('undone_at')->count())->toBe(4)->and(BankMatch::query()->where('kind', 'remit')->whereNull('undone_at')->count())->toBe(0);
    });
    $page = ($this->props)(($this->as)()->get('/centre/matching'))['page'];
    // Five of the six: four claims and the payment. "Something" is not known.
    expect($page['numbers'])->toMatchArray(['rate' => 83, 'all' => 6, 'open' => 0, 'lostLines' => 1])->and(($this->adds)())->toBe(0);
});

it('works the other way round too, and the same file twice counts once', function (): void {
    $c = ($this->claims)(3);
    ($this->bank)([['2027-09-14', 'DEMO SCHEME BLUE', array_sum(array_column($c, 'cents'))]]);
    ($this->read)(($this->list)($c));
    ($this->read)(($this->list)($c))->assertSessionHas('message.title', 'Nothing new');
    expect(($this->open)($c[2]['id']))->toBe(0)->and(($this->in)(fn (): array => [Remit::query()->count(), RemitLine::query()->count(), Payment::query()->where('way', PayWay::MedicalAid)->whereIn('bill_id', array_column($c, 'id'))->count()]))->toBe([1, 3, 3]);
    // The same payment with another line in it: nobody guesses.
    ($this->read)(($this->list)([...$c, ...($this->claims)(1)]))->assertSessionHas('message.kind', 'stopped');
});

it('never guesses: whatever speaks against it needs a person', function (array $change, string $says): void {
    $c = ($this->claims)(2);
    $file = ($this->list)($c, [1 => $change]);
    $paid = $c[0]['cents'] + (isset($change['paid']) ? (int) round(100 * (float) $change['paid']) : $c[1]['cents']);
    ($this->bank)([['2027-09-14', 'DEMO SCHEME BLUE', $paid]]);
    ($this->read)($file);
    [$first, $second] = ($this->in)(fn (): array => RemitLine::query()->orderBy('n')->get()->map(fn (RemitLine $l): string => $l->state)->all());
    expect([$first, $second])->toBe(['done', 'open'])->and(($this->open)($c[1]['id']))->toBe($c[1]['cents'])->and(($this->adds)())->toBe(0);
    $id = ($this->in)(fn (): string => Remit::query()->sole()->id);
    $line = ($this->props)(($this->as)(PM_CLERK)->get("/centre/matching/{$id}"))['remit']['lines'][0];
    expect(implode(' ', $line['but']))->toContain($says);
})->with([
    'an unknown number' => [['number' => '987654'], 'We have no bill with this number'],
    'another day' => [['day' => '2027-08-02'], 'the bill is of'],
    'another amount asked' => [['asked' => '1.00'], 'They write R1'],
    'another member' => [['member' => '1112223'], 'member is another one'],
    'more than the bill' => [['paid' => '99999.00', 'asked' => ''], 'is open on this bill'],
    'money taken back' => [['paid' => '-10.00', 'asked' => ''], 'took money back'],
]);

it('finds a bill without our number only when member, day and amount leave one', function (): void {
    $this->travel(1)->days();
    $many = ($this->in)(fn (): int => Patient::query()->get()->filter(fn (Patient $p): bool => ($p->medical_aid['scheme'] ?? '') === 'Demo Scheme Blue')->count());
    // The first and the last are of the same person, the second is not.
    $c = ($this->claims)($many + 1);
    $some = [$c[0], $c[1], $c[$many]];
    ($this->bank)([['2027-09-16', 'DEMO SCHEME BLUE', array_sum(array_column($some, 'cents'))]]);
    ($this->read)(($this->list)($some, [0 => ['number' => ''], 1 => ['number' => ''], 2 => ['number' => '']], on: '2027-09-16'));
    expect($many)->toBeGreaterThan(1)->and(($this->in)(fn () => RemitLine::query()->orderBy('n')->pluck('state')->all()))->toBe(['open', 'done', 'open']);
});

it('looks at two lines for one bill, and at another medical aid', function (): void {
    $c = ($this->claims)(1);
    ($this->read)(($this->list)([$c[0], $c[0]], [0 => ['paid' => '1.00'], 1 => ['paid' => '2.00']]));
    ($this->bank)([['2027-09-14', 'DEMO SCHEME BLUE', 300]]);
    expect(($this->in)(fn () => RemitLine::query()->where('state', 'open')->count()))->toBe(2);
    $d = ($this->claims)(1);
    ($this->read)(($this->list)($d, ref: 'PAY 2'), 'Other Fund');
    ($this->bank)([['2027-09-14', 'OTHER FUND PAY 2', $d[0]['cents']]]);
    expect(($this->open)($d[0]['id']))->toBe($d[0]['cents']);
});

it('ties the money by itself only when one line has the name or the number', function (): void {
    $c = ($this->claims)(1);
    ($this->read)(($this->list)($c));
    ($this->bank)([['2027-09-14', 'EFT CREDIT', $c[0]['cents']]]);
    $id = ($this->in)(fn (): string => Remit::query()->sole()->id);
    $page = ($this->props)(($this->as)(PM_CLERK)->get("/centre/matching/{$id}"))['remit'];
    expect($page['atBank'])->toBeFalse()->and($page['ties'])->toHaveCount(1)->and($page['ties'][0]['sure'])->toBeFalse();
    // Nothing is written down before the money is there.
    ($this->as)(PM_CLERK)->post("/centre/matching/{$id}/{$page['lines'][0]['id']}")->assertSessionHas('message.kind', 'stopped');
    ($this->as)(PM_CLERK)->post("/centre/matching/{$id}/bank", ['line' => $page['ties'][0]['id']])->assertSessionHas('message.kind', 'done');
    expect(($this->open)($c[0]['id']))->toBe(0);
    ($this->as)(PM_CLERK)->post("/centre/matching/{$id}/bank/undo")->assertSessionHas('message.kind', 'stopped');
    // The page of the bank does not take it apart.
    ($this->as)()->post("/centre/finance/bank/{$page['ties'][0]['id']}/undo")->assertSessionHas('message.kind', 'stopped');
});

it('takes one tap for the rest, puts aside what nobody knows, and the line of the bank always adds up', function (): void {
    $c = ($this->claims)(3);
    ($this->bank)([['2027-09-14', 'DEMO SCHEME BLUE', array_sum(array_column($c, 'cents'))]]);
    ($this->read)(($this->list)($c, [1 => ['number' => '987654', 'member' => ''], 2 => ['number' => '987655', 'member' => '']]));
    $id = ($this->in)(fn (): string => Remit::query()->sole()->id);
    [$one, $two] = ($this->in)(fn (): array => RemitLine::query()->where('state', 'open')->orderBy('n')->pluck('id')->all());
    expect(($this->adds)())->toBe(0);
    ($this->as)(PM_CLERK)->post("/centre/matching/{$id}/{$one}")->assertSessionHas('message.kind', 'stopped');
    ($this->as)(PM_CLERK)->post("/centre/matching/{$id}/{$one}", ['number' => $c[1]['number']])->assertSessionHas('message.kind', 'done');
    ($this->as)(PM_CLERK)->post("/centre/matching/{$id}/{$one}", ['number' => $c[1]['number']])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(PM_CLERK)->post("/centre/matching/{$id}/{$two}/aside", ['why' => ''])->assertSessionHasErrors('why');
    ($this->as)(PM_CLERK)->post("/centre/matching/{$id}/{$two}/aside", ['why' => 'Not our patient'])->assertSessionHas('message.kind', 'done');
    expect(($this->open)($c[1]['id']))->toBe(0)->and(($this->adds)())->toBe(0)->and(($this->props)(($this->as)()->get('/centre/matching'))['page']['numbers']['lost'])->toBe($c[2]['cents'])
        ->and(($this->in)(fn () => RemitLine::query()->findOrFail($one)->how))->toBe('person');
    ($this->in)(fn () => expect(fn () => DB::transaction(fn () => RemitNote::query()->toBase()->update(['by_id' => (string) str()->uuid()])))->toThrow(QueryException::class));
});

it('takes a line back on the same day and on a later one, and keeps the history', function (int $days): void {
    $c = ($this->claims)(2);
    ($this->bank)([['2027-09-14', 'DEMO SCHEME BLUE', $c[0]['cents'] + $c[1]['cents']]]);
    ($this->read)(($this->list)($c));
    [$id, $line] = ($this->in)(fn (): array => [Remit::query()->sole()->id, RemitLine::query()->orderBy('n')->first()->id]);
    $this->travel($days)->days();
    ($this->as)(PM_CLERK)->post("/centre/matching/{$id}/{$line}/undo")->assertSessionHas('message.kind', 'done');
    expect(($this->open)($c[0]['id']))->toBe($c[0]['cents'])->and(($this->adds)())->toBe(0);
    ($this->in)(function () use ($c): void {
        expect(Payment::query()->where('bill_id', $c[0]['id'])->count())->toBe(2)->and(Claim::query()->where('bill_id', $c[0]['id'])->sole()->answer_id)->toBeNull()->and(RemitNote::query()->get()->last()->words)->toBe('Taken back');
    });
    // And again on the right one.
    ($this->as)(PM_CLERK)->post("/centre/matching/{$id}/{$line}")->assertSessionHas('message.kind', 'done');
    expect(($this->open)($c[0]['id']))->toBe(0)->and(($this->adds)())->toBe(0);
})->with([0, 3]);

it('writes down money that a medical aid took back, but only after a person said yes', function (): void {
    $c = ($this->claims)(2);
    ($this->bank)([['2027-09-13', 'DEMO SCHEME BLUE', $c[0]['cents']]]);
    ($this->read)(($this->list)([$c[0]], on: '2027-09-13'));
    ($this->bank)([['2027-09-14', 'DEMO SCHEME BLUE', $c[1]['cents'] - 5_000]]);
    ($this->read)(($this->list)([$c[0], $c[1]], [0 => ['paid' => '-50.00', 'asked' => '', 'why' => 'Paid too much']], 'PAY 2'));
    [$id, $line] = ($this->in)(fn (): array => [($r = Remit::query()->where('reference', 'PAY 2')->sole())->id, RemitLine::query()->where(['remit_id' => $r->id, 'state' => 'open'])->sole()->id]);
    ($this->as)(PM_CLERK)->post("/centre/matching/{$id}/{$line}")->assertSessionHas('message.kind', 'done');
    expect(($this->open)($c[0]['id']))->toBe(5_000)->and(($this->adds)())->toBe(0);
});

it('takes money that somebody has typed already as it is, and does not write it twice', function (): void {
    $c = ($this->claims)(1);
    ($this->as)()->post("/centre/bills/{$c[0]['id']}/payments", ['way' => 'medical_aid', 'amount' => Table::money($c[0]['cents']), 'key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'done');
    ($this->read)(($this->list)($c));
    ($this->bank)([['2027-09-14', 'DEMO SCHEME BLUE PAY 1', $c[0]['cents']]]);
    expect(($this->in)(fn (): array => [Payment::query()->where('bill_id', $c[0]['id'])->count(), RemitLine::query()->sole()->only(['state', 'made'])]))->toBe([1, ['state' => 'done', 'made' => false]]);
});

it('learns the columns of a file once', function (): void {
    $c = ($this->claims)(1)[0];
    $file = fn (int $paid = 100): UploadedFile => ($this->csv)([['Fund list'], ['Ref A', 'Lid', 'Datum X', 'Bedrag', 'Betaal'], [$c['number'], $c['member'], $c['day'], Table::money($c['cents']), Table::money($paid)]]);
    ($this->read)($file())->assertSessionHasErrors('columns');
    $ask = session('columns');
    expect($ask['names'])->toBe(['ref a', 'lid', 'datum x', 'bedrag', 'betaal'])->and($ask['examples'][0][4])->toBe('1.00');
    ($this->read)($file(), more: ['mark' => $ask['mark'], 'chosen' => ['ours' => 0]])->assertSessionHasErrors('columns');
    $chosen = ['ours' => 0, 'member' => 1, 'day' => 2, 'asked' => 3, 'paid' => 4];
    // It does not say when they paid.
    ($this->read)($file(), more: ['mark' => $ask['mark'], 'chosen' => $chosen])->assertSessionHasErrors('on');
    ($this->read)($file(), more: ['mark' => $ask['mark'], 'chosen' => $chosen, 'on' => '2027-09-14'])->assertSessionHas('message.kind', 'done');
    ($this->read)($file(200), more: ['on' => '2027-09-13'])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn () => FileShape::query()->sole()->columns))->toEqual($chosen);
    // The file of a bank with other names.
    $bank = fn (array $more = []): TestResponse => ($this->as)()->post('/centre/finance/bank', ['file' => ($this->csv)([['Wanneer', 'Hoeveel', 'Wat'], ['2027-09-14', '12.50', 'RENTE']]), ...$more]);
    $bank()->assertSessionHasErrors('columns');
    $mark = session('columns')['mark'];
    $bank(['mark' => $mark, 'chosen' => ['day' => 0]])->assertSessionHasErrors('columns');
    $bank(['mark' => $mark, 'chosen' => ['day' => 0, 'amount' => 1, 'words' => 2]])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn () => BankLine::query()->sole()->only(['cents', 'words'])))->toBe(['cents' => 1250, 'words' => 'RENTE']);
});

it('matches 95 of 100 without typing in a month with the usual mistakes, and none wrongly', function (): void {
    $wrong = 0;
    $bank = [];
    $truth = [];

    foreach (['Demo Scheme Blue', 'Demo Scheme Red', 'Demo Scheme Gold'] as $s => $scheme) {
        $c = ($this->claims)(40, $scheme);
        // One in twenty is not clean: a number typed wrongly, or money for somebody else. One in ten is paid short, which is no reason to ask.
        $change = array_fill_keys(range(3, 39, 10), ['paid' => '10.00', 'why' => 'Less']);
        $change[7] = ['number' => '99887', 'member' => ''];
        $change[21] = ['day' => '2027-08-02'];
        ($this->read)(($this->list)($c, $change, "PAY {$s}"), $scheme)->assertSessionHas('message.kind', 'done');
        $bank[] = ['2027-09-14', mb_strtoupper($scheme)." PAY {$s}", array_sum(array_map(fn (array $x, int $i): int => isset($change[$i]['paid']) ? 1_000 : $x['cents'], $c, array_keys($c)))];
        $truth = [...$truth, ...array_map(fn (array $x, int $i): array => [$x['id'], isset($change[$i]['paid']) ? 1_000 : $x['cents'], ! in_array($i, [7, 21], true)], $c, array_keys($c))];
    }

    ($this->bank)($bank)->assertSessionHas('message.kind', 'done');

    foreach ($truth as [$bill, $cents, $clean]) {
        $paid = ($this->in)(fn (): int => (int) Payment::query()->where('bill_id', $bill)->sum('amount_cents'));
        $wrong += (int) ($paid !== ($clean ? $cents : 0));
    }

    $n = ($this->props)(($this->as)()->get('/centre/matching'))['page']['numbers'];
    expect($wrong)->toBe(0)->and($n['rate'])->toBeGreaterThanOrEqual(95)->and($n['all'])->toBe(123)->and($n['open'])->toBe(6)->and(($this->adds)())->toBe(0);
});

it('lets money go only with a second person, and writes a credit note', function (): void {
    $c = ($this->claims)(1);
    $ask = fn (string $who, string $why = 'Too small'): TestResponse => ($this->as)($who)->post("/centre/matching/bills/{$c[0]['id']}/let-go", ['why' => $why]);
    // The medical aid has not answered yet.
    $ask(PM_CLERK)->assertSessionHas('message.kind', 'stopped');
    ($this->bank)([['2027-09-14', 'DEMO SCHEME BLUE', $c[0]['cents'] - 3_000]]);
    ($this->read)(($this->list)($c, [0 => ['paid' => Table::money($c[0]['cents'] - 3_000), 'why' => 'Less']]));
    expect(collect(($this->props)(($this->as)()->get('/centre/matching'))['page']['rest'])->firstWhere('id', $c[0]['id']))->toMatchArray(['open' => 3_000, 'why' => 'Less']);
    $ask(PM_CLERK, '')->assertSessionHasErrors('why');
    $ask(PM_CLERK)->assertSessionHas('message.kind', 'done');
    $ask(PM_CLERK)->assertSessionHas('message.kind', 'stopped');
    $id = ($this->in)(fn (): string => LetGo::query()->sole()->id);
    ($this->as)(PM_CLERK)->post("/centre/matching/let-go/{$id}", ['yes' => true])->assertForbidden();
    ($this->as)()->post("/centre/matching/let-go/{$id}", ['yes' => true])->assertSessionHas('message.kind', 'done');
    ($this->as)()->post("/centre/matching/let-go/{$id}", ['yes' => true])->assertSessionHas('message.kind', 'stopped');
    expect(($this->open)($c[0]['id']))->toBe(0)->and(($this->adds)())->toBe(0)->and(($this->in)(fn () => Bill::query()->where('corrects_id', $c[0]['id'])->sole()->total_cents))->toBe(-3_000);
});

it('does not let the same person ask and say yes while there is somebody else', function (): void {
    $c = ($this->claims)(1);
    ($this->bank)([['2027-09-14', 'DEMO SCHEME BLUE', 1_000]]);
    ($this->read)(($this->list)($c, [0 => ['paid' => '10.00']]));
    ($this->as)()->post("/centre/matching/bills/{$c[0]['id']}/let-go", ['why' => 'Too small']);
    $id = ($this->in)(fn (): string => LetGo::query()->sole()->id);
    $manager = ($this->in)(function (): bool {
        $m = StaffMember::query()->get()->first(fn (StaffMember $m): bool => ! $m->isOwner() && $m->status === 'active');
        $m?->update(['roles' => ['practice-manager']]);

        return $m !== null;
    });
    expect($manager)->toBeTrue();
    ($this->as)()->post("/centre/matching/let-go/{$id}", ['yes' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->as)()->post("/centre/matching/let-go/{$id}", ['yes' => false])->assertSessionHas('message.kind', 'done');
});

it('says that a day fits only when the bank shows all of it, and opens it again when something changes', function (): void {
    $c = ($this->claims)(2);
    $day = fn (): ?array => collect(($this->props)(($this->as)()->get('/centre/matching'))['page']['bankDays'])->firstWhere('day', '2027-09-15');
    // The demo has other payments of today: they are no business of this test.
    ($this->in)(function (): void {
        $line = BankLine::query()->first();
        expect($line)->toBeNull();
    });
    expect($day()['state'])->toBe('wait');
    ($this->as)()->post('/centre/matching/days', ['day' => '2027-09-15'])->assertSessionHas('message.kind', 'stopped');
    $this->travel(1)->days();
    ($this->bank)([['2027-09-16', 'DEMO SCHEME BLUE', $c[0]['cents']]]);
    ($this->read)(($this->list)([$c[0]]));
    $today = fn (): ?array => collect(($this->props)(($this->as)()->get('/centre/matching'))['page']['bankDays'])->firstWhere('day', '2027-09-16');
    expect($today()['state'])->toBe('fits');
    ($this->as)()->post('/centre/matching/days', ['day' => '2027-09-16'])->assertSessionHas('message.kind', 'done');
    expect($today()['state'])->toBe('closed');
    ($this->as)()->post("/centre/bills/{$c[1]['id']}/payments", ['way' => 'medical_aid', 'amount' => '10', 'key' => (string) str()->uuid()]);
    expect($today()['state'])->toBe('open');
});

it('lets a patient pay in parts: agreed in the account, reminded kindly, and never by the program alone', function (): void {
    $mother = ($this->in)(fn (): string => Patient::query()->get()->firstOrFail(fn (Patient $p): bool => $p->first_name === 'Nomvula' && $p->last_name === 'Khoza')->id);
    $make = fn (array $more = []): TestResponse => ($this->as)()->post("/centre/plans/for/{$mother}", ['key' => (string) str()->uuid(), 'first' => '2027-09-17', 'times' => 2, 'paper' => false, ...$more]);
    $make(['times' => 13])->assertSessionHasErrors('times');
    $make(['first' => '2027-12-20'])->assertSessionHasErrors('first');
    // R145 in ten parts is less than R50 each.
    $make(['times' => 10])->assertSessionHasErrors('times');
    $make()->assertSessionHas('message.kind', 'done');
    $make()->assertSessionHas('message.kind', 'stopped');
    $this->flushSession();
    $me = fn (): object => at($this, PM_MOTHER);
    $plan = ($this->props)($me()->get('/me/money'))['mine']['plans'][0];
    expect($plan)->toMatchArray(['state' => 'offered', 'cents' => 14_500])->and(array_column($plan['days'], 'cents'))->toBe([7_250, 7_250])->and(array_column($plan['days'], 'due'))->toBe(['2027-09-17', '2027-10-17']);
    // Nobody is reminded of what was not agreed.
    $this->artisan('plans:remind')->assertSuccessful();
    expect(($this->in)(fn () => CentreMessage::query()->where('template', 'plan_day')->count()))->toBe(0);
    $me()->post("/me/money/{$plan['link']}/plans/{$plan['id']}", ['yes' => true])->assertSessionHas('message.kind', 'done');
    $me()->post("/me/money/{$plan['link']}/plans/{$plan['id']}", ['yes' => false])->assertSessionHas('message.kind', 'stopped');
    $this->artisan('plans:remind')->assertSuccessful();
    $this->artisan('plans:remind')->assertSuccessful();
    ($this->in)(function (): void {
        $m = CentreMessage::query()->where('template', 'plan_day')->sole();
        expect(json_encode($m->values))->not->toContain('72')->toContain('17 September');
    });
    $this->travelTo(new DateTimeImmutable('2027-09-21 11:00', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('plans:remind')->assertSuccessful();
    $this->artisan('plans:remind')->assertSuccessful();
    expect(($this->in)(fn () => CentreMessage::query()->where('template', 'plan_missed')->count()))->toBe(1);
    $row = fn (): array => ($this->props)(($this->as)()->get('/centre/plans'))['page']['plans'][0];
    expect($row())->toMatchArray(['state' => 'broken', 'missed' => 1]);
    $bill = ($this->in)(fn (): string => PayPlan::query()->sole()->bills()->sole()->bill_id);
    ($this->as)()->post("/centre/bills/{$bill}/payments", ['way' => 'bank_transfer', 'amount' => '72.50', 'key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'done');
    expect($row())->toMatchArray(['state' => 'agreed', 'paid' => 7_250]);
    ($this->as)()->post("/centre/bills/{$bill}/payments", ['way' => 'bank_transfer', 'amount' => '72.50', 'key' => (string) str()->uuid()]);
    expect($row()['state'])->toBe('kept')->and(($this->props)($me()->get('/me/money'))['mine']['plans'])->toBe([]);
});

it('ends a plan with a reason, and shows one paper without what was done', function (): void {
    $patient = ($this->in)(fn (): string => Patient::query()->get()->firstOrFail(fn (Patient $p): bool => $p->first_name === 'Johan' && $p->last_name === 'Vermeulen')->id);
    ($this->as)()->post("/centre/plans/for/{$patient}", ['key' => (string) str()->uuid(), 'first' => '2027-09-20', 'times' => 3, 'paper' => true])->assertSessionHas('message.title', 'The plan counts now');
    $page = ($this->props)(($this->as)()->get("/centre/plans/statement/{$patient}"))['page'];
    expect($page['total'])->toBe(21_000)->and($page['plan']['days'])->toHaveCount(3)->and(json_encode($page))->not->toContain('Doctor visit');
    ($this->as)()->post("/centre/plans/statement/{$patient}")->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn () => json_encode(CentreMessage::query()->where('template', 'statement_ready')->sole()->values)))->not->toContain('210');
    $id = ($this->in)(fn (): string => PayPlan::query()->sole()->id);
    ($this->as)()->post("/centre/plans/{$id}/end", ['why' => ''])->assertSessionHasErrors('why');
    ($this->as)()->post("/centre/plans/{$id}/end", ['why' => 'Wants to pay all at once'])->assertSessionHas('message.kind', 'done');
    ($this->as)()->post("/centre/plans/{$id}/end", ['why' => 'Again'])->assertSessionHas('message.kind', 'stopped');
});

it('is not there before the update is on, and the bank works as before', function (): void {
    ($this->turn)(['match-payments']);
    ($this->as)()->get('/centre/matching')->assertNotFound();
    ($this->as)()->get('/centre/plans')->assertNotFound();
    ($this->bank)([['2027-09-14', 'RENTE', 100]])->assertSessionHas('message.kind', 'done');
    ($this->as)()->post('/centre/finance/bank', ['file' => ($this->csv)([['Wanneer', 'Hoeveel'], ['2027-09-14', '12.50']])])->assertSessionHas('message.kind', 'stopped');
    expect(($this->in)(fn () => BankMatch::query()->count()))->toBe(0);
    $this->artisan('plans:remind')->assertSuccessful();
});

it('makes the demo', function (): void {
    $this->artisan('demo:centre', ['phone' => '0821655090', 'name' => 'Demo', '--claims' => '0821655091', '--link' => true, '--answers' => true, '--money' => '0821655092', '--matching' => true])->assertSuccessful();
    $this->centre = Centre::query()->where('name', 'Demo')->sole();
    $page = ($this->props)(at($this, '0821655090', $this->centre)->get('/centre/matching'))['page'];
    expect($page['numbers']['rate'])->toBeGreaterThan(70)->and($page['remits'])->toHaveCount(9)->and($page['letGo'])->toHaveCount(1)->and($page['schemes'])->not->toBe([])->and(($this->adds)())->toBe(0);
    expect(($this->props)(at($this, '0821655090', $this->centre)->get('/centre/plans'))['page']['plans'])->toHaveCount(3);
});

it('knows the name of a medical aid by the word that is really its name', function (string $bank, string $name, bool $same): void {
    expect(Matcher::named(mb_strtolower($bank), $name))->toBe($same);
})->with([['ALPHA MEDICAL SCHEME 77', 'Beta Medical Scheme', false], ['BETA MED SCHEME', 'Beta Medical Scheme', true], ['DEMO SCHEME RED', 'Demo Scheme Blue', false], ['EFT T KHUMALO', 'Thandi Khumalo', true], ['MEDICAL AID', 'Medical Aid', false]]);
