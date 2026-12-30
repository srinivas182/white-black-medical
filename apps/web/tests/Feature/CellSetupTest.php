<?php

declare(strict_types=1);

use App\CellSetup\CellDatabase;
use App\CellSetup\CellSetup;
use App\CellSetup\SetupFile;
use App\CellSetup\SetupRules;
use App\Hosting\CellCost;
use App\Hosting\CellSize;
use App\Watch\Cell;
use App\Watch\CellTalk;
use App\Watch\Eyes;
use App\Watch\NextPlace;
use App\Watch\WatchRules;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

const CSET_BOSS = '0820000001';
const CSET_MONEY = '0820000071';
const CSET_HELP = '0820000072';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-06 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->boss = hqMember();
    hqMember('hq-finance', CSET_MONEY);
    hqMember('hq-support', CSET_HELP);
    $this->heard = function (string $name, array $more = [], array $row = []): Cell {
        return Cell::query()->updateOrCreate(['name' => $name], ['title' => ucfirst($name), 'address' => "https://{$name}.example", 'secret' => str_repeat('ab', 32), 'said_at' => now(), 'seen_at' => now(), 'report' => [...app(CellTalk::class)->own(), 'used' => 10, 'room' => 1000, 'backup' => now()->subHour()->getTimestamp(), ...$more], ...$row]);
    };
    $this->look = function (string $kind): array {
        Cache::flush();

        return collect(app(Eyes::class)->look())->firstWhere('kind', $kind);
    };
    $this->limit = fn (string $cell, string $value, string $by = CSET_BOSS) => at($this, $by)->from('/hq/room')->post('/hq/room/limit', ['cell' => $cell, 'value' => $value, 'source' => 'Decided on 1 September']);
    $this->charge = fn (string $cell, string $value, array $more = [], string $by = CSET_MONEY) => at($this, $by)->from('/hq/room')->post('/hq/room/charges', ['cell' => $cell, 'value' => $value, 'month' => '2027-09', 'source' => 'Bill 17 of 3 September', 'key' => (string) str()->uuid(), ...$more]);
    $this->row = fn (string $cell): array => collect(at($this, CSET_BOSS)->get('/hq/room')->viewData('page')['props']['costs']['rows'])->firstWhere('cell', $cell);
});

describe('the file with the keys', function (): void {
    beforeEach(function (): void {
        $this->path = tempnam(sys_get_temp_dir(), 'cell');
    });
    afterEach(fn () => @unlink($this->path));

    it('fills what is empty, keeps what is there, and is only for its owner', function (): void {
        file_put_contents($this->path, "# ours\nAPP_KEY=old\nDB_PASSWORD=\n");
        $file = new SetupFile($this->path);
        expect($file->fill(['APP_KEY' => 'new', 'DB_PASSWORD' => 'word1234', 'REDIS_PREFIX' => 'za-2-']))->toBe(2);
        expect(file_get_contents($this->path))->toBe("# ours\nAPP_KEY=old\nDB_PASSWORD=\"word1234\"\nREDIS_PREFIX=\"za-2-\"\n")->and(fileperms($this->path) & 0o777)->toBe(0o600);
        expect((new SetupFile($this->path))->fill(['APP_KEY' => 'x', 'DB_PASSWORD' => 'y']))->toBe(0);
        expect(fn () => $file->fill(['TITLE' => "two\nAPP_DEBUG=true"]))->toThrow(RuntimeException::class);
    });

    it('takes keys and passwords out of every message', function (): void {
        $file = new SetupFile($this->path);
        $file->fill(['DB_PASSWORD' => 'word1234', 'DB_HOST' => 'server-one']);
        expect($file->hide('server-one said no to word1234'))->toBe('server-one said no to (hidden)');
    });
});

it('gives the database a lock that opens with the password, and not the password', function (): void {
    $lock = CellDatabase::lock('word1234');
    expect($lock)->toStartWith('SCRAM-SHA-256$4096:')->not->toContain('word1234')->and(CellDatabase::lock('word1234'))->not->toBe($lock);
    [, $rest] = explode(':', $lock, 2);
    [$salt, $stored] = explode('$', $rest);
    $key = hash_pbkdf2('sha256', 'word1234', base64_decode($salt), 4096, 32, true);
    expect(explode(':', $stored)[0])->toBe(base64_encode(hash('sha256', hash_hmac('sha256', 'Client Key', $key, true), true)));
});

