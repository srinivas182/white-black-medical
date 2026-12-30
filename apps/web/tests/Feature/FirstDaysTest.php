<?php

declare(strict_types=1);

use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\StartDays\StartHelp;
use App\StartDays\StartPoint;
use App\StartDays\StartTalk;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Support\Facades\DB;

const FD_OWNER = '0821970001';
const FD_SURGEON = '0821970002';
const FD_THEATRE = '0821970003';
const FD_EMERGENCY = '0821970004';
const FD_DESK = '0821970005';
const FD_HQ = '0821970006';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-10-04 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', FD_OWNER, 'hospital');

    foreach (['wards', 'theatre', 'first-hour', 'first-days'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[FD_SURGEON, 'Themba', 'surgeon'], [FD_THEATRE, 'Lindiwe', 'theatre-manager'], [FD_EMERGENCY, 'Grace', 'emergency-nurse-and-doctor'], [FD_DESK, 'Bella', 'receptionist']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->ids = StaffMember::query()->get()->pluck('id', 'name');
    });
    $this->key = fn (): string => (string) str()->uuid();
    $this->post = fn (string $path, array $said = [], string $by = FD_THEATRE) => at($this, $by, $this->centre)->from('/centre/first-days')->post("/centre/first-days/{$path}", $said);
    $this->one = fn (string $d = 'theatre', string $by = FD_THEATRE): array => at($this, $by, $this->centre)->get("/centre/first-days/{$d}")->assertOk()->viewData('page')['props']['page'];
    $this->ready = function (string $d = 'theatre', string $on = '2027-10-04'): void {
        ($this->post)("{$d}/list", ['lines' => [['key' => null, 'words' => 'Everybody has practised']]]);
        ($this->post)("{$d}/date", ['on' => $on, 'doctor' => $this->ids['Themba'], 'nurse' => $this->ids[$d === 'theatre' ? 'Lindiwe' : 'Grace'], 'why' => null, 'key' => ($this->key)()]);
        ($this->post)("{$d}/ready", ['ready' => ($this->one)($d)['ready'][0]['key'], 'done' => true]);
    };
    $this->sign = fn (string $by, string $d = 'theatre') => ($this->post)("{$d}/sign", ['print' => ($this->one)($d, $by)['print'], 'words' => 'I was there and talked with the team'], $by);
    $this->live = function (): void {
        ($this->ready)();
        ($this->sign)(FD_SURGEON);
        ($this->sign)(FD_THEATRE);
        ($this->post)('theatre/begin')->assertSessionHas('message.kind', 'done');
    };
    $this->talk = fn (array $points = [], string $by = FD_SURGEON) => ($this->post)('theatre/talks', ['words' => 'A slow morning', 'points' => $points, 'key' => ($this->key)()], $by);
});

it('begins only on its day, with a ready list and two names, and each department for itself', function (): void {
    ($this->ready)('theatre', '2027-10-05');
    ($this->sign)(FD_SURGEON);
    ($this->sign)(FD_THEATRE);
    expect(($this->one)()['missing'])->toBe(['early']);
    ($this->post)('theatre/begin')->assertSessionHas('message.kind', 'stopped');
    // A new tick makes both names old.
    $key = ($this->one)()['ready'][0]['key'];
    ($this->post)('theatre/ready', ['ready' => $key, 'done' => false]);
    ($this->post)('theatre/ready', ['ready' => $key, 'done' => true]);
    expect(($this->one)()['row']['signs'])->toBe(0)->and(array_column(($this->one)()['signs'], 'old'))->toBe([true, true]);
    ($this->sign)(FD_SURGEON);
    ($this->sign)(FD_SURGEON)->assertSessionHas('message.kind', 'stopped');
    ($this->sign)(FD_EMERGENCY)->assertSessionHas('message.kind', 'stopped');
    ($this->sign)(FD_THEATRE);
    $this->travel(1)->days();
    ($this->post)('theatre/begin')->assertSessionHas('message.kind', 'done');
    expect(($this->one)()['row'])->toMatchArray(['state' => 'live', 'since' => '2027-10-05'])->and(($this->one)('emergency')['row']['state'])->toBe('none');
    ($this->post)('theatre/list', ['lines' => [['key' => null, 'words' => 'Something else']]])->assertSessionHas('message.kind', 'stopped');
});

it('moves a day only with a reason, and names two people who may sign', function (): void {
    $say = fn (array $more) => ($this->post)('emergency/date', [...['on' => '2027-10-11', 'doctor' => $this->ids['Themba'], 'nurse' => $this->ids['Grace'], 'why' => null, 'key' => ($this->key)()], ...$more]);
    $say(['on' => '2027-10-03'])->assertSessionHasErrors('on');
    $say(['doctor' => $this->ids['Grace']])->assertSessionHasErrors('doctor');
    $say(['nurse' => $this->ids['Bella']])->assertSessionHasErrors('nurse');
    $say([])->assertSessionHasNoErrors();
    $say(['on' => '2027-10-12'])->assertSessionHasErrors('why');
    $say(['on' => '2027-10-12', 'why' => 'Two people are ill']);
    expect(($this->one)('emergency')['row']['goes'])->toBe('2027-10-12')->and(($this->one)('emergency')['story'][0]['words'])->toBe('Two people are ill');
});

