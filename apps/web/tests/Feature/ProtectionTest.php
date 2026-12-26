<?php

declare(strict_types=1);

use App\Access\HqAbility;
use App\Backup\Backup;
use App\Backup\RestoreTest;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Messages\HqMessage;
use App\Privacy\Gone;
use App\Protection\Breach;
use App\Protection\Drill;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

const GUARD = '0820000009';

beforeEach(function (): void {
    Storage::fake('local');
    $this->travelTo(new DateTimeImmutable('2027-04-05 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->turn = function (string $state): void {
        Update::query()->updateOrCreate(['key' => 'protection'], ['state' => $state, 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        app()->forgetScopedInstances();
    };
    ($this->turn)('done');
    $this->chief = hqMember();
    $this->guard = hqMember('hq-compliance-and-privacy', GUARD);
    $this->go = fn (string $phone = GUARD) => at($this, $phone);
    $this->page = fn (): array => ($this->go)()->get('/hq/protection')->assertOk()->viewData('page')['props'];
    $this->breach = fn (array $change = []): array => ['title' => 'A laptop is gone', 'words' => 'A laptop of support was stolen from a car.', 'whose' => 'own', 'day' => '2027-04-05', 'time' => '08:00', 'key' => (string) Str::uuid(), ...$change];
});

it('leads through a breach, with the time that is left', function (): void {
    ($this->go)()->post('/hq/protection', $data = ($this->breach)())->assertSessionHas('message.kind', 'done');
    // Pressed twice on a slow phone: one line.
    ($this->go)()->post('/hq/protection', $data);
    $breach = ($this->page)()['breaches'][0];
    expect(Breach::query()->count())->toBe(1)->and($breach)->toMatchArray(['title' => 'A laptop is gone', 'found' => '5 Apr 2027, 08:00', 'open' => 5, 'late' => 1])
        ->and(array_column($breach['steps'], 'key'))->toBe(['stop', 'who', 'regulator', 'people', 'better'])
        ->and($breach['steps'][2]['due'])->toBe('8 Apr 2027, 08:00');
    $do = fn (string $step, array $more = []) => ($this->go)()->post("/hq/protection/{$breach['id']}/{$step}", ['words' => 'All sessions ended.', 'skipped' => false, ...$more]);
    $do('stop')->assertSessionHas('message.kind', 'done');
    $do('stop')->assertSessionHas('message.kind', 'stopped');
    $do('who', ['words' => ''])->assertSessionHasErrors(['words' => 'Say what was done.']);
    $do('who', ['words' => '', 'skipped' => true])->assertSessionHasErrors(['words' => 'Say why it is not needed.']);
    // Only for data of centres.
    $do('centres')->assertNotFound();
    $do('nothing')->assertNotFound();
    expect(($this->page)()['breaches'][0])->toMatchArray(['open' => 4, 'late' => 0])->and(($this->page)()['openProtect'])->toBe(4 + 5);

    foreach (['who', 'regulator', 'better'] as $step) {
        $do($step);
    }

    $do('people', ['words' => 'The disk was locked, nobody could read it. Our lawyer agrees.', 'skipped' => true]);
    expect(($this->page)()['breaches'][0]['open'])->toBe(0)->and(DB::table('hq_activities')->where('action', 'breach.skipped')->count())->toBe(1)
        // Locked in the database.
        ->and((string) DB::table('hq_breaches')->value('words'))->not->toContain('laptop')->and((string) DB::table('hq_breach_steps')->value('words'))->not->toContain('sessions');
});

it('tells centres first when it is their data, and does everything when it is not known', function (): void {
    ($this->go)()->post('/hq/protection', ($this->breach)(['whose' => 'centres']));
    ($this->go)()->post('/hq/protection', ($this->breach)(['whose' => 'both']));
    $breaches = ($this->page)()['breaches'];
    expect(array_column($breaches[1]['steps'], 'key'))->toBe(['stop', 'who', 'centres', 'better'])->and($breaches[1]['steps'][2]['link'])->toBe('/hq/safety')->and($breaches[0]['steps'])->toHaveCount(6);
});

it('refuses a time that cannot be', function (): void {
    foreach (['day' => '2027-04-06', 'time' => '10:01'] as $field => $value) {
        ($this->go)()->post('/hq/protection', ($this->breach)([$field => $value]))->assertSessionHasErrors(['day' => 'This time is still to come.']);
    }

    ($this->go)()->post('/hq/protection', ($this->breach)(['day' => '2020-01-01']))->assertSessionHasErrors('day');
    ($this->go)()->post('/hq/protection', ($this->breach)(['whose' => 'nobody', 'words' => 'short']))->assertSessionHasErrors(['whose', 'words']);
    expect(Breach::query()->count())->toBe(0);
});

it('lets nobody change or delete what was written down, not even the program', function (string $table): void {
    expect(fn () => DB::table($table)->delete())->toThrow(QueryException::class, 'permission denied');
})->with(['hq_breaches', 'hq_breach_steps', 'hq_drills']);

it('says what has to be practised again', function (): void {
    $states = fn (): array => array_column(($this->page)()['drills'], 'state', 'key');
    expect($states())->toBe(['restore' => 'never', 'access' => 'never', 'keys' => 'never', 'breach' => 'never', 'outside' => 'never']);
    $write = fn (array $change) => ($this->go)()->post('/hq/protection/drills', ['kind' => 'access', 'day' => '2027-04-05', 'ok' => true, 'minutes' => '20', 'words' => 'Everybody is right.', 'key' => (string) Str::uuid(), ...$change]);
    $write([])->assertSessionHas('message.kind', 'done');
    $write(['kind' => 'keys', 'ok' => false, 'words' => 'One key was not found.']);
    $write(['kind' => 'breach', 'day' => '2026-04-04']);
    // Nobody writes down by hand that a backup works.
    $write(['kind' => 'restore'])->assertSessionHasErrors('kind');
    $write(['day' => '2027-04-06'])->assertSessionHasErrors(['day' => 'This day is still to come.']);
    $write(['minutes' => '0'])->assertSessionHasErrors('minutes');
    expect(Drill::query()->count())->toBe(3)->and($states())->toBe(['restore' => 'never', 'access' => 'ok', 'keys' => 'failed', 'breach' => 'due', 'outside' => 'never']);

    $backup = Backup::create(['path' => 'x', 'state' => 'made', 'bytes' => 5, 'sha256' => str_repeat('a', 64), 'seconds' => 1, 'tables' => ['a' => 40, 'b' => 2], 'sums' => [], 'files' => ['known' => 0, 'missing' => 0]]);
    RestoreTest::create(['backup_id' => $backup->id, 'ok' => true, 'seconds' => 21, 'checks' => [['title' => 'x', 'ok' => true, 'note' => '']]]);
    expect($states()['restore'])->toBe('ok')->and(($this->page)()['restores'])->toBe(['labels' => ['5 Apr'], 'seconds' => [21], 'rows' => 42]);
    // The last day counts, the day after does not.
    $this->travelTo(new DateTimeImmutable('2027-05-06 10:00', new DateTimeZone('Africa/Johannesburg')));
    expect($states()['restore'])->toBe('ok');
    $this->travel(1)->days();
    expect($states()['restore'])->toBe('due');
    RestoreTest::create(['backup_id' => $backup->id, 'ok' => false, 'seconds' => 21, 'checks' => [['title' => 'The money is the same, to the cent', 'ok' => false, 'note' => 'x']]]);
    expect($states()['restore'])->toBe('failed')->and(($this->page)()['drills'][0]['last']['words'])->toBe('The money is the same, to the cent');
});

it('reads the settings of the server and says what to do', function (): void {
    // Where the database of the test stands is not ours to say: beside us here, on another address in the build.
    $keys = fn (array $checks): array => array_values(array_diff(array_column(array_filter($checks, fn (array $c): bool => ! $c['ok']), 'key'), ['line']));
    $bad = fn (): array => $keys(($this->page)()['checks']);
    expect($bad())->toContain('live', 'https', 'backup', 'papers')->not->toContain('apart')->not->toContain('proxy');
    config(['app.env' => 'production', 'app.debug' => false, 'session.secure' => true, 'session.encrypt' => true, 'platform.hosts' => ['app.example.test'], 'platform.demo' => false, 'platform.look_around' => false, 'platform.backup.public_key' => 'x', 'platform.backup.private_key_file' => '',
        'platform.backup.disk' => 'far', 'platform.papers_disk' => 'far', 'filesystems.disks.far' => ['driver' => 's3']]);
    $safe = ($this->go)()->get('https://app.example.test/hq/protection')->assertOk()->viewData('page')['props'];
    expect($keys($safe['checks']))->toBe([])->and($safe['numbers']['checksOpen'])->toBe(count(array_filter($safe['checks'], fn (array $c): bool => ! $c['ok'])));
    config(['platform.backup.private_key_file' => '/secret/place.key', 'platform.demo' => true]);
    $page = ($this->go)()->get('https://app.example.test/hq/protection', ['X-Forwarded-For' => '10.0.0.1'])->assertOk();
    expect($keys($page->viewData('page')['props']['checks']))->toBe(['proxy', 'demo', 'key']);
    // It never says what a setting is.
    $page->assertDontSee('/secret/place.key');
});

it('ends the access of somebody who leaves HQ, on every phone and computer', function (): void {
    $people = fn (): array => array_column(($this->page)()['team'], 'name', 'id');
    $this->guard->update(['name' => 'Naledi Dube']);
    expect($people())->toHaveCount(2)->and(($this->page)()['mayEnd'])->toBeFalse();
    ($this->go)()->post("/hq/protection/people/{$this->chief->id}/end", ['why' => 'x of y'])->assertForbidden();
    $boss = fn (string $id, string $why = 'Works somewhere else') => ($this->go)('0820000001')->post("/hq/protection/people/{$id}/end", ['why' => $why]);
    $boss($this->chief->id)->assertSessionHas('message.kind', 'stopped');
    $boss($this->guard->id, '')->assertSessionHasErrors('why');
    $account = Account::forPhone(Phone::from(GUARD));
    $round = $account->session_round;
    $account->createToken('phone');
    $boss($this->guard->id)->assertSessionHas('message.kind', 'done');
    expect($account->refresh()->session_round)->toBe($round + 1)->and($account->tokens()->count())->toBe(0);
    ($this->go)()->get('/hq/protection')->assertNotFound();
    ($this->go)()->get('/hq')->assertNotFound();
    $boss($this->guard->id)->assertNotFound();
    // The line stays, and the person can come back.
    expect(HqMember::query()->withoutGlobalScope('working')->count())->toBe(2)->and(DB::table('hq_activities')->where('action', 'hq.ended')->count())->toBe(1);
    $this->artisan('hq:add', ['phone' => GUARD, 'name' => 'Naledi Dube', 'role' => 'hq-compliance-and-privacy'])->assertSuccessful();
    expect($people())->toHaveKey($this->guard->id);
});

it('erases people again when an old backup brings them back', function (): void {
    $this->travelBack();
    $account = Account::forPhone(Phone::from('0825550001'));
    $stays = Account::forPhone(Phone::from('0825550002'));
    $before = DB::table('accounts')->where('id', $account->id)->first();
    $account->forceFill(['leave_on' => '2026-01-01'])->save();
    $this->artisan('accounts:erase')->assertSuccessful();
    expect(app(Gone::class)->all())->toBe([$account->id])->and(DB::table('accounts')->where('id', $account->id)->value('phone_index'))->not->toBe($before->phone_index);
    $this->artisan('accounts:erase-again')->expectsOutputToContain('0 erased again');
    // The backup of last week.
    DB::table('accounts')->where('id', $account->id)->update(['phone_index' => $before->phone_index, 'phone' => $before->phone]);
    $messages = HqMessage::query()->count();
    $this->artisan('accounts:erase-again')->expectsOutputToContain('1 erased again');
    expect(DB::table('accounts')->where('id', $account->id)->value('phone_index'))->not->toBe($before->phone_index)->and(HqMessage::query()->count())->toBe($messages)
        ->and($stays->refresh()->phone->value ?? 'there')->not->toBeNull()->and(DB::table('accounts')->where('id', $stays->id)->value('phone_index'))->toBe($stays->phone_index);
});

it('is closed for other people of HQ, and when it is switched off', function (): void {
    expect(($this->page)()['mayProtect'])->toBeTrue();
    hqMember('hq-finance', '0820000008');
    ($this->go)('0820000008')->get('/hq/protection')->assertForbidden();
    ($this->go)('0820000008')->post('/hq/protection', ($this->breach)())->assertForbidden();
    ($this->turn)('off');
    ($this->go)()->get('/hq/protection')->assertNotFound();
    ($this->go)()->post('/hq/protection', ($this->breach)())->assertNotFound();
    ($this->go)()->post('/hq/protection/drills', [])->assertNotFound();
    ($this->go)('0820000001')->post("/hq/protection/people/{$this->guard->id}/end", ['why' => 'gone away'])->assertNotFound();
    expect(($this->go)()->get('/hq/safety')->assertOk()->viewData('page')['props']['mayProtect'])->toBeFalse();
});

it('has words for everything somebody of HQ may do', function (): void {
    expect(array_unique(array_map(fn (HqAbility $a): string => $a->words(), HqAbility::cases())))->toHaveCount(count(HqAbility::cases()));
});
