<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Backup\Backup;
use App\Backup\RestoreTest;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Http\Middleware\CountForUpdates;
use App\Http\Middleware\EnterCentre;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\HqMessage;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Updates\TableChanges;
use App\Updates\Update;
use App\Updates\UpdateCounter;
use App\Updates\UpdateDesk;
use App\Updates\UpdateHealth;
use App\Updates\UpdateRules;
use App\Updates\Updates;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

const UPDATE_BOSS = '0820000001';
const FIRST_CLINIC = '0821000001';
const PAPER = '/centre/diary/paper';

beforeEach(function (): void {
    Storage::fake('local');
    $this->travelTo(new DateTimeImmutable('2027-02-02 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->boss = hqMember('hq-super-admin', UPDATE_BOSS);
    $this->artisan('demo:centre', ['phone' => FIRST_CLINIC, 'name' => 'Sunrise']);
    $this->centre = Centre::query()->sole();
    $this->others = array_map(fn (int $i): Centre => openCentre("Clinic {$i}", '08220000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)), range(1, 12));
    $this->fresh = function (): void {
        app()->forgetScopedInstances();
    };
    $this->hq = fn () => at($this, UPDATE_BOSS);
    $this->as = fn (string $phone = FIRST_CLINIC, ?Centre $c = null) => at($this, $phone, $c ?? $this->centre);
    $this->props = fn ($r): array => $r->assertOk()->viewData('page')['props'];
    $this->do = fn (string $step, array $data = []) => ($this->hq)()->post("/hq/updates/day-list/{$step}", $data);
    $this->start = fn (?array $centres = null) => ($this->do)('start', ['centres' => $centres ?? [$this->centre->id]]);
    $this->has = function (?Centre $c = null): bool {
        ($this->fresh)();

        return app(Updates::class)->has('day-list', ($c ?? $this->centre)->refresh());
    };
    // Pages that people opened, without opening them one by one.
    $this->used = function (bool $with, int $pages, int $errors = 0, int $slow = 0): void {
        DB::table('update_counts')->upsert([['update_key' => 'day-list', 'step' => Update::query()->sole()->step, 'hour' => now()->startOfHour(), 'with_it' => $with, 'pages' => $pages, 'errors' => $errors, 'slow' => $slow]], ['update_key', 'step', 'hour', 'with_it']);
    };
    $this->watch = function (): void {
        ($this->fresh)();
        $this->artisan('updates:watch')->assertSuccessful();
    };
    $this->rested = function (): void {
        $this->travel(25)->hours();
        ($this->used)(true, 400, 1);
    };
});

it('gives a new function to nobody, then to the first centres only', function (): void {
    ($this->as)()->get(PAPER)->assertNotFound();
    expect(($this->props)(($this->as)()->get('/centre'))['new'])->toBe([]);
    ($this->start)([])->assertSessionHasErrors('centres');
    ($this->start)()->assertSessionHas('message.kind', 'done');
    ($this->start)()->assertSessionHas('message.kind', 'stopped');
    $home = ($this->props)(($this->as)()->get('/centre'));
    expect($home['new'])->toBe(['day-list'])->and($home['news'][0])->toMatchArray(['key' => 'day-list', 'gone' => false, 'said' => null]);
    expect(array_filter(array_map($this->has, $this->others)))->toBe([]);
    $paper = ($this->props)(($this->as)()->get(PAPER));
    expect($paper['visits'])->not->toBeEmpty()->and($paper['visits'][0])->toHaveKeys(['time', 'patient', 'phone', 'person', 'service']);
    app(CentreContext::class)->run($this->centre->id, fn () => expect(Activity::query()->where('action', 'diary.paper')->count())->toBe(1));
});

it('goes on in waves, only after a day, enough use and good numbers', function (): void {
    ($this->start)();
    ($this->used)(true, 199);
    ($this->do)('next')->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'not enough to say'));
    ($this->used)(true, 200);
    ($this->do)('next')->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'rests a day'));
    $before = 1;

    foreach ([10, 50, 100] as $percent) {
        ($this->rested)();
        ($this->do)('next')->assertSessionHas('message.kind', 'done');
        $now = count(array_filter(array_map($this->has, [$this->centre, ...$this->others])));
        expect(Update::query()->sole()->percent)->toBe($percent)->and($now)->toBeGreaterThanOrEqual($before);
        $before = $now;
    }

    expect($before)->toBe(13);
    ($this->rested)();
    ($this->do)('next')->assertSessionHas('message.title', 'Finished');
    expect(($this->has)($this->others[3]))->toBeTrue()->and(($this->props)(($this->as)()->get('/centre'))['news'])->toBe([]);
});

