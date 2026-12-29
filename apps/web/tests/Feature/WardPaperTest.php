<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\StayForm;
use App\Wards\StayPlan;
use App\Wards\Ward;
use App\Wards\WardAccessRule;
use App\Wards\WardGap;
use App\Wards\WardLate;
use App\Wards\WardOrder;
use App\Wards\WardPrint;
use App\Wards\WardTask;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const WPAPER_OWNER = '0821960001';
const WPAPER_GRACE = '0821960002';
const WPAPER_THABO = '0821960003';
const WPAPER_DESK = '0821960004';
const WPAPER_DOCTOR = '0821960005';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-20 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', WPAPER_OWNER, 'hospital');

    foreach (['wards', 'ward-paper', 'ward-round', 'stay-ahead'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[WPAPER_GRACE, 'Grace', ['ward-nurse']], [WPAPER_THABO, 'Thabo', ['ward-nurse']], [WPAPER_DESK, 'Rita', ['receptionist']], [WPAPER_DOCTOR, 'Dr Zulu', ['ward-doctor']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $of = fn (string $name): string => StaffMember::query()->get()->firstWhere('name', $name)->id;
        [$this->grace, $this->thabo, $this->rita, $this->doctor] = [$of('Grace'), $of('Thabo'), $of('Rita'), $of('Dr Zulu')];
        [$this->wardA, $this->wardB] = [Ward::create(['name' => 'Ward A'])->id, Ward::create(['name' => 'Ward B'])->id];
        $this->stays = [];

        foreach ([['Nomvula', '2', now()->subDays(3)], ['Sipho', '1', now()->subHours(20)]] as $i => [$first, $bed, $in]) {
            $patient = app(PatientBook::class)->register(new PatientDetails($first, 'Dube', '1983-02-2'.(5 + $i), 'female', 'none', null, null, 'cash', null, null), [], 40, $owner)->id;
            $stay = Stay::create(['number' => $i + 1, 'patient_id' => $patient, 'why' => 'A secret reason', 'state' => 'in', 'asked_by' => $owner->id, 'asked_at' => $in, 'in_at' => $in, 'key' => (string) str()->uuid()])->id;
            $b = Bed::create(['ward_id' => $this->wardA, 'name' => $bed])->id;
            BedTime::create(['stay_id' => $stay, 'patient_id' => $patient, 'bed_id' => $b, 'from_at' => $in, 'until_at' => null, 'given_by' => $owner->id]);
            $this->stays[$first] = $stay;
        }

        $order = WardOrder::create(['stay_id' => $this->stays['Nomvula'], 'patient_id' => Stay::query()->findOrFail($this->stays['Nomvula'])->patient_id, 'made_by' => $this->doctor, 'key' => (string) str()->uuid()]);
        $this->task = WardTask::create(['stay_id' => $order->stay_id, 'patient_id' => $order->patient_id, 'order_id' => $order->id, 'words' => 'Weigh her', 'due' => 'today', 'place' => 1])->id;
        DB::table('ward_tasks')->update(['created_at' => now()->subHours(6)]);
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/beds/paper');
    $this->post = fn (string $path, array $said, string $by = WPAPER_GRACE) => ($this->as)($by)->post("/centre/beds/paper/{$path}", ['key' => (string) str()->uuid(), ...$said]);
    $this->board = fn (string $by = WPAPER_GRACE): array => ($this->as)($by)->get('/centre/beds/paper')->assertOk()->viewData('page')['props']['board'];
    $this->sheet = fn (string $more = ''): array => ($this->as)(WPAPER_GRACE)->get("/centre/beds/paper/{$this->wardA}{$more}")->assertOk()->viewData('page')['props']['paper'];
    /** From 05:00 until 09:00 on the clock of the hospital. */
    $this->gap = function (array $more = []): string {
        ($this->post)('gaps', ['ward' => $this->wardA, 'from' => '2027-09-20T05:00', 'until' => '2027-09-20T09:00', 'why' => 'network', ...$more])->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn (): string => WardGap::query()->orderByDesc('from_at')->firstOrFail()->id);
    };
    $this->line = fn (string $gap, array $more = [], string $by = WPAPER_GRACE) => ($this->post)("gaps/{$gap}/lines", ['stay' => $this->stays['Nomvula'], 'kind' => 'care', 'words' => 'Washed', 'at' => '2027-09-20T06:30', 'by' => $this->thabo, ...$more], $by);
    $this->page = fn (string $gap, string $by = WPAPER_GRACE): array => ($this->as)($by)->get("/centre/beds/paper/gaps/{$gap}")->assertOk()->viewData('page')['props']['gap'];
    $this->look = fn (string $gap, string $who, string $kind, string $by = WPAPER_GRACE) => ($this->post)("gaps/{$gap}/looks", ['stay' => $this->stays[$who], 'kind' => $kind], $by);
});

