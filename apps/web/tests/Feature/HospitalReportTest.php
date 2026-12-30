<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\FirstHour\Arrival;
use App\HospitalReports\Chance;
use App\HospitalReports\HospitalMonths;
use App\HospitalReports\WardNight;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Quality\Infection;
use App\Quality\InfectionKind;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\StayPlan;
use App\Wards\Ward;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

const HREP_OWNER = '0821980001';
const HREP_QUALITY = '0821980002';
const HREP_NURSE = '0821980003';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-12-14 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', HREP_OWNER, 'hospital');

    foreach (['wards', 'reports', 'quality', 'first-hour', 'hospital-reports'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work, ?Centre $c = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($c ?? $this->centre)->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[HREP_QUALITY, 'quality-lead'], [HREP_NURSE, 'ward-nurse']] as [$phone, $role]) {
            app(Team::class)->invite(Phone::from($phone), "Person {$role}", [$role], $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->kind = InfectionKind::create(['name' => 'Made up', 'least' => 3, 'days' => 14, 'report' => 0, 'active' => true])->id;
    });
    $this->ward = fn (string $name, ?Centre $c = null): string => ($this->in)(fn (): string => Ward::create(['name' => $name])->id, $c);
    [$this->a, $this->b] = [($this->ward)('Ward A'), ($this->ward)('Ward B')];
    /** People who lay in a ward, each in an own bed. Two nights from the 10th of a month at noon, unless something else is said. */
    $this->lie = fn (string $ward, int $many, array $more = [], ?Centre $c = null): array => ($this->in)(function () use ($ward, $many, $more): array {
        $more += ['month' => '2027-11', 'born' => '1990-01-01', 'nights' => 2, 'wait' => 60, 'going' => 90, 'plan' => false, 'way' => 'home'];
        $owner = StaffMember::query()->oldest()->firstOrFail();

        return array_map(function (int $i) use ($ward, $more, $owner): string {
            $n = (int) Patient::query()->max('file_number') + 1;
            $p = Patient::create(['file_number' => $n, 'first_name' => "Secretname{$n}", 'last_name' => 'Hidden', 'birth_date' => $more['born'], 'id_kind' => 'none', 'sex' => 'female', 'payer' => 'cash', 'birth_mark' => "b{$n}", 'name_marks' => '{}', 'seconds' => 30, 'registered_by' => $owner->id])->id;
            $in = Carbon::parse("{$more['month']}-10 12:00", 'Africa/Johannesburg')->utc();
            $ready = $in->copy()->addDays($more['nights']);
            $out = $ready->copy()->addMinutes($more['going']);
            $s = Stay::create(['number' => (int) Stay::query()->max('number') + 1, 'patient_id' => $p, 'why' => 'A secret reason', 'state' => 'gone', 'way' => $more['way'], 'asked_by' => $owner->id, 'asked_at' => $in->copy()->subMinutes($more['wait'] + $i), 'in_at' => $in, 'ready_at' => $ready, 'ended_at' => $out, 'ended_by' => $owner->id, 'key' => (string) str()->uuid()]);
            $bed = Bed::create(['ward_id' => $ward, 'name' => "B{$n}"]);
            BedTime::create(['stay_id' => $s->id, 'patient_id' => $p, 'bed_id' => $bed->id, 'from_at' => $in, 'until_at' => $out, 'given_by' => $owner->id]);
            $more['plan'] && StayPlan::create(['patient_id' => $p, 'day' => "{$more['month']}-10", 'why' => 'x', 'state' => 'here', 'stay_id' => $s->id, 'made_by' => $owner->id, 'ended_by' => $owner->id, 'ended_at' => $in, 'key' => (string) str()->uuid()]);

            return $p;
        }, range(0, $many - 1));
    }, $c);
    $this->sick = fn (array $people, string $from = 'here', string $day = '2027-11-11', array $more = [], ?Centre $c = null) => ($this->in)(function () use ($people, $from, $day, $more): void {
        $kind = InfectionKind::query()->firstOrCreate(['name' => 'Made up'], ['least' => 3, 'days' => 14, 'report' => 0, 'active' => true])->id;

        foreach ($people as $p) {
            Infection::create(['kind_id' => $kind, 'patient_id' => $p, 'who' => 'patient', 'began_on' => $day, 'sure' => true, 'from' => $from, 'place' => '', 'apart' => false, 'report' => 0, 'made_by' => StaffMember::query()->oldest()->firstOrFail()->id, 'key' => (string) str()->uuid(), ...$more]);
        }
    }, $c);
    $this->page = function (string $period = 'month', string $by = HREP_OWNER): array {
        Cache::flush();

        return at($this, $by, $this->centre)->get("/centre/hospital-report?period={$period}")->assertOk()->viewData('page')['props']['report'];
    };
    $this->of = fn (array $page, string $ward): array => array_find($page['wards'], fn (array $w): bool => $w['id'] === $ward)['now'];
});