it('asks the centre when it wants new things', function (): void {
    ($this->as)()->put('/centre/settings/news', ['pace' => 'never'])->assertSessionHasErrors('pace');
    ($this->as)()->put('/centre/settings/news', ['pace' => 'last'])->assertSessionHas('message.kind', 'done');
    expect($this->centre->refresh()->news_pace)->toBe('last');
    ($this->start)()->assertSessionHas('message.kind', 'stopped');
    $this->others[0]->update(['news_pace' => 'first']);
    $file = ($this->props)(($this->hq)()->get('/hq/updates/day-list'));
    expect($file['centres'][0])->toMatchArray(['name' => 'Clinic 1', 'asked' => true])->and(array_column($file['centres'], 'name'))->not->toContain('Sunrise');
    ($this->start)([$this->others[1]->id]);
    Update::query()->sole()->update(['percent' => 10]);
    expect(($this->has)($this->others[0]))->toBeTrue()->and(($this->has)())->toBeFalse();
    Update::query()->sole()->update(['percent' => 50]);
    expect(($this->has)())->toBeFalse();
    Update::query()->sole()->update(['percent' => 100]);
    expect(($this->has)())->toBeTrue();
});

it('goes back by itself when it makes errors, and tells HQ and the centre', function (): void {
    ($this->start)();
    ($this->used)(false, 1000, 5);
    ($this->used)(true, 60, 4);
    ($this->watch)();
    expect(($this->has)())->toBeTrue();
    ($this->used)(true, 60, 6);
    ($this->watch)();
    $row = Update::query()->sole();
    expect($row->state)->toBe('back')->and($row->why)->toBe('Errors on 10% of the pages, elsewhere on 0.5%')->and(($this->has)())->toBeFalse();
    ($this->as)()->get(PAPER)->assertNotFound();
    expect(HqMessage::query()->where('template', 'update_news')->count())->toBe(1);
    $news = ($this->props)(($this->as)()->get('/centre'))['news'];
    expect($news)->toHaveCount(1)->and($news[0])->toMatchArray(['gone' => true, 'where' => null]);
    // Who never had it reads nothing about it.
    expect(($this->props)(($this->as)('0822000001', $this->others[0])->withSession(['centre_is_new' => true])->get('/centre'))['news'])->toBe([]);
    // A second look does nothing twice, and a new start is judged by new numbers.
    ($this->watch)();
    expect(HqMessage::query()->where('template', 'update_news')->count())->toBe(1);
    ($this->start)()->assertSessionHas('message.kind', 'done');
    ($this->watch)();
    expect(($this->has)())->toBeTrue();
});

it('counts real pages and real errors, without the name of a patient', function (): void {
    Route::get('/centre/broken/{patient}', fn () => throw new RuntimeException('Broken'))->middleware(['web', 'auth', CountForUpdates::class, EnterCentre::class])->name('centre.broken');
    ($this->start)();
    ($this->as)()->get('/centre')->assertOk();
    ($this->as)('0822000001', $this->others[0])->withSession(['centre_is_new' => true])->get('/centre')->assertOk();

    foreach (range(1, 5) as $i) {
        ($this->as)()->get('/centre/broken/sipho-khumalo')->assertStatus(500);
    }

    // A person who may not do something is no error of the program.
    ($this->as)()->post('/centre/updates/day-list', ['good' => false])->assertSessionHasErrors('words');
    ($this->watch)();
    $counts = DB::table('update_counts')->orderBy('with_it')->get();
    expect($counts)->toHaveCount(2)->and($counts[0])->pages->toBe(1)->errors->toBe(0)->and($counts[1])->pages->toBe(7)->errors->toBe(5)
        ->and(DB::table('update_errors')->pluck('page')->unique()->all())->toBe(['centre.broken'])
        ->and(Update::query()->sole()->state)->toBe('back');
});