it('stops when the keys of the safe are missing, and never makes them up', function (): void {
    $path = sys_get_temp_dir().'/cell-'.bin2hex(random_bytes(4));
    touch($path);
    $file = new SetupFile($path);
    $ask = ['cell' => 'za-9', 'country' => 'ZA', 'place' => 'A town', 'title' => '', 'address' => 'https://za9.example', 'phone' => '', 'person' => '', 'other' => '', 'secret' => '', 'admin' => '', 'adminPassword' => '', 'test' => false];
    $rows = array_column(app(CellSetup::class)->run($ask, $file), null, 'key');
    expect([$rows['machine']['state'], $rows['keys']['state'], $rows['database']['state'], $rows['look']['state']])->toBe(['done', 'stopped', 'waits', 'waits'])->and($rows['keys']['words'])->toContain('PHONE_INDEX_KEY and BACKUP_PUBLIC_KEY')->and(file_get_contents($path))->toBe('');
    // A server that belongs to another cell is left alone.
    $file->fill(['PHONE_INDEX_KEY' => 'one', 'BACKUP_PUBLIC_KEY' => 'two', 'PLATFORM_CELL' => 'za-1']);
    expect(array_column(app(CellSetup::class)->run($ask, $file), null, 'key')['keys']['words'])->toBe('This server belongs to za-1 already.');
    unlink($path);
});

it('sets up a whole cell twice in a database that is thrown away', function (): void {
    $before = DB::table('hq_members')->count();
    $this->travelBack();
    $rows = [];
    expect(app(CellSetup::class)->try(function (array $r) use (&$rows): void {
        $rows[$r['key']] = $r;
    }))->toBeTrue(json_encode($rows) ?: '');
    expect(array_keys($rows))->toBe([...array_keys(array_filter(app(SetupRules::class)->steps, fn (array $s): bool => $s['who'] === 'program')), 'again'])->and($rows['look']['words'])->toContain('No centre, no patient')->and($rows['backup']['words'])->toContain('put back');
    $run = DB::table('cell_setup_runs')->sole();
    expect([$run->try, $run->ok])->toBe([true, true])->and($run->steps)->not->toContain(config('database.connections.pgsql.password'));
    // Nothing is left of it, and nothing came in here.
    expect(DB::table('hq_members')->count())->toBe($before)->and(Cell::query()->count())->toBe(0)->and(glob(storage_path('framework/try-*')))->toBe([])->and(DB::select("select 1 from pg_database where datname = 'bwm_try_".substr($run->cell, 4)."'"))->toBe([]);
});

it('is never tried on the live system', function (): void {
    app()->detectEnvironment(fn () => 'production');
    expect(fn () => app(CellSetup::class)->try())->toThrow(RuntimeException::class, 'never on the live one');
});

it('says what it is, without a name or a key', function (): void {
    openCentre('Sunrise', '0821234567');
    expect(Artisan::call('cell:facts'))->toBe(0);
    expect(Artisan::output())->toContain('"cell":"za-1"')->not->toContain('Sunrise')->not->toContain((string) config('app.key'))->not->toContain((string) config('platform.phone_index_key').'"');
});

it('adds another cell only with a secret from the surroundings', function (): void {
    expect(Artisan::call('cells:add', ['name' => 'za-2', 'title' => 'Two', 'address' => 'https://za2.example']))->toBe(1);
    putenv('CELL_SECRET='.str_repeat('ab', 32));
    expect(Artisan::call('cells:add', ['name' => 'za-2', 'title' => 'Two', 'address' => 'https://za2.example']))->toBe(0)->and(Artisan::call('cells:add', ['name' => 'za-2', 'title' => 'Two', 'address' => 'https://za2.example']))->toBe(1);
    putenv('CELL_SECRET');
    expect(Cell::query()->sole()->secret)->toBe(str_repeat('ab', 32));
});

