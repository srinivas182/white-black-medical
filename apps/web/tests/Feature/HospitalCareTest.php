<?php

declare(strict_types=1);

use App\Identity\HqMember;
use App\Updates\Update;
use Illuminate\Support\Facades\DB;

const CARE_BOSS = '0821980001';
const CARE_HELP = '0821980002';
const CARE_SALES = '0821980003';

beforeEach(function (): void {
    // A Monday.
    $this->travelTo(new DateTimeImmutable('2027-10-04 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', '0821980009', 'hospital');
    $this->small = openCentre('Corner GP', '0821980008');
    $this->boss = hqMember('hq-super-admin', CARE_BOSS);
    $this->help = hqMember('hq-support', CARE_HELP);
    $this->sales = hqMember('hq-sales', CARE_SALES);
    HqMember::query()->whereKey($this->help->id)->update(['name' => 'Naledi Dube']);
    $this->key = fn (): string => (string) str()->uuid();
    $this->post = fn (string $path, array $said = [], string $by = CARE_HELP) => at($this, $by)->from('/hq/hospitals')->post("/hq/hospitals{$path}", $said);
    $this->board = fn (string $by = CARE_HELP): array => at($this, $by)->get('/hq/hospitals')->assertOk()->viewData('page')['props']['board'];
    $this->file = fn (string $by = CARE_HELP): array => at($this, $by)->get("/hq/hospitals/{$this->centre->id}")->assertOk()->viewData('page')['props']['file'];
    $this->live = fn (int $live = 1, ?DateTimeInterface $at = null) => DB::table('ward_plan_sums')->upsert([['for_centre_id' => $this->centre->id, 'wards' => 4, 'live' => $live, 'pilot' => 0, 'dated' => 1, 'late' => 0, 'back' => 0, 'open' => 0, 'next_on' => '2027-10-11', 'counted_at' => $at ?? now()]], ['for_centre_id'], ['live', 'counted_at']);
    $this->ask = fn (bool $urgent, int $minutes) => DB::table('help_requests')->insert(['id' => ($this->key)(), 'number' => random_int(100000, 999999), 'kind' => 'centre', 'for_centre_id' => $this->centre->id, 'account_id' => $this->help->account_id, 'name' => 'Sister Grace', 'phone' => '+27821980007', 'topic' => 'other', 'stage' => 'open', 'urgent' => $urgent, 'waiting_since' => now()->subMinutes($minutes), 'created_at' => now()->subMinutes($minutes), 'updated_at' => now()]);
});

it('puts a hospital on the list when a ward works with it, or when somebody cares for it, and takes it off when the first weeks are over', function (): void {
    expect(($this->board)()['rows'])->toBe([])->and(array_column(($this->board)()['others'], 'name'))->toBe(['Hillside']);
    ($this->live)(0);
    expect(($this->board)()['rows'])->toBe([]);
    ($this->live)();
    expect(($this->board)()['rows'][0])->toMatchArray(['name' => 'Hillside', 'care' => null, 'talked' => null])->and(($this->board)()['rows'][0]['wards'])->toMatchArray(['live' => 1, 'of' => 4, 'stale' => false])
        ->and(($this->board)()['others'])->toBe([]);

    ($this->post)("/{$this->centre->id}/care", ['who' => $this->sales->id])->assertSessionHasErrors('who');
    ($this->post)("/{$this->centre->id}/care", ['who' => $this->help->id])->assertRedirect("/hq/hospitals/{$this->centre->id}");
    ($this->post)("/{$this->centre->id}/care", ['who' => $this->help->id]);
    expect(($this->board)()['rows'][0]['care'])->toBe('Naledi Dube')->and(DB::table('hospital_cares')->count())->toBe(1);

    // Somebody who has left cares for nobody.
    DB::table('hq_members')->where('id', $this->help->id)->update(['ended_at' => now()]);
    expect(($this->board)(CARE_BOSS)['rows'][0]['care'])->toBeNull();
    DB::table('hq_members')->where('id', $this->help->id)->update(['ended_at' => null]);

    ($this->post)("/{$this->centre->id}/care", ['who' => null]);
    expect(($this->board)()['rows'])->toBe([])->and(($this->file)()['row']['name'])->toBe('Hillside');
});

it('writes a talk down once, with what was agreed, and shows what we are late with', function (): void {
    ($this->live)();
    $said = ['words' => 'The first ward is calm', 'next' => '2027-10-11', 'key' => ($this->key)(), 'promises' => [['words' => 'Send the short film', 'who' => 'we', 'due' => '2027-10-05'], ['words' => 'Name a champion for the night', 'who' => 'hospital', 'due' => '2027-10-05']]];
    ($this->post)("/{$this->centre->id}/talks", [...$said, 'words' => ''])->assertSessionHasErrors('words');
    ($this->post)("/{$this->centre->id}/talks", [...$said, 'next' => '2027-10-03'])->assertSessionHasErrors('next');
    ($this->post)("/{$this->centre->id}/talks", [...$said, 'promises' => [['words' => 'Too late', 'who' => 'we', 'due' => '2027-10-01']]])->assertSessionHasErrors('promises.0.due');
    ($this->post)("/{$this->centre->id}/talks", $said);
    ($this->post)("/{$this->centre->id}/talks", $said);
    expect(DB::table('hospital_talks')->count())->toBe(1)->and(($this->board)()['rows'][0])->toMatchArray(['talked' => '2027-10-04', 'next' => '2027-10-11', 'ours' => 1, 'theirs' => 1, 'late' => 0]);

    $this->travelTo(new DateTimeImmutable('2027-10-06 09:00', new DateTimeZone('Africa/Johannesburg')));
    // Only our own promise makes us late. The hospital is never called late.
    expect(($this->board)()['rows'][0]['late'])->toBe(1);
    $ours = collect(($this->file)()['promises'])->firstWhere('who', 'we')['id'];
    ($this->post)("/promises/{$ours}", ['words' => 'Sent by email'])->assertSessionHas('message.kind', 'done');
    ($this->post)("/promises/{$ours}")->assertSessionHas('message.kind', 'stopped');
    expect(($this->board)()['rows'][0])->toMatchArray(['ours' => 0, 'late' => 0])->and(collect(($this->file)()['promises'])->last()['done'])->toMatchArray(['by' => 'Naledi Dube', 'words' => 'Sent by email']);
});

it('shows questions, calls and young functions, and no person of the hospital', function (): void {
    ($this->live)(1, now()->subDays(3));
    ($this->ask)(true, 125);
    ($this->ask)(false, 20);
    Update::query()->updateOrCreate(['key' => 'ward-plan'], ['state' => 'running', 'percent' => 0, 'first' => [$this->centre->id], 'started_at' => now(), 'step_at' => now()]);
    $alarm = ($this->key)();
    DB::table('alarms')->insert(['id' => $alarm, 'kind' => 'hospital', 'about' => $this->centre->id, 'level' => 'now', 'words' => 'x', 'step' => 0, 'created_at' => now()]);
    DB::table('night_calls')->insert(['id' => ($this->key)(), 'for_centre_id' => $this->centre->id, 'alarm_id' => $alarm, 'name' => 'Sister Grace', 'phone' => '+27821980007', 'words' => 'Mrs Dlamini has no chart', 'key' => ($this->key)(), 'created_at' => now()]);

    expect(($this->board)()['rows'][0])->toMatchArray(['open' => 2, 'urgent' => 1, 'waits' => 125, 'alarm' => true, 'calls' => 1])->and(($this->board)()['rows'][0]['wards']['stale'])->toBeTrue()->and(($this->board)()['calls'])->toBe(1);
    $file = ($this->file)();
    expect($file['open'])->toHaveCount(2)->and($file['calls'][0]['taken'])->toBeNull()->and(array_sum($file['asked']))->toBe(2)->and(array_sum($file['called']))->toBe(1)->and($file['young'])->not->toBe([])
        ->and(json_encode($file['calls']))->not->toContain('Grace', 'Dlamini')->and(json_encode(($this->board)()))->not->toContain('Grace', 'Dlamini', '821980007');
});

it('plans who answers when, over midnight too, and only somebody who runs the platform changes it', function (): void {
    ($this->post)('/times', ['days' => [1], 'from' => '08:00', 'until' => '17:00', 'who' => $this->help->id])->assertForbidden();
    ($this->post)('/times', ['days' => [], 'from' => '08:00', 'until' => '17:00', 'who' => $this->help->id], CARE_BOSS)->assertSessionHasErrors('days');
    ($this->post)('/times', ['days' => [1], 'from' => '08:00', 'until' => '08:00', 'who' => $this->help->id], CARE_BOSS)->assertSessionHasErrors('until');
    ($this->post)('/times', ['days' => [1], 'from' => '08:00', 'until' => '17:00', 'who' => $this->sales->id], CARE_BOSS)->assertSessionHasErrors('who');
    ($this->post)('/times', ['days' => [6, 7], 'from' => '20:00', 'until' => '07:00', 'who' => $this->help->id], CARE_BOSS);
    $times = ($this->board)()['plan']['times'];
    expect(array_map(fn (array $t): array => [$t['day'], $t['from'], $t['until']], $times))->toBe([[1, 0, 420], [6, 1200, 1440], [7, 0, 420], [7, 1200, 1440]]);

    ($this->post)("/times/{$times[0]['id']}/off", [], CARE_BOSS);
    expect(($this->board)()['plan']['times'])->toHaveCount(3)->and(($this->board)()['mayPlan'])->toBeFalse()->and(($this->board)(CARE_BOSS)['mayPlan'])->toBeTrue();
    // Whoever has left answers nobody.
    DB::table('hq_members')->where('id', $this->help->id)->update(['ended_at' => now()]);
    expect(($this->board)(CARE_BOSS)['plan']['times'])->toBe([]);
});

it('is closed for others of HQ, for a centre, and for a change of what was written', function (): void {
    at($this, CARE_SALES)->get('/hq/hospitals')->assertForbidden();
    at($this, CARE_SALES)->get("/hq/hospitals/{$this->centre->id}")->assertForbidden();
    ($this->post)("/{$this->centre->id}/care", ['who' => $this->help->id], CARE_SALES)->assertForbidden();
    ($this->post)("/{$this->centre->id}/care", ['who' => $this->help->id]);

    foreach (["update hospital_cares set by = 'x'", 'delete from hospital_cares', "update hospital_talks set words = 'x'", "update hospital_promises set due_on = '2030-01-01'", 'update support_times set weekday = 2', 'delete from night_counts'] as $sql) {
        expect(fn () => DB::transaction(fn () => DB::statement($sql)))->toThrow(PDOException::class);
    }
});

it('makes an alarm of the day when the nightly count of wards or of the app is missing', function (): void {
    $look = function (): stdClass {
        $this->artisan('watch:look')->assertSuccessful();

        return DB::table('watch_checks')->where('kind', 'counts')->sole();
    };
    expect($look()->ok)->toBeTrue();
    $this->artisan('wards:count')->assertSuccessful();
    $this->artisan('hospital-app:measure')->assertSuccessful();
    expect($look()->ok)->toBeTrue()->and(DB::table('night_counts')->count())->toBe(2);
    $this->travel(31)->hours();
    $this->artisan('hospital-app:measure')->assertSuccessful();
    expect($look()->words)->toBe('Not counted last night: wards');
});

it('fills a test system, and never the real one', function (): void {
    $this->artisan('demo:hospitals', ['phone' => CARE_HELP])->assertSuccessful();
    $this->artisan('demo:hospitals', ['phone' => CARE_HELP])->assertSuccessful();
    expect(DB::table('hospital_talks')->count())->toBe(2)->and(($this->board)()['rows'][0]['ours'])->toBe(1);
    config(['platform.demo' => false]);
    $this->artisan('demo:hospitals', ['phone' => CARE_HELP])->assertFailed();
});