it('counts nothing twice when it moves the numbers', function (): void {
    ($this->start)();
    $counter = app(UpdateCounter::class);
    $counter->count($this->centre, 'centre.home', false, 5000);
    $counter->keep();
    $counter->count($this->centre, 'centre.home', false, 10);
    $counter->keep();
    $counter->keep();
    expect(DB::table('update_counts')->sole())->pages->toBe(2)->slow->toBe(1);
});

it('stops for a person when two centres say that something is wrong', function (): void {
    ($this->start)([$this->centre->id, $this->others[0]->id]);
    $this->travel(1)->minutes();
    ($this->as)()->post('/centre/updates/day-list', ['good' => true])->assertSessionHas('message.kind', 'done');
    ($this->as)()->post('/centre/updates/day-list', ['good' => false, 'words' => 'The phone numbers are missing'])->assertSessionHas('message.kind', 'done');
    app(CentreContext::class)->run($this->centre->id, fn () => app(Team::class)->invite(Phone::from('0823333333'), 'Thandi', ['nurse'], StaffMember::query()->firstOrFail()));
    // A second person of the same centre is not a second centre.
    ($this->as)('0823333333')->post('/centre/updates/day-list', ['good' => false, 'words' => 'I see the same'])->assertSessionHas('message.kind', 'done');
    ($this->watch)();
    expect(Update::query()->sole()->state)->toBe('running');
    ($this->as)('0822000001', $this->others[0])->withSession(['centre_is_new' => true])->post('/centre/updates/day-list', ['good' => false, 'words' => 'The time is wrong'])->assertSessionHas('message.kind', 'done');
    ($this->watch)();
    $row = Update::query()->sole();
    expect($row->state)->toBe('paused')->and($row->why)->toBe('2 centres say that something is wrong')->and(($this->has)())->toBeTrue();
    $file = ($this->props)(($this->hq)()->get('/hq/updates/day-list'));
    expect($file['voices'])->toHaveCount(3)->and(json_encode($file['voices']))->not->toContain('Thandi')->and($file['openUpdates'])->toBe(1);
    ($this->do)('next')->assertSessionHas('message.kind', 'stopped');
    ($this->do)('go-on')->assertSessionHasErrors('why');
    ($this->do)('go-on', ['why' => 'We called both, it was the printer'])->assertSessionHas('message.kind', 'done');
    $this->travel(1)->minutes();
    ($this->watch)();
    expect(Update::query()->sole()->state)->toBe('running');
    // A centre without it has no voice.
    ($this->as)('0822000002', $this->others[1])->withSession(['centre_is_new' => true])->post('/centre/updates/day-list', ['good' => true])->assertNotFound();
});

it('goes back at once when a person says so, also when it was finished', function (): void {
    ($this->start)();
    ($this->do)('pause', ['why' => 'We wait for the holidays'])->assertSessionHas('message.kind', 'done');
    expect(($this->has)())->toBeTrue();
    Update::query()->sole()->update(['state' => 'done', 'percent' => 100]);
    ($this->do)('back', ['why' => 'x'])->assertSessionHasErrors('why');
    ($this->do)('back', ['why' => 'The paper shows too much'])->assertSessionHas('message.title', 'Taken back');
    expect(($this->has)())->toBeFalse()->and(DB::table('update_events')->count())->toBe(3)->and(HqMessage::query()->where('template', 'update_news')->count())->toBe(0);
    ($this->do)('back', ['why' => 'Once more please'])->assertSessionHas('message.kind', 'stopped');
});