describe('the steps on the page', function (): void {
    it('is for a super admin, and needs words', function (): void {
        ($this->heard)('za-3');
        $mark = fn (array $what, string $by = CSET_BOSS) => at($this, $by)->from('/hq/cells/za-3/setup')->post('/hq/cells/za-3/setup', ['step' => 'servers', 'done' => true, 'why' => 'Running since Monday', ...$what]);
        at($this, CSET_HELP)->get('/hq/cells/za-3/setup')->assertForbidden();
        $mark([], CSET_MONEY)->assertForbidden();
        at($this, CSET_BOSS)->get('/hq/cells/za-7/setup')->assertNotFound();
        $mark(['why' => 'ok'])->assertSessionHasErrors('why');
        // What the program does nobody ticks by hand.
        $mark(['step' => 'backup'])->assertNotFound();
        $mark(['done' => false])->assertSessionHas('message.kind', 'stopped');
        $mark([])->assertSessionHas('message.kind', 'done');
        $mark([])->assertSessionHas('message.kind', 'stopped');
        at($this, CSET_BOSS)->get('/hq/cells/za-3/setup')->assertInertia(fn (AssertableInertia $p) => $p->component('hq/CellSetup')->where('page.steps.0.state', 'done')->where('page.steps.0.words', 'Running since Monday')->where('page.command', fn (string $c): bool => str_contains($c, 'cell:setup za-3') && ! str_contains($c, str_repeat('ab', 32))));
        $mark(['done' => false, 'why' => 'One server is missing'])->assertSessionHas('message.kind', 'done');
        expect(DB::table('cell_marks')->count())->toBe(2)->and(fn () => DB::transaction(fn () => DB::table('cell_marks')->update(['done' => true])))->toThrow(QueryException::class);
    });

    it('lets nobody say yes at the end before all the rest is done', function (): void {
        ($this->heard)('za-3');
        $mark = fn (string $step) => at($this, CSET_BOSS)->from('/hq/cells/za-3/setup')->post('/hq/cells/za-3/setup', ['step' => $step, 'done' => true, 'why' => 'Done on Monday']);
        $mark('yes')->assertSessionHas('message.kind', 'stopped');
        array_map($mark, ['servers', 'address', 'safe', 'restore', 'outside']);
        $mark('yes')->assertSessionHas('message.kind', 'stopped');
        ($this->heard)('za-3', ['setup' => true]);
        $mark('yes')->assertSessionHas('message.kind', 'done');
    });

    it('shows of the own cell what the last run did', function (): void {
        DB::table('cell_setup_runs')->insert(['cell' => 'za-1', 'try' => false, 'ok' => false, 'version' => '1', 'seconds' => 3, 'steps' => json_encode([['key' => 'machine', 'state' => 'done', 'words' => 'PHP'], ['key' => 'keys', 'state' => 'stopped', 'words' => 'From the safe'], ['key' => 'tables', 'state' => 'waits', 'words' => '']]), 'created_at' => now()]);
        $steps = collect(at($this, CSET_BOSS)->get('/hq/cells/za-1/setup')->viewData('page')['props']['page']['steps'])->pluck('state', 'key');
        expect([$steps['machine'], $steps['keys'], $steps['tables'], $steps['look']])->toBe(['done', 'stopped', 'open', 'open'])->and(CellTalk::slow()['setup'])->toBeFalse();
    });
});