it('is gone when it is off, and only for people who read reports', function (): void {
    at($this, HREP_NURSE, $this->centre)->get('/centre/hospital-report')->assertForbidden();
    at($this, HREP_NURSE, $this->centre)->get('/centre/hospital-report/file')->assertForbidden();
    at($this, HREP_QUALITY, $this->centre)->get('/centre/hospital-report')->assertOk();
    at($this, HREP_QUALITY, $this->centre)->post('/centre/hospital-report/goal', ['kind' => 'bed', 'minutes' => 60])->assertForbidden();
    at($this, HREP_QUALITY, $this->centre)->post('/centre/hospital-report/count', ['yes' => true])->assertForbidden();

    foreach (['hospital-reports', 'wards'] as $key) {
        Update::query()->whereKey($key)->delete();
        app()->forgetScopedInstances();
        at($this, HREP_OWNER, $this->centre)->get('/centre/hospital-report')->assertNotFound();
        Update::query()->create(['key' => $key, 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }
});

it('counts as somebody would by hand', function (): void {
    ($this->lie)($this->a, 20, ['born' => '1950-01-01']);
    ($this->lie)($this->b, 10, ['plan' => true, 'nights' => 4, 'wait' => 20, 'going' => 30]);
    ($this->lie)($this->b, 10, ['way' => 'mistake']);
    $r = ($this->page)();
    expect([$r['from'], $r['to']])->toBe(['2027-11-01', '2027-11-30'])
        ->and($r['all'])->toMatchArray(['few' => false, 'people' => 30, 'nights' => 80, 'stay' => 2, 'unplanned' => 65, 'older' => 65, 'beds' => null, 'counted' => 0])
        // 60 to 79 minutes in Ward A: the middle is 69.5, and the 18th of 20 is 77.
        ->and(($this->of)($r, $this->a))->toMatchArray(['people' => 20, 'nights' => 40, 'bed' => ['middle' => 70, 'nine' => 77], 'going' => ['middle' => 90, 'nine' => 90], 'unplanned' => 100, 'older' => 100])
        ->and(($this->of)($r, $this->b))->toMatchArray(['people' => 10, 'nights' => 40, 'stay' => 4, 'unplanned' => 0, 'older' => 0])
        ->and($r['before']['few'])->toBeTrue()->and(array_column($r['months'], 'bed'))->toBe([...array_fill(0, 11, null), 65])
        ->and(json_encode($r))->not->toContain('Secretname')->not->toContain('secret');
});

it('cuts a stay at the end of the month', function (): void {
    ($this->lie)($this->a, 12, ['month' => '2027-10', 'nights' => 30]);
    // The 10th of October until the 9th of November: 22 nights in October, 8 in November.
    expect(($this->page)()['all'])->toMatchArray(['nights' => 96, 'bed' => null, 'stay' => 30])->and(($this->page)()['before']['bed'])->not->toBeNull();
});

it('hides a small ward, and one more when it could be worked out', function (): void {
    ($this->lie)($this->a, 25);
    ($this->lie)($this->b, 4);
    $r = ($this->page)();
    expect(($this->of)($r, $this->b))->toMatchArray(['few' => true, 'people' => null, 'nights' => null, 'bed' => null, 'infections' => null, 'chance' => null])->and(($this->of)($r, $this->a)['few'])->toBeTrue()->and($r['all']['people'])->toBe(30);
    $c = ($this->ward)('Ward C');
    ($this->lie)($c, 30);
    $r = ($this->page)();
    expect(($this->of)($r, $c)['few'])->toBeFalse()->and(($this->of)($r, $this->a)['few'])->toBeTrue();
    $file = (string) at($this, HREP_OWNER, $this->centre)->get('/centre/hospital-report/file?period=month')->assertOk()->getContent();
    expect($file)->toContain('"Ward B","no number"')->toContain('It is not zero')->not->toContain('Secretname');
});

describe('infections', function (): void {
    it('belong to the ward where somebody lay on that day', function (): void {
        $a = ($this->lie)($this->a, 40);
        $b = ($this->lie)($this->b, 40);
        ($this->sick)(array_slice($a, 0, 30));
        ($this->sick)(array_slice($b, 0, 3));
        ($this->sick)(array_slice($b, 3, 12), 'unknown');
        ($this->sick)(array_slice($b, 15, 5), 'outside');
        ($this->sick)(array_slice($b, 20, 2), 'here', '2027-11-25');
        ($this->sick)(array_slice($a, 30, 10), 'here', '2027-11-11', ['wrong' => true, 'over_on' => '2027-11-12']);
        $r = ($this->page)();
        expect(($this->of)($r, $this->a))->toMatchArray(['infections' => 30, 'rate' => 375.0, 'chance' => 'more'])
            // Three are a few. The number is not said, only that it is less than luck explains.
            ->and(($this->of)($r, $this->b))->toMatchArray(['infections' => null, 'rate' => null, 'chance' => 'less'])->and($r['unknown'])->toBe(10)->and($r['outside'])->toBeNull();
    });

    it('are not called zero where nobody writes them down', function (): void {
        ($this->lie)($this->a, 12);
        expect(($this->page)()['writes'])->toBeTrue()->and(($this->page)()['all']['infections'])->toBe(0);
        ($this->in)(fn () => InfectionKind::query()->update(['active' => false]));
        expect(($this->page)()['writes'])->toBeFalse()->and(($this->page)()['all']['infections'])->toBeNull()->and(($this->page)()['months'][11]['infections'])->toBeNull();
    });

    it('are compared with what luck can do', function (): void {
        expect(Chance::of(5, 3.0, 0.005))->toBe('same')->and(Chance::of(12, 3.0, 0.005))->toBe('more')->and(Chance::of(0, 3.0, 0.005))->toBe('same')->and(Chance::of(0, 8.0, 0.005))->toBe('less')->and(Chance::of(3, 0.0, 0.005))->toBe('same')
            ->and(Chance::of(1000, 1000.0, 0.005))->toBe('same')->and(Chance::of(1200, 1000.0, 0.005))->toBe('more');
    });
});

describe('beds in the night', function (): void {
    it('are written down once, before six, and never again', function (): void {
        ($this->in)(function (): void {
            $owner = StaffMember::query()->oldest()->firstOrFail();

            foreach (['open', 'open', 'open', 'closed'] as $i => $state) {
                Bed::create(['ward_id' => $this->a, 'name' => (string) $i, 'state' => $state, 'state_by' => $owner->id]);
            }

            $p = Patient::create(['file_number' => 900, 'first_name' => 'X', 'last_name' => 'Y', 'birth_date' => '1980-01-01', 'id_kind' => 'none', 'sex' => 'male', 'payer' => 'cash', 'birth_mark' => 'z', 'name_marks' => '{}', 'seconds' => 1, 'registered_by' => $owner->id])->id;
            $s = Stay::create(['number' => 1, 'patient_id' => $p, 'why' => 'x', 'state' => 'in', 'asked_by' => $owner->id, 'asked_at' => now(), 'in_at' => now(), 'key' => (string) str()->uuid()]);
            BedTime::create(['stay_id' => $s->id, 'patient_id' => $p, 'bed_id' => Bed::query()->where('name', '0')->sole()->id, 'from_at' => now(), 'given_by' => $owner->id]);
        });
        $many = fn (): int => ($this->in)(fn (): int => WardNight::query()->count());
        $this->artisan('wards:nights')->assertSuccessful();
        expect($many())->toBe(0);
        $this->travelTo(new DateTimeImmutable('2027-12-15 00:07', new DateTimeZone('Africa/Johannesburg')));
        $this->artisan('wards:nights');
        $this->artisan('wards:nights');
        // Ward B has no beds, so there is nothing to write.
        expect(($this->in)(fn (): array => WardNight::query()->sole()->only(['ward_id', 'day', 'beds', 'shut', 'taken'])))->toBe(['ward_id' => $this->a, 'day' => '2027-12-14', 'beds' => 4, 'shut' => 1, 'taken' => 1])
            ->and(fn () => ($this->in)(fn () => DB::table('ward_nights')->update(['beds' => 9])))->toThrow(QueryException::class);
    });

    it('count only nights that were written down', function (): void {
        ($this->lie)($this->a, 12);
        ($this->in)(function (): void {
            foreach (range(1, 20) as $d) {
                WardNight::create(['ward_id' => $this->a, 'day' => sprintf('2027-11-%02d', $d), 'beds' => 12, 'shut' => 2, 'taken' => 5]);
            }
        });
        expect(($this->page)()['all'])->toMatchArray(['beds' => 50, 'counted' => 20]);
    });
});

it('knows how long people are in the emergency department', function (): void {
    ($this->in)(function (): void {
        $owner = StaffMember::query()->oldest()->firstOrFail();

        foreach (range(1, 11) as $i) {
            $at = Carbon::parse('2027-11-05 10:00');
            Arrival::create(['key' => (string) str()->uuid(), 'number' => $i, 'who' => ['name' => '', 'age' => '', 'sex' => ''], 'what' => 'x', 'way' => 'walk', 'came_at' => $at, 'made_by' => $owner->id, 'with_id' => $owner->id, 'state' => 'over', 'ended_at' => $at->copy()->addMinutes($i * 10), 'ended_by' => $owner->id, 'ended_why' => 'home']);
        }
    });
    expect(($this->page)()['emergency'])->toBe(['now' => ['middle' => 60, 'nine' => 100], 'before' => null]);
});

it('takes goals only from the hospital, and the newest counts', function (): void {
    $goal = fn (mixed $minutes) => at($this, HREP_OWNER, $this->centre)->from('/centre/hospital-report')->post('/centre/hospital-report/goal', ['kind' => 'bed', 'minutes' => $minutes]);
    expect(($this->page)()['goals'])->toBe(['bed' => null, 'going' => null]);
    $goal(0)->assertSessionHasErrors('minutes');
    $goal(60)->assertSessionHas('message.kind', 'done');
    // Without waiting for the numbers to be counted again.
    expect(at($this, HREP_OWNER, $this->centre)->get('/centre/hospital-report?period=month')->viewData('page')['props']['report']['goals']['bed'])->toBe(60);
    $goal('')->assertSessionHas('message.kind', 'done');
    expect(($this->page)()['goals']['bed'])->toBeNull();
});

describe('many hospitals together', function (): void {
    beforeEach(function (): void {
        $this->yes = fn (Centre $c, string $phone, bool $yes = true) => at($this, $phone, $c)->from('/centre/hospital-report')->post('/centre/hospital-report/count', ['yes' => $yes]);
        $this->months = fn (): array => app(HospitalMonths::class)->page();
        $this->hospitals = [[$this->centre, HREP_OWNER]];

        foreach (range(1, 4) as $i) {
            $this->hospitals[] = [openCentre("Hospital {$i}", '082198100'.$i, 'hospital'), '082198100'.$i];
        }
    });

    it('needs an own yes, a whole month and five hospitals', function (): void {
        // The yes for visits is not a yes for beds.
        at($this, HREP_OWNER, $this->centre)->post('/centre/reports/count', ['yes' => true]);
        expect($this->centre->refresh()->hospital_counted_since)->toBeNull();

        foreach ($this->hospitals as [$c, $phone]) {
            ($this->yes)($c, $phone)->assertSessionHas('message.kind', 'done');
            $ward = $c->id === $this->centre->id ? $this->a : ($this->ward)('Main', $c);

            foreach (['2027-12', '2028-01'] as $month) {
                ($this->lie)($ward, 14, ['month' => $month, 'plan' => true], $c);
                ($this->lie)($ward, 3, ['month' => $month, 'born' => '1940-01-01', 'plan' => true], $c);
                ($this->lie)($ward, 3, ['month' => $month], $c);
            }
        }

        $this->travelTo(new DateTimeImmutable('2028-02-02 06:40', new DateTimeZone('Africa/Johannesburg')));
        $this->artisan('reports:watch')->assertSuccessful();
        // Three people leave a hospital only as "some". December had begun before the yes. No night was counted.
        expect(DB::table('hospital_sums')->count())->toBe(5)->and((array) DB::table('hospital_sums')->select(['month', 'people', 'older', 'unplanned', 'nights', 'waited'])->first())->toBe(['month' => '2028-01-01', 'people' => 20, 'older' => 5, 'unplanned' => 5, 'nights' => 0, 'waited' => 20])
            ->and(($this->months)()['months'])->toBe([]);
        $this->travelTo(new DateTimeImmutable('2028-02-03 06:40', new DateTimeZone('Africa/Johannesburg')));
        $this->artisan('reports:watch');
        $this->artisan('reports:watch');
        $t = ($this->months)();
        expect(DB::table('hospital_sums')->count())->toBe(0)->and($t['months'])->toHaveCount(1)->and($t['months'][0])->toMatchArray(['month' => 'Jan 2028', 'hospitals' => 5, 'beds' => null, 'stay' => 2.0, 'bed' => 64, 'unplanned' => 30, 'older' => 30, 'few' => null])->and(json_encode($t))->not->toContain('Hospital 1')
            ->and(fn () => DB::table('hospital_trends')->update(['people' => 1]))->toThrow(QueryException::class);
    });

    it('closes a month with too few hospitals, or when one is most of it', function (): void {
        $sum = fn (string $month, int $people, ?bool $few = true): array => ['for_centre_id' => (string) str()->uuid(), 'month' => $month, 'nights' => $people * 5, 'taken' => $people * 4, 'people' => $people, 'stays' => $people, 'stayed' => $people * 3, 'waited' => $people, 'minutes' => $people * 60, 'unplanned' => 10, 'older' => 10, 'few' => $few, 'made_at' => now()];
        DB::table('hospital_sums')->insert([...array_map(fn (): array => $sum('2027-09-01', 100), range(1, 4)), $sum('2027-10-01', 900), ...array_map(fn (): array => $sum('2027-10-01', 50), range(1, 6)), ...array_map(fn (): array => $sum('2027-11-01', 100), range(1, 6)), ...array_map(fn (): array => $sum('2027-11-01', 100, false), range(1, 2))]);
        expect(app(HospitalMonths::class)->close())->toBe(3);
        $t = ($this->months)();
        // Two hospitals with many infections could be found, so nobody hears how many there are.
        expect($t['months'])->toHaveCount(1)->and($t['shut'])->toBe(2)->and($t['months'][0])->toMatchArray(['hospitals' => 8, 'beds' => 80, 'few' => null, 'writes' => null]);
    });

    it('deletes what lies ready after a no', function (): void {
        ($this->yes)($this->centre, HREP_OWNER);
        ($this->lie)($this->a, 12, ['month' => '2028-01']);
        $this->travelTo(new DateTimeImmutable('2028-02-02 06:40', new DateTimeZone('Africa/Johannesburg')));
        $this->artisan('reports:watch');
        expect(DB::table('hospital_sums')->count())->toBe(1);
        ($this->yes)($this->centre, HREP_OWNER, false);
        expect(DB::table('hospital_sums')->count())->toBe(0)->and($this->centre->refresh()->hospital_counted_since)->toBeNull();
    });
});