it('is only for the super admin of HQ', function (): void {
    foreach (['hq-support', 'hq-finance', 'hq-onboarding-and-training'] as $i => $role) {
        hqMember($role, "082000001{$i}");
        at($this, "082000001{$i}")->get('/hq/updates')->assertForbidden();
        at($this, "082000001{$i}")->post('/hq/updates/day-list/start', ['centres' => [$this->centre->id]])->assertForbidden();
    }

    ($this->hq)()->get('/hq/updates/nothing')->assertNotFound();
    expect(($this->props)(($this->hq)()->get('/hq/updates'))['updates'][0])->toMatchArray(['key' => 'day-list', 'state' => 'ready', 'has' => 0, 'of' => 13]);
});

it('asks about the law when an update changes care, and keeps the number of updates small', function (): void {
    $news = fn (string $key, bool $care): array => ['key' => $key, 'title' => $key, 'since' => '2027.1', 'care' => $care, 'where' => '/centre', 'for' => 'home', 'words' => 'x', 'back' => 'x'];
    $file = (string) tempnam(sys_get_temp_dir(), 'updates');
    $rules = json_decode((string) file_get_contents(base_path('../../packages/domain/updates.json')), true)['rules'];
    file_put_contents($file, json_encode(['rules' => $rules, 'updates' => [$news('a', true), $news('b', false), $news('c', false), $news('d', false)]]));
    app()->instance(UpdateRules::class, new UpdateRules($file));
    $desk = app(UpdateDesk::class);
    expect(fn () => $desk->start('a', [$this->centre->id], false, $this->boss))->toThrow(Refusal::class, 'SAHPRA');
    $desk->start('a', [$this->centre->id], true, $this->boss);
    $desk->start('b', [$this->centre->id], false, $this->boss);
    $desk->start('c', [$this->centre->id], false, $this->boss);
    expect(fn () => $desk->start('d', [$this->centre->id], false, $this->boss))->toThrow(Refusal::class, 'Not more than 3');
    unlink($file);
});

it('puts centres in another line for each update, about as many as it says', function (): void {
    $ids = array_map(fn (int $i): string => sprintf('00000000-0000-7000-8000-%012d', $i), range(1, 5000));
    $in = fn (string $key, int $percent): array => array_filter($ids, fn (string $id): bool => UpdateRules::place($key, $id) < $percent);
    expect(count($in('one', 10)))->toBeBetween(420, 580)->and(count($in('one', 50)))->toBeBetween(2350, 2650)
        ->and(array_diff($in('one', 10), $in('one', 50)))->toBe([])->and(count(array_intersect($in('one', 10), $in('two', 10))))->toBeLessThan(100);
});

it('reads the numbers', function (array $with, array $without, int $wrong, string $verdict): void {
    $of = fn (array $n): array => array_combine(['pages', 'errors', 'slow'], $n);
    expect(UpdateHealth::read(app(UpdateRules::class), $of($with), $of($without), $wrong, 0)->verdict)->toBe($verdict);
})->with([
    'not used' => [[0, 0, 0], [0, 0, 0], 0, 'wait'], 'four errors can be chance' => [[20, 4, 0], [900, 0, 0], 0, 'wait'], 'five are not' => [[20, 5, 0], [900, 0, 0], 0, 'bad'],
    'everybody has errors' => [[1000, 50, 0], [9000, 450, 0], 0, 'good'], 'twice as many' => [[1000, 60, 0], [9000, 270, 0], 0, 'bad'], 'slow' => [[300, 0, 60], [900, 0, 9], 0, 'ask'],
    'one centre complains' => [[300, 0, 0], [900, 0, 0], 1, 'good'], 'two complain' => [[10, 0, 0], [0, 0, 0], 2, 'ask'],
]);