it('is gone when it is off, or when the wards are off', function (string $key): void {
    ($this->sheet)();
    Update::query()->whereKey($key)->delete();
    app()->forgetScopedInstances();

    foreach (['/centre/beds/paper', "/centre/beds/paper/{$this->wardA}", '/centre/beds/paper/pack', '/centre/beds/paper/card'] as $path) {
        ($this->as)(WPAPER_GRACE)->get($path)->assertNotFound();
    }
})->with(['wards', 'ward-paper']);

it('gives lists only to people who care for patients', function (): void {
    ($this->as)(WPAPER_DESK)->get('/centre/beds/paper')->assertForbidden();
    // The owner decides about numbers and practice, and prints no names.
    ($this->as)(WPAPER_OWNER)->get('/centre/beds/paper')->assertOk();

    foreach (["/centre/beds/paper/{$this->wardA}", '/centre/beds/paper/pack'] as $path) {
        ($this->as)(WPAPER_DESK)->get($path)->assertForbidden();
    }

    ($this->post)('numbers', ['title' => 'Doctor', 'phone' => '1201'])->assertForbidden();
    ($this->post)('rule', ['days' => 90, 'words' => 'Nursing lead'])->assertForbidden();
});

describe('the list', function (): void {
    it('has beds in order, tasks, and the days', function (): void {
        $s = ($this->sheet)()['sheet'];
        expect(array_column($s['rows'], 'bed'))->toBe(['1', '2'])->and($s['rows'][1])->toMatchArray(['name' => 'Nomvula Dube', 'born' => '1983-02-25', 'day' => 4, 'tasks' => [['words' => 'Weigh her', 'due' => 'today', 'at' => null]], 'why' => null])->and($s['shown'])->toBe('2027-09-20 10:00');
        expect(($this->sheet)('?why=1')['sheet']['rows'][1]['why'])->toBe('A secret reason');
    });

    it('never says that there are no allergies, and names the source of what is known', function (): void {
        expect(($this->sheet)()['sheet']['rows'][1]['allergies'])->toBe([]);
        ($this->in)(function (): void {
            $stay = Stay::query()->findOrFail($this->stays['Nomvula']);
            $plan = StayPlan::create(['patient_id' => $stay->patient_id, 'day' => '2027-09-17', 'why' => 'x', 'state' => 'here', 'stay_id' => $stay->id, 'made_by' => $this->doctor, 'key' => (string) str()->uuid(), 'wishes' => []]);
            StayForm::create(['plan_id' => $plan->id, 'health' => ['medicines' => 'A tablet', 'allergies' => '  Penicillin ', 'more' => ''], 'about' => [], 'filled_at' => now()->subDays(4)]);
        });
        $row = ($this->sheet)()['sheet']['rows'][1];
        expect($row['allergies'])->toBe([['words' => 'Penicillin', 'from' => 'home', 'day' => '2027-09-16']])->and((string) json_encode($row))->not->toContain('tablet');
    });

    it('is ready for a locked computer for some hours, without the reason', function (): void {
        $p = ($this->as)(WPAPER_GRACE)->getJson('/centre/beds/paper/pack')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
        expect($p['until'])->toBe('2027-09-20T20:00:00.000Z')->and(array_column($p['wards'], 'name'))->toBe(['Ward A', 'Ward B'])->and((string) json_encode($p))->not->toContain('secret')->toContain('Nomvula');
    });

    it('is written down when it is printed, once, also later and for the right person', function (): void {
        $said = ['person_id' => $this->grace, 'key' => (string) str()->uuid(), 'ward' => $this->wardA, 'people' => 2, 'way' => 'kept', 'at' => '2027-09-20T05:10:00Z'];
        $send = fn (array $s, string $by = WPAPER_GRACE) => ($this->as)($by)->postJson('/centre/beds/paper/printed', $s);
        $send($said, WPAPER_THABO)->assertStatus(409);
        $send($said)->assertOk();
        $send($said)->assertOk();
        // A clock that goes wrong writes nothing into the future.
        Update::query()->whereKey('ward-paper')->delete();
        $send([...$said, 'key' => (string) str()->uuid(), 'at' => '2030-01-01T00:00:00Z'])->assertOk();
        $rows = ($this->in)(fn (): array => WardPrint::query()->orderBy('printed_at')->get()->map(fn (WardPrint $p): string => $p->printed_at->format('Y-m-d H:i'))->all());
        expect($rows)->toBe(['2027-09-20 05:10', '2027-09-20 08:00']);
    });

    it('shows only the wards where somebody works, when the hospital wants that', function (): void {
        Update::query()->updateOrCreate(['key' => 'ward-access'], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $gap = ($this->gap)();
        ($this->in)(fn () => WardAccessRule::create(['on' => true, 'before_minutes' => 30, 'after_minutes' => 30, 'open_minutes' => 60, 'always' => ['centre-owner'], 'words' => 'x', 'made_by' => $this->doctor]));
        expect(($this->board)()['wards'])->toBe([]);
        ($this->as)(WPAPER_GRACE)->get("/centre/beds/paper/{$this->wardA}")->assertNotFound();
        ($this->as)(WPAPER_GRACE)->get("/centre/beds/paper/gaps/{$gap}")->assertForbidden();
        expect(($this->as)(WPAPER_GRACE)->getJson('/centre/beds/paper/pack')->json('wards'))->toBe([]);
    });
});

describe('typing it in later', function (): void {
    it('begins with a time that is over, and not twice', function (): void {
        ($this->post)('gaps', ['ward' => '', 'from' => '', 'until' => '', 'why' => 'moon'])->assertSessionHasErrors(['ward', 'from', 'until', 'why']);
        $try = fn (string $from, string $until) => ($this->post)('gaps', ['ward' => $this->wardA, 'from' => $from, 'until' => $until, 'why' => 'power']);
        $try('2027-09-20T09:00', '2027-09-20T11:00')->assertSessionHasErrors('until');
        $try('2027-09-20T09:00', '2027-09-20T08:00')->assertSessionHasErrors('until');
        $try('2027-08-20T09:00', '2027-08-20T10:00')->assertSessionHasErrors('from');
        $try('2027-09-10T09:00', '2027-09-19T10:00')->assertSessionHasErrors('until');
        $gap = ($this->gap)();
        $try('2027-09-20T08:00', '2027-09-20T09:30')->assertSessionHas('message.kind', 'stopped');
        $try('2027-09-20T09:00', '2027-09-20T09:30')->assertSessionHas('message.kind', 'done');
        expect(array_column(($this->page)($gap)['people'], 'name'))->toBe(['Sipho Dube', 'Nomvula Dube']);
    });

    it('keeps the time of the paper and both names, and never looks like live', function (): void {
        $gap = ($this->gap)();
        ($this->line)($gap)->assertSessionHas('message.kind', 'done');
        $l = ($this->page)($gap)['people'][1]['lines'][0];
        expect($l)->toMatchArray(['kind' => 'care', 'words' => 'Washed', 'at' => '2027-09-20 06:30', 'by' => 'Thabo', 'typed' => ['by' => 'Grace', 'at' => '2027-09-20 10:00'], 'wrong' => null]);
        // On the pages of the patient too, and not for the desk.
        $stay = "/centre/stays/{$this->stays['Nomvula']}";
        expect(($this->as)(WPAPER_DOCTOR)->get("{$stay}/round")->viewData('page')['props']['round']['paper'])->toHaveCount(1)
            ->and(($this->as)(WPAPER_GRACE)->get($stay)->viewData('page')['props']['stay']['paper'])->toHaveCount(1);
        expect(fn () => ($this->in)(fn () => DB::table('ward_lates')->update(['words' => 'x'])))->toThrow(QueryException::class);
    });

    it('refuses other times, other patients, people without care, and doses', function (): void {
        $gap = ($this->gap)();
        ($this->line)($gap, ['at' => '2027-09-20T04:59'])->assertSessionHasErrors('at');
        ($this->line)($gap, ['at' => '2027-09-20T09:01'])->assertSessionHasErrors('at');
        ($this->line)($gap, ['by' => $this->rita])->assertSessionHasErrors('by');
        ($this->line)($gap, ['words' => ''])->assertSessionHasErrors('words');
        ($this->line)($gap, ['words' => 'Gave 5 mg at the bed'])->assertSessionHasErrors('words');
        ($this->line)($gap, ['kind' => 'task'])->assertSessionHasErrors('task');
        ($this->line)($gap, ['kind' => 'wrong'])->assertSessionHasErrors('kind');
        ($this->in)(fn () => BedTime::query()->where('stay_id', $this->stays['Sipho'])->update(['from_at' => now()]));
        ($this->line)($gap, ['stay' => $this->stays['Sipho']])->assertSessionHas('message.kind', 'stopped');
        expect(($this->in)(fn (): int => WardLate::query()->count()))->toBe(0);
    });

    it('finishes a task with the real time, once, and opens it again when that was wrong', function (): void {
        $gap = ($this->gap)();
        $task = ['kind' => 'task', 'task' => $this->task, 'words' => null];
        // Ordered at 04:00. The paper cannot be older than the order.
        ($this->line)($gap, $task)->assertSessionHas('message.kind', 'done');
        $row = fn (): array => ($this->in)(fn (): array => WardTask::query()->findOrFail($this->task)->only(['done_by']) + ['at' => WardTask::query()->findOrFail($this->task)->done_at?->format('H:i')]);
        expect($row())->toBe(['done_by' => $this->thabo, 'at' => '04:30']);
        ($this->line)($gap, $task)->assertSessionHas('message.kind', 'stopped');
        $line = ($this->page)($gap)['people'][1]['lines'][0];
        expect($line['task'])->toBe('Weigh her');
        ($this->post)("gaps/{$gap}/lines/{$line['id']}/wrong", ['why' => ''])->assertSessionHasErrors('why');
        ($this->post)("gaps/{$gap}/lines/{$line['id']}/wrong", ['why' => 'The next bed'])->assertSessionHas('message.kind', 'done');
        ($this->post)("gaps/{$gap}/lines/{$line['id']}/wrong", ['why' => 'Again'])->assertSessionHas('message.kind', 'stopped');
        expect($row())->toBe(['done_by' => null, 'at' => null])->and(($this->page)($gap)['people'][1]['lines'][0]['wrong'])->toBe(['why' => 'The next bed', 'by' => 'Grace']);
        ($this->line)($gap, $task)->assertSessionHas('message.kind', 'done');
    });

    it('counts one line once', function (): void {
        $gap = ($this->gap)();
        $key = (string) str()->uuid();
        ($this->line)($gap, ['key' => $key]);
        ($this->line)($gap, ['key' => $key])->assertSessionHas('message.kind', 'done');
        expect(($this->in)(fn (): int => WardLate::query()->count()))->toBe(1);
    });

    it('is over when nobody is missing and somebody else has compared', function (): void {
        $gap = ($this->gap)();
        $menu = fn () => ($this->as)(WPAPER_GRACE)->get('/centre/beds/paper')->viewData('page')['props']['beds'];
        $end = fn (string $by, array $said = ['compared' => true]) => ($this->post)("gaps/{$gap}/finish", $said, $by);
        expect($menu())->toBe(1);
        $end(WPAPER_THABO)->assertSessionHas('message.text', '2 patients are still missing.');
        ($this->look)($gap, 'Nomvula', 'in')->assertSessionHas('message.kind', 'stopped');
        ($this->line)($gap);
        ($this->look)($gap, 'Nomvula', 'none')->assertSessionHas('message.kind', 'stopped');
        ($this->look)($gap, 'Nomvula', 'in')->assertSessionHas('message.kind', 'done');
        ($this->look)($gap, 'Sipho', 'none')->assertSessionHas('message.kind', 'done');
        $this->travel(1)->minutes();
        ($this->look)($gap, 'Sipho', 'again');
        expect(($this->board)()['gaps'][0])->toMatchArray(['all' => 2, 'left' => 1]);
        $this->travel(1)->minutes();
        ($this->look)($gap, 'Sipho', 'none');
        $end(WPAPER_GRACE)->assertSessionHas('message.kind', 'stopped');
        $end(WPAPER_THABO, [])->assertSessionHasErrors('compared');
        $end(WPAPER_THABO, ['compared' => true, 'lesson' => 'More pens'])->assertSessionHas('message.kind', 'done');
        expect(($this->page)($gap)['checked'])->toMatchArray(['by' => 'Thabo', 'lesson' => 'More pens'])->and($menu())->toBe(0);
        ($this->line)($gap)->assertSessionHas('message.kind', 'stopped');
    });

    it('counts a time over the end of a month in both', function (): void {
        $this->travelTo(new DateTimeImmutable('2027-10-01 10:00', new DateTimeZone('Africa/Johannesburg')));
        ($this->gap)(['from' => '2027-09-30T22:00', 'until' => '2027-10-01T01:30']);
        $c = ($this->board)()['chart'];
        expect(array_slice($c['labels'], -2))->toBe(['Sep 2027', 'Oct 2027'])->and(array_slice($c['hours'], -2))->toEqual([2, 1.5])->and(array_slice($c['times'], -2))->toBe([1, 1]);
    });
});

it('keeps the card, the rule of the hospital and what was practised', function (): void {
    ($this->post)('numbers', ['title' => '', 'phone' => 'abc'], WPAPER_OWNER)->assertSessionHasErrors(['title', 'phone']);
    ($this->post)('numbers', ['title' => 'Doctor at night', 'phone' => '1201'], WPAPER_OWNER)->assertSessionHas('message.kind', 'done');
    $card = fn (): array => ($this->as)(WPAPER_GRACE)->get('/centre/beds/paper/card')->assertOk()->viewData('page')['props']['card']['numbers'];
    expect($card()[0])->toMatchArray(['title' => 'Doctor at night', 'phone' => '1201'])->and(($this->sheet)()['numbers'])->toHaveCount(1);
    ($this->post)("numbers/{$card()[0]['id']}/off", [], WPAPER_OWNER);
    expect($card())->toBe([])->and(($this->board)()['wards'][0])->toMatchArray(['next' => null, 'due' => false]);

    ($this->post)('rule', ['days' => 3, 'words' => ''], WPAPER_OWNER)->assertSessionHasErrors(['days', 'words']);
    ($this->post)('rule', ['days' => 90, 'words' => 'Nursing lead'], WPAPER_OWNER)->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['wards'][0])->toMatchArray(['next' => '2027-09-20', 'due' => true]);
    ($this->post)('drills', ['ward' => '', 'day' => '', 'people' => [], 'steps' => ['fly'], 'words' => ''])->assertSessionHasErrors(['ward', 'day', 'people', 'steps.0', 'words']);
    $drill = ['ward' => $this->wardA, 'day' => '2027-09-19', 'people' => [$this->grace, $this->thabo], 'steps' => ['open', 'print'], 'minutes' => 6, 'words' => 'No pens'];
    ($this->post)('drills', [...$drill, 'day' => '2027-09-21'])->assertSessionHasErrors('day');
    ($this->post)('drills', $drill)->assertSessionHas('message.kind', 'done');
    $b = ($this->board)();
    expect($b['wards'][0])->toMatchArray(['drill' => '2027-09-19', 'next' => '2027-12-18', 'due' => false])->and($b['drills'][0])->toMatchArray(['people' => ['Grace', 'Thabo'], 'words' => 'No pens', 'minutes' => 6]);
});

it('has a demo', function (): void {
    $this->artisan('demo:centre', ['phone' => '0821960099', 'name' => 'Demo hospital', '--beds' => '', '--round' => '', '--paper' => true])->assertSuccessful();
    $demo = Centre::query()->where('name', 'Demo hospital')->sole();
    $b = at($this, '0821960099', $demo)->get('/centre/beds/paper')->assertOk()->viewData('page')['props']['board'];
    expect($b['gaps'])->toHaveCount(2)->and($b['gaps'][0]['left'])->toBeGreaterThan(0)->and($b['gaps'][1]['checked'])->not->toBeNull()->and($b['drills'])->toHaveCount(2);
});
