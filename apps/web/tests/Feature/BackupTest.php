<?php

declare(strict_types=1);

use App\Backup\Backup;
use App\Backup\BackupLock;
use App\Backup\BackupMaker;
use App\Backup\RestoreCheck;
use App\Safety\NoticeReport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
    $this->keys = BackupLock::newKeys();
    config(['platform.backup.public_key' => $this->keys['public']]);
});

it('really puts a backup back, and compares every table', function (): void {
    expect(NoticeReport::backupIsFresh())->toBeFalse();
    $this->artisan('backup:make')->assertSuccessful();
    $backup = Backup::query()->sole();
    expect($backup)->state->toBe('made')->bytes->toBeGreaterThan(10_000)->and($backup->tables)->toHaveKeys(['centres', 'patients', 'notes', 'orders'])
        // Nothing of it can be read on the disk.
        ->and((string) Storage::disk('local')->get($backup->path))->not->toContain('PGDMP')->not->toContain('staff_members');

    $test = app(RestoreCheck::class)->run($backup, $this->keys['private']);
    expect($test->checks)->toHaveCount(5)->and($test->ok)->toBeTrue()->and(NoticeReport::restoreIsProven())->toBeTrue()
        // The database of the test is gone.
        ->and(DB::select("select 1 from pg_database where datname like 'bwm_restore_%'"))->toBe([]);
});

it('says it when a row is missing, a file is changed, or the key is wrong', function (): void {
    $made = app(BackupMaker::class)->make();
    $bad = fn (Backup $b, string $key): array => array_column(array_filter(app(RestoreCheck::class)->run($b, $key)->checks, fn (array $c): bool => ! $c['ok']), 'title');

    $more = Backup::create([...$made->only(['path', 'state', 'bytes', 'sha256', 'seconds', 'files']), 'tables' => [...$made->tables, 'patients' => $made->tables['patients'] + 1]]);
    expect($bad($more, $this->keys['private']))->toBe(['Every table has as many rows as before']);
    expect($bad($made, BackupLock::newKeys()['private']))->toContain('It opens and goes back into an empty database');

    $file = (string) Storage::disk('local')->get($made->path);
    $file[5000] = $file[5000] === 'a' ? 'b' : 'a';
    Storage::disk('local')->put($made->path, $file);
    expect($bad($made, $this->keys['private']))->toContain('The file is the one that was made')->toContain('It opens and goes back into an empty database')->and(NoticeReport::restoreIsProven())->toBeFalse();
});

it('shows HQ a backup that failed, and never fails in silence', function (): void {
    config(['platform.backup.public_key' => '']);
    $this->artisan('backup:make')->assertFailed();
    $hq = hqMember('hq-compliance-and-privacy');
    $page = at($this, '0820000001')->get('/hq/safety')->assertOk()->viewData('page')['props'];
    expect($page['backup'])->fresh->toBeFalse()->failed->toContain('There is no key')->and($page['openSafety'])->toBe(2)->and($hq->id)->toBeString();
});

it('keeps the pages of safety from other people of HQ', function (): void {
    hqMember('hq-sales');
    at($this, '0820000001')->get('/hq/safety')->assertForbidden();
});

it('has a user for backups that can change nothing', function (): void {
    expect(fn () => DB::connection('pgsql_backup')->statement("update centres set name = 'x'"))->toThrow(Exception::class);
});
