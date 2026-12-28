<?php

declare(strict_types=1);

use App\Centres\StaffMember;
use App\Connections\CentreConnection;
use App\Hosting\CellCost;
use App\Hosting\CellSize;
use App\Hosting\JobTimes;
use App\Messages\CentreMessage;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

const RM_BOSS = '0820000001';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-06 09:00', new DateTimeZone('Africa/Johannesburg')));
    Storage::fake(config()->string('platform.papers_disk'));
    $this->boss = hqMember();
    hqMember('hq-finance', '0820000077');
    hqMember('hq-support', '0820000078');
    $this->set = fn (string $key, string $value, string $source = 'Offer of 3 September') => at($this, RM_BOSS)->post('/hq/room', ['key' => $key, 'value' => $value, 'source' => $source]);
    $this->page = fn (Closure $see) => at($this, RM_BOSS)->get('/hq/room')->assertInertia(fn (AssertableInertia $p) => $see($p->component('hq/Room')));
    $this->limit = fn (string $key): array => collect(at($this, RM_BOSS)->get('/hq/room')->viewData('page')['props']['page']['limits'])->firstWhere('key', $key);
    $this->size = fn (array $packages, int $gb = 10, int $messages = 0): CellSize => CellSize::query()->updateOrCreate(['day' => '2027-09-06'], ['centres' => array_sum(array_column($packages, 'centres')), 'database_bytes' => $gb * CellCost::GB, 'file_bytes' => 0, 'messages' => $messages, 'packages' => $packages, 'tables' => []]);
});

it('shares what is there anyway evenly, space by patients, and messages by who sent them', function (): void {
    $c = new CellCost(['servers' => 60_000, 'database' => 40_000, 'workers' => null, 'memory' => 0, 'other' => null, 'db_gb' => 500, 'file_gb' => 100, 'messages' => 2_000],
        ['solo-gp' => ['centres' => 8, 'patients' => 800, 'messages' => 100], 'hospital' => ['centres' => 2, 'patients' => 3_200, 'messages' => 700]], 20 * CellCost::GB, 40 * CellCost::GB, 1_000);
    expect($c->month())->toEqual(['fixed' => 100_000.0, 'database' => 10_000.0, 'files' => 4_000.0, 'messages' => 20_000.0, 'total' => 134_000.0]);
    // 10 000 of the machines, 400 of the 200 messages of HQ, a fifth of the space for 8, and an eighth of the other messages for 8.
    expect(array_map(fn (array $l): int => (int) round($l['cost']), $c->byPackage()))->toBe([10_000 + 400 + 350 + 250, 10_000 + 400 + 5_600 + 7_000]);
    // Nothing gets lost on the way.
    expect((int) round(array_sum(array_map(fn (array $l): float => $l['cost'] * $l['centres'], $c->byPackage()))))->toBe(134_000);
    expect([$c->use(), $c->perCentre(10), $c->perCentre(100)])->toEqual([3_400.0, 13_400.0, 4_400.0]);
    expect([$c->breakEven(13_400), $c->breakEven(3_400), $c->breakEven(1_000_000)])->toBe([10, null, 1]);
});

it('measures only sums, and no messages that a centre pays itself', function (): void {
    [$a, $b] = [openCentre('Sunrise', '0821666001', 'solo-gp'), openCentre('Sunset', '0821666002', 'solo-gp')];

    foreach ([$a, $b] as $i => $centre) {
        app()->forgetScopedInstances();
        app(CentreContext::class)->run($centre->id, function () use ($i): void {
            app(PatientBook::class)->register(new PatientDetails('Sipho', 'Khumalo', '1980-01-0'.($i + 1), 'male', 'none', null, null, 'cash', null), [], 40, StaffMember::query()->firstOrFail());

            foreach ([['sent', 'sms'], ['sent', 'email'], ['failed', 'sms']] as [$state, $way]) {
                CentreMessage::create(['template' => 'visit_reminder', 'phone' => '+27821234567', 'values' => [], 'ways' => [$way], 'way' => $way, 'state' => $state]);
            }

            $i === 1 && CentreConnection::create(['kind' => 'sms', 'service' => 'test', 'keys' => ['word' => 'x'], 'active' => true]);
        });
    }

    $before = DB::table('hq_messages')->where('state', 'sent')->whereIn('way', ['sms', 'whatsapp'])->count();
    Storage::disk(config()->string('platform.papers_disk'))->put('a/b.bin', str_repeat('x', 1_000));
    app()->forgetScopedInstances();
    $this->artisan('cell:measure')->assertSuccessful();
    $this->artisan('cell:measure')->assertSuccessful();
    $s = CellSize::query()->sole();
    expect($s->packages)->toEqual(['solo-gp' => ['centres' => 2, 'patients' => 2, 'messages' => 1]])->and([$s->centres, $s->file_bytes, $s->messages])->toBe([2, 1_000, 1 + $before])->and($s->database_bytes)->toBeGreaterThan(1_000_000)->and($s->tables)->toHaveCount(10);
    expect((string) json_encode(DB::table('cell_sizes')->get()))->not->toContain('Sun')->not->toContain($a->id);
});