it('keeps a serious point on top until somebody writes what was done, and until then the first days are not over', function (): void {
    ($this->talk)()->assertSessionHas('message.kind', 'stopped');
    ($this->live)();
    ($this->talk)([['words' => 'x', 'serious' => null]])->assertSessionHasErrors(['points.0.words', 'points.0.serious']);
    $this->travel(2)->days();
    expect(($this->one)()['quiet'])->toBe(2);
    ($this->talk)([['words' => 'The tablet is empty', 'serious' => false], ['words' => 'A label came out at the wrong desk', 'serious' => true]]);
    $page = ($this->one)();
    expect($page['row'])->toMatchArray(['open' => 2, 'serious' => 1, 'talked' => '2027-10-06'])->and($page['quiet'])->toBeNull()->and($page['points'][0]['serious'])->toBeTrue();
    ($this->post)('theatre/over', ['words' => 'Two quiet weeks'])->assertSessionHas('message.kind', 'stopped');
    ($this->post)("theatre/points/{$page['points'][0]['id']}", ['words' => ''])->assertSessionHasErrors('words');
    // Not through the page of the other department.
    ($this->post)("emergency/points/{$page['points'][0]['id']}", ['words' => 'Repaired'])->assertNotFound();
    ($this->post)("theatre/points/{$page['points'][0]['id']}", ['words' => 'Each room has its own printer'], FD_SURGEON);
    ($this->post)("theatre/points/{$page['points'][0]['id']}", ['words' => 'Again'])->assertSessionHas('message.kind', 'stopped');
    $this->travel(3)->days();
    expect(($this->one)()['quiet'])->toBe(3);
    ($this->post)('theatre/over', ['words' => 'Two quiet weeks'])->assertSessionHas('message.kind', 'done');
    expect(($this->one)()['row']['state'])->toBe('over');
});

it('goes back at once, also with open points, and then everybody looks again', function (): void {
    ($this->live)();
    ($this->talk)([['words' => 'The count is not clear', 'serious' => true]]);
    ($this->post)('theatre/back', ['words' => 'The network was gone twice']);
    $page = ($this->one)();
    expect($page['row'])->toMatchArray(['state' => 'back', 'goes' => null, 'signs' => 0, 'since' => null])->and($page['missing'])->toBe(['date', 'signs'])->and($page['story'][0])->toMatchArray(['kind' => 'back', 'words' => 'The network was gone twice']);
    ($this->post)('theatre/begin')->assertSessionHas('message.kind', 'stopped');
});

it('never stands in the way of theatre or of an emergency', function (): void {
    at($this, FD_SURGEON, $this->centre)->get('/centre/theatre')->assertOk();
    at($this, FD_EMERGENCY, $this->centre)->get('/centre/first-hour')->assertOk();

    foreach (['app/Theatre', 'app/TheatrePlan', 'app/FirstHour', 'app/EmergencyBoard', 'app/Ambulances'] as $folder) {
        foreach (glob(base_path("{$folder}/*.php")) ?: [] as $file) {
            expect((string) file_get_contents($file))->not->toContain('StartDays');
        }
    }
});

it('plans who stands beside the team, over midnight too', function (): void {
    $said = ['day' => '2027-10-05', 'from' => '19:00', 'until' => '07:00', 'who' => 'Sister Grace'];
    ($this->post)('emergency/helps', [...$said, 'day' => '2027-10-01'])->assertSessionHasErrors('day');
    ($this->post)('emergency/helps', [...$said, 'until' => '19:00'])->assertSessionHasErrors('until');
    ($this->post)('emergency/helps', $said, FD_EMERGENCY)->assertForbidden();
    ($this->post)('emergency/helps', $said);
    $helps = ($this->one)('emergency')['helps'];
    expect(array_map(fn (array $h): array => [$h['day'], $h['from'], $h['until']], $helps))->toBe([['2027-10-05', 1140, 1440], ['2027-10-06', 0, 420]]);
    ($this->post)("emergency/helps/{$helps[0]['id']}/off");
    expect(($this->one)('emergency')['helps'])->toHaveCount(1)->and(($this->in)(fn () => StartHelp::query()->count()))->toBe(2);
});