describe('where the next centre goes', function (): void {
    it('stays here while there is room, and says why not elsewhere', function (): void {
        ($this->heard)('za-test', ['test' => true]);
        ($this->heard)('za-2', ['country' => 'KE']);
        ($this->heard)('za-3', ['backup' => now()->subDays(3)->getTimestamp()]);
        ($this->heard)('za-4', ['print' => 'other']);
        ($this->heard)('za-5', ['used' => 1000]);
        ($this->heard)('za-6', row: ['said_at' => now()->subHour(), 'seen_at' => now()->subHour()]);
        ($this->heard)('za-7', row: ['report' => null]);
        $place = app(NextPlace::class)->find();
        expect($place['cell'])->toBe('za-1')->and($place['own'])->toBeTrue()->and(array_column($place['not'], 'why', 'title'))->toBe(['Za-2' => 'Another country', 'Za-3' => 'No fresh backup', 'Za-4' => 'People cannot be found there', 'Za-5' => 'It is full', 'Za-6' => 'It is silent', 'Za-7' => 'Never heard yet', 'Za-test' => 'Only for made-up centres']);
    });

    it('asks a person for a yes when another cell is better', function (): void {
        config(['platform.cell_room' => 5]);
        array_map(fn (int $n) => openCentre("Centre {$n}", "082123456{$n}"), range(1, 4));
        ($this->heard)('za-2', ['used' => 400]);
        ($this->heard)('za-3', ['used' => 12]);
        $place = app(NextPlace::class)->find();
        expect([$place['cell'], $place['own'], $place['address']])->toBe(['za-3', false, 'https://za-3.example']);
        $open = fn (array $more = []) => at($this, CSET_BOSS)->from('/hq/centres')->post('/hq/centres', ['name' => 'Sunset', 'package' => 'centre', 'owner_name' => 'Thandi', 'owner_phone' => '0821234599', ...$more]);
        $open()->assertSessionHasErrors(['here' => 'Za-3 is the better place. Say yes below if it still has to come here.']);
        $open(['here' => true])->assertSessionHasNoErrors()->assertSessionHas('message.kind', 'done');
        // Now it is full. A yes does not help any more.
        $open(['here' => true, 'name' => 'Sunday'])->assertSessionHas('message.kind', 'stopped');
        expect(DB::table('centres')->count())->toBe(5);
    });

    it('hears cells with the program before this one', function (): void {
        $old = array_diff_key(app(CellTalk::class)->own(), array_flip(['backup', 'weeks', 'setup']));
        Cell::create(['name' => 'za-2', 'title' => 'Two', 'address' => 'https://za2.example', 'secret' => str_repeat('ab', 32), 'report' => $old, 'said_at' => now(), 'seen_at' => now()]);
        $line = collect(at($this, CSET_BOSS)->get('/hq/cells')->assertOk()->viewData('page')['props']['cells'])->firstWhere('name', 'za-2');
        expect([$line['backup'], $line['backupFresh'], $line['weeks'], $line['setup']])->toBe([null, null, null, null]);
    });
});