it('says plainly which prices are missing, and keeps each old one', function (): void {
    ($this->size)(['solo-gp' => ['centres' => 10, 'patients' => 100, 'messages' => 0]]);
    ($this->set)('servers', '1 000.50')->assertSessionHas('message.kind', 'done');
    ($this->set)('workers', '0')->assertSessionHas('message.kind', 'done');
    ($this->page)(fn (AssertableInertia $p) => $p->where('page.cost.month.fixed', 100_050)->where('page.cost.perCentre', 10_005)->has('page.cost.missing', 6)->where('page.cost.income', null)->where('page.numbers.0.source', 'Offer of 3 September'));
    ($this->set)('servers', '900')->assertSessionHas('message.kind', 'done');
    ($this->set)('servers', '')->assertSessionHas('message.kind', 'done');
    ($this->set)('servers', '')->assertSessionHas('message.kind', 'stopped');
    ($this->page)(fn (AssertableInertia $p) => $p->where('page.cost.month.fixed', 0)->where('page.numbers.0.value', null));
    expect(DB::table('hosting_numbers')->where('key', 'servers')->pluck('value')->all())->toBe([100_050, 90_000, null]);
    ($this->set)('pages', '12.5')->assertSessionHasErrors('value');
    ($this->set)('pages', '20', '')->assertSessionHasErrors('source');
    ($this->set)('nothing', '20')->assertSessionHasErrors('key');
    expect(fn () => DB::transaction(fn () => DB::table('hosting_numbers')->update(['value' => 1])))->toThrow(QueryException::class);
});

it('takes the lowest limit, and says nothing from a handful of centres', function (): void {
    config(['platform.cell_room' => 100]);
    array_map(fn (int $i) => openCentre("Centre {$i}", '08216670'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'solo-gp'), range(1, 4));
    ($this->size)(['solo-gp' => ['centres' => 4, 'patients' => 100, 'messages' => 0]], 10);
    ($this->set)('disk_gb', '20');
    expect(($this->limit)('disk'))->toMatchArray(['share' => 50, 'fits' => null])->and(($this->limit)('pages')['share'])->toBeNull();
    openCentre('Centre 5', '0821667005', 'solo-gp');
    // Measured last night, with 4. The new one is not in it.
    expect(($this->limit)('disk')['fits'])->toBeNull();
    ($this->size)(['solo-gp' => ['centres' => 5, 'patients' => 100, 'messages' => 0]], 10);
    // 10 GB with 5 centres. 80 percent of 20 GB are 16 GB, so 8 centres.
    expect(($this->limit)('disk'))->toMatchArray(['share' => 50, 'fits' => 8]);
    ($this->page)(fn (AssertableInertia $p) => $p->where('page.fits', 8)->where('page.used', 5)->where('page.weeksLeft', 7));
    // 600 pages in the busiest minute are 10 a second.
    DB::table('watch_minutes')->insert(['minute' => now()->subDay(), 'pages' => 600]);
    ($this->set)('pages', '10');
    expect(($this->limit)('pages'))->toMatchArray(['share' => 100, 'fits' => 4]);
    ($this->page)(fn (AssertableInertia $p) => $p->where('page.fits', 4)->where('page.weeksLeft', 0));
});

it('writes down how long each regular work takes', function (): void {
    $tasks = collect(app(Schedule::class)->events());
    $claims = $tasks->first(fn ($e): bool => str_ends_with((string) $e->command, 'claims:carry'));
    $claims->exitCode = 0;
    event(new ScheduledTaskFinished($claims, 12.5));
    $claims->exitCode = 1;
    event(new ScheduledTaskFinished($claims, 90.0));
    $row = app(JobTimes::class)->rows()[0];
    // 90 of 300 seconds.
    expect($row)->toBe(['job' => 'claims:carry', 'every' => 5, 'longest' => 90_000, 'usual' => 51_250, 'runs' => 2, 'failed' => 1, 'share' => 30]);
    expect(($this->limit)('jobs'))->toMatchArray(['now' => 90, 'most' => 150, 'share' => 60, 'about' => 'Seconds, claims:carry']);
    // Every work of our timer has a name and a rhythm that we can read.
    expect($tasks->map(fn ($e): string => JobTimes::name((string) $e->command))->all())->not->toContain('')->and($tasks->map(fn ($e): int => JobTimes::every($e->expression))->unique()->sort()->values()->all())->toBe([0, 1, 5, 15, 60]);
});

it('is for a super admin and finance only, and shows no single centre', function (): void {
    ($this->size)(['solo-gp' => ['centres' => 6, 'patients' => 600, 'messages' => 0], 'hospital' => ['centres' => 1, 'patients' => 9_000, 'messages' => 0]]);
    at($this, '0820000077')->get('/hq/room')->assertInertia(fn (AssertableInertia $p) => $p->where('page.sets', false)->where('page.cost.packages', fn ($all): bool => collect($all)->every(fn (array $x): bool => $x['centres'] === 6 ? $x['patients'] === 100 : $x['patients'] === null && $x['cost'] === null)));
    at($this, '0820000077')->post('/hq/room', ['key' => 'servers', 'value' => '1', 'source' => 'An offer'])->assertForbidden();
    at($this, '0820000078')->get('/hq/room')->assertForbidden();
});

it('finds every centre by its name, not only the newest 50', function (): void {
    openCentre('Blue 100% Care', '0821668001');
    openCentre('Green Care', '0821668002');
    at($this, RM_BOSS)->get('/hq?find=blue')->assertInertia(fn (AssertableInertia $p) => $p->has('centres', 1)->where('centres.0.name', 'Blue 100% Care')->where('find', 'blue'));
    at($this, RM_BOSS)->get('/hq?find=%25')->assertInertia(fn (AssertableInertia $p) => $p->has('centres', 1));
    at($this, RM_BOSS)->get('/hq')->assertInertia(fn (AssertableInertia $p) => $p->has('centres', 2));
});