it('counts people who came and how long half of them stayed', function (): void {
    ($this->in)(function (): void {
        foreach ([[30, 60], [90, 40], [200, null], [1500, 100]] as $n => [$ago, $stayed]) {
            DB::table('arrivals')->insert(['id' => ($this->key)(), 'centre_id' => $this->centre->id, 'key' => ($this->key)(), 'number' => $n + 1, 'who' => 'x', 'what' => 'x', 'way' => 'walked', 'came_at' => now()->subMinutes($ago), 'made_by' => $this->ids['Grace'], 'with_id' => $this->ids['Grace'], 'state' => $stayed === null ? 'on' : 'over', 'ended_at' => $stayed === null ? null : now()->subMinutes($ago - $stayed), 'created_at' => now()]);
        }
    });
    $chart = ($this->one)('emergency')['chart'];
    expect($chart['days'])->toHaveCount(14)->and(end($chart['days']))->toBe('2027-10-04')->and(array_slice($chart['many'], -2))->toBe([1, 3])->and(array_slice($chart['minutes'], -3))->toBe([null, 100, 50]);
});

it('counts finished operations, and the minutes until the next patient comes into the same room', function (): void {
    ($this->in)(function (): void {
        $room = ($this->key)();
        DB::table('theatre_places')->insert(['id' => $room, 'centre_id' => $this->centre->id, 'kind' => 'room', 'name' => 'Room 1', 'minutes' => 0, 'made_by' => $this->ids['Lindiwe'], 'created_at' => now()]);

        foreach ([[180, 120], [95, 20]] as [$in, $out]) {
            [$case, $arrival] = [($this->key)(), ($this->key)()];
            DB::table('arrivals')->insert(['id' => $arrival, 'centre_id' => $this->centre->id, 'key' => ($this->key)(), 'number' => $in, 'who' => 'x', 'what' => 'x', 'way' => 'walked', 'came_at' => now(), 'made_by' => $this->ids['Grace'], 'with_id' => $this->ids['Grace'], 'state' => 'on', 'created_at' => now()]);
            DB::table('theatre_cases')->insert(['id' => $case, 'arrival_id' => $arrival, 'centre_id' => $this->centre->id, 'key' => ($this->key)(), 'version' => 1, 'what' => 'x', 'side' => 'none', 'day' => '2027-10-04', 'surgeon_id' => $this->ids['Themba'], 'made_by' => $this->ids['Themba'], 'closed_at' => now(), 'created_at' => now()]);
            DB::table('theatre_slots')->insert(['id' => ($this->key)(), 'centre_id' => $this->centre->id, 'key' => ($this->key)(), 'case_id' => $case, 'room_id' => $room, 'from_at' => now()->subMinutes($in), 'till_at' => now()->subMinutes($out), 'team' => '[]', 'tools' => '[]', 'made_by' => $this->ids['Lindiwe'], 'created_at' => now()]);

            foreach (['room' => $in, 'out' => $out] as $moment => $ago) {
                DB::table('theatre_times')->insert(['centre_id' => $this->centre->id, 'key' => ($this->key)(), 'case_id' => $case, 'moment' => $moment, 'at' => now()->subMinutes($ago), 'made_by' => $this->ids['Lindiwe'], 'created_at' => now()]);
            }
        }
    });
    $chart = ($this->one)()['chart'];
    expect(array_slice($chart['many'], -2))->toBe([0, 2])->and(array_slice($chart['minutes'], -2))->toBe([null, 25]);
});

it('gives HQ how far it is, and no words', function (): void {
    ($this->live)();
    ($this->talk)([['words' => 'A secret point', 'serious' => true]]);
    hqMember('hq-super-admin', FD_HQ);
    $props = at($this, FD_HQ)->get("/hq/hospitals/{$this->centre->id}")->assertOk()->viewData('page')['props']['file'];
    expect($props['starts'])->toBe([['key' => 'theatre', 'state' => 'live', 'goes' => null, 'open' => 1, 'serious' => 1], ['key' => 'emergency', 'state' => 'none', 'goes' => null, 'open' => 0, 'serious' => 0]])->and($props['row']['serious'])->toBe(1)->and(json_encode($props))->not->toContain('secret');
    Update::query()->where('key', 'first-days')->delete();
    app()->forgetScopedInstances();
    $this->artisan('wards:count')->assertSuccessful();
    expect(DB::table('start_sums')->count())->toBe(0);
});

it('is closed for others, without the function, and for a change of what was written', function (): void {
    at($this, FD_DESK, $this->centre)->get('/centre/first-days')->assertForbidden();
    ($this->post)('theatre/begin', [], FD_SURGEON)->assertForbidden();
    ($this->live)();
    ($this->talk)([['words' => 'The tablet is empty', 'serious' => false]]);

    foreach (['update start_talks set day = current_date', 'delete from start_points', 'update start_points set serious = true', "update start_lives set state = 'back'", 'delete from start_signs'] as $sql) {
        expect(fn () => ($this->in)(fn () => DB::statement($sql)))->toThrow(PDOException::class);
    }

    expect(($this->in)(fn () => [StartTalk::query()->count(), StartPoint::query()->count()]))->toBe([1, 1]);
    Update::query()->where('key', 'first-days')->delete();
    at($this, FD_THEATRE, $this->centre)->get('/centre/first-days')->assertNotFound();
    at($this, FD_THEATRE, $this->centre)->get('/centre/theatre')->assertOk();
});