describe('what a month may cost', function (): void {
    it('lets a super admin set the limit, and finance type in bills', function (): void {
        ($this->limit)('', '1000', CSET_MONEY)->assertForbidden();
        ($this->charge)('', '10', by: CSET_HELP)->assertForbidden();
        ($this->limit)('', 'much')->assertSessionHasErrors('value');
        ($this->limit)('za-9', '10')->assertSessionHas('message.kind', 'stopped');
        ($this->limit)('', '')->assertSessionHas('message.kind', 'stopped');
        ($this->limit)('', '1000')->assertSessionHas('message.kind', 'done');
        ($this->charge)('za-1', '10', ['month' => '2027-10'])->assertSessionHasErrors('month');
        ($this->charge)('za-1', '10', ['month' => '2026-09'])->assertSessionHasErrors('month');
        $key = (string) str()->uuid();
        ($this->charge)('za-1', '799', ['key' => $key])->assertSessionHas('message.kind', 'done');
        // Tapped twice.
        ($this->charge)('za-1', '799', ['key' => $key]);
        expect(DB::table('cost_charges')->count())->toBe(1)->and(($this->row)(''))->toMatchArray(['charged' => 79_900, 'share' => 79, 'state' => 'good']);
        ($this->limit)('', '')->assertSessionHas('message.kind', 'done');
        expect(($this->row)('')['state'])->toBe('none')->and(DB::table('cost_limits')->count())->toBe(2);
    });

    it('wakes nobody at 79 percent, and says it at 80, without an amount', function (): void {
        ($this->limit)('za-1', '1000');
        ($this->charge)('za-1', '799');
        expect(($this->look)('cost')['ok'])->toBeTrue();
        ($this->charge)('za-1', '1');
        expect(($this->look)('cost'))->toMatchArray(['ok' => false, 'words' => 'za-1: 80 percent of this month']);
        expect(app(WatchRules::class)->kinds['cost']['level'])->toBe('day');
        // Nothing is switched off, and a centre can still come in.
        expect(openCentre('Sunrise', '0821234567')->exists)->toBeTrue();
    });

    it('looks at the month before too, because bills come late', function (): void {
        ($this->limit)('za-1', '100');
        ($this->charge)('za-1', '100', ['month' => '2027-08']);
        expect(($this->look)('cost')['ok'])->toBeTrue();
        ($this->charge)('', '1', ['month' => '2027-08']);
        ($this->charge)('za-1', '0.01', ['month' => '2027-08']);
        expect(($this->look)('cost')['words'])->toBe('za-1: last month was over it')->and(($this->row)('za-1')['state'])->toBe('over');
        $this->travelTo(new DateTimeImmutable('2027-10-01 09:00', new DateTimeZone('Africa/Johannesburg')));
        expect(($this->look)('cost')['ok'])->toBeTrue();
    });

    it('warns when the month as counted goes over it', function (): void {
        CellSize::query()->create(['day' => '2027-09-06', 'centres' => 10, 'database_bytes' => 10 * CellCost::GB, 'file_bytes' => 0, 'messages' => 0, 'packages' => ['centre' => ['centres' => 10, 'patients' => 100, 'messages' => 0]], 'tables' => []]);
        at($this, CSET_BOSS)->post('/hq/room', ['key' => 'servers', 'value' => '1000.01', 'source' => 'Offer 3']);
        ($this->limit)('za-1', '1000');
        expect(($this->look)('cost')['words'])->toBe('za-1: as we count, this month goes over it')->and(($this->row)('za-1'))->toMatchArray(['counted' => 100_001, 'complete' => false, 'state' => 'near']);
        ($this->limit)('za-1', '1000.01');
        expect(($this->look)('cost')['ok'])->toBeTrue();
    });

    it('takes a wrong bill back with a line of its own', function (): void {
        ($this->charge)('za-1', '500');
        $id = DB::table('cost_charges')->value('id');
        $back = fn (int $id, string $by = CSET_MONEY) => at($this, $by)->from('/hq/room')->post("/hq/room/charges/{$id}/back", ['why' => 'It was the bill of August']);
        $back($id, CSET_HELP)->assertForbidden();
        $back($id)->assertSessionHas('message.kind', 'done');
        $back($id)->assertSessionHas('message.kind', 'stopped');
        $back(DB::table('cost_charges')->max('id'))->assertNotFound();
        expect(($this->row)('za-1')['charged'])->toBe(0)->and(DB::table('cost_charges')->count())->toBe(2);
        expect(fn () => DB::transaction(fn () => DB::table('cost_charges')->delete()))->toThrow(QueryException::class);
    });
});

it('tells the person on call weeks before the cell is full', function (): void {
    config(['platform.cell_room' => 40]);
    // Twelve in twelve weeks is one a week: 28 weeks left.
    array_map(fn (int $n) => openCentre("Centre {$n}", '08212345'.str_pad((string) $n, 2, '0', STR_PAD_LEFT)), range(1, 12));
    expect(($this->look)('room'))->toMatchArray(['ok' => true, 'words' => '12 of 40 centres']);
    config(['platform.cell_room' => 24]);
    expect(($this->look)('room'))->toMatchArray(['ok' => false, 'words' => '12 of 24 centres, full in about 12 weeks']);
    config(['platform.cell_room' => 25]);
    expect(($this->look)('room')['ok'])->toBeTrue();
});

it('has a demo with three other cells, limits and bills', function (): void {
    Artisan::call('demo:watch', ['phone' => CSET_BOSS, 'second' => CSET_HELP]);
    Artisan::call('demo:watch', ['phone' => CSET_BOSS, 'second' => CSET_HELP]);
    $page = at($this, CSET_BOSS)->get('/hq/room')->assertOk()->viewData('page')['props']['costs'];
    expect(collect($page['rows'])->pluck('state', 'cell')->all())->toBe(['' => 'good', 'za-1' => 'good', 'za-2' => 'near', 'za-3' => 'good', 'za-m' => 'none', 'za-test' => 'none'])->and(DB::table('cost_limits')->count())->toBe(4);
    at($this, CSET_BOSS)->get('/hq/cells/za-3/setup')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('page.steps.0.state', 'done')->where('page.try.ok', true));
});