it('sees changes of tables that the old program cannot live with', function (string $line, bool $fine): void {
    expect(TableChanges::problems("public function up(): void {\n{$line}\n}\npublic function down(): void { Schema::dropIfExists('x'); }") === [])->toBe($fine);
})->with([
    'new table' => ["Schema::create('x', function (Blueprint \$table): void {\n\$table->string('name');\n});", true],
    'column that may be empty' => ["Schema::table('x', fn (Blueprint \$table) => \$table->string('name')->nullable());", true],
    'column with a default' => ["Schema::table('x', fn (Blueprint \$table) => \$table->string('name')->default('a'));", true],
    'column that must be filled' => ["Schema::table('x', fn (Blueprint \$table) => \$table->string('name'));", false],
    'removed column' => ["Schema::table('x', fn (Blueprint \$table) => \$table->dropColumn('name'));", false],
    'renamed table' => ["Schema::rename('x', 'y');", false],
    'removed in words of the database' => ["DB::statement('alter table x drop constraint y');", false],
    'changed column' => ["Schema::table('x', fn (Blueprint \$table) => \$table->string('name', 400)->change());", false],
    'changed, and looked at' => ["// The program before this one still works: the column only gets longer\nSchema::table('x', fn (Blueprint \$table) => \$table->string('name', 400)->change());", true],
    'a right taken away' => ["DB::statement('revoke delete, truncate on x from bwm_app');", true],
    'a new table after an old one' => ["Schema::table('x', function (Blueprint \$table): void {\n\$table->string('a')->nullable();\n});\nSchema::create('y', function (Blueprint \$table): void {\n\$table->string('b');\n});", true],
]);

it('keeps this rule for the newest changes of the tables', function (): void {
    foreach (array_filter(glob(database_path('migrations/*.php')) ?: [], fn (string $f): bool => basename($f) >= '2027_02_04') as $file) {
        expect(TableChanges::problems((string) file_get_contents($file)))->toBe([], basename($file));
    }
});

it('says yes or no before and after a new version', function (): void {
    // Nothing gives a sign of life yet, and there is no backup.
    $this->artisan('release:check', ['step' => 'before', 'version' => '2027.2'])->assertExitCode(1);
    $this->artisan('release:check', ['step' => 'after', 'version' => '2027.2'])->assertExitCode(1);
    $this->artisan('release:check', ['step' => 'later'])->assertExitCode(2);
    $backup = Backup::create(['path' => 'x', 'state' => 'made', 'bytes' => 1, 'sha256' => 'x', 'seconds' => 1, 'tables' => [], 'files' => ['known' => 0, 'missing' => 0]]);
    RestoreTest::create(['backup_id' => $backup->id, 'ok' => true, 'seconds' => 1, 'checks' => []]);
    $this->artisan('updates:watch');
    $this->artisan('release:check', ['step' => 'before', 'version' => '2027.2'])->assertExitCode(0);
    $this->artisan('release:check', ['step' => 'after', 'version' => '2027.2'])->assertExitCode(0);
    $this->travel(6)->minutes();
    $this->artisan('release:check', ['step' => 'after', 'version' => '2027.2'])->expectsOutputToContain('Silent for 6 minutes')->assertExitCode(1);
    ($this->hq)()->post('/hq/updates/check')->assertSessionHas('message.kind', 'failed');
    Cache::put('beat:timer', now()->getTimestamp());
    Cache::put('beat:workers', now()->getTimestamp());
    ($this->hq)()->post('/hq/updates/check')->assertSessionHas('message.kind', 'done');
    $releases = ($this->props)(($this->hq)()->get('/hq/updates'))['releases'];
    expect($releases)->toHaveCount(7)->and($releases[0])->toMatchArray(['ok' => true, 'step' => 'after'])->and(array_column($releases[1]['checks'], 'ok'))->toContain(false);
});

it('tells the care app what is new', function (): void {
    ($this->start)();
    $t = Account::forPhone(Phone::from(FIRST_CLINIC))->createToken('phone');
    $t->accessToken->forceFill(['second_step_at' => now()])->save();
    app('auth')->forgetGuards();
    ($this->fresh)();
    $this->withToken($t->plainTextToken)->getJson("/api/v1/centres/{$this->centre->id}/home")->assertOk()->assertJsonPath('new', ['day-list'])->assertJsonPath('news.0.key', 'day-list');
});
