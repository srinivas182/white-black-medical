<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Bills\Payment;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Diary\Visit;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Prices\Service;
use App\Reports\CentreReport;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const REP_OWNER = '0821241001';
const REP_MANAGER = '0821241002';
const REP_MONEY = '0821241003';
const REP_QUALITY = '0821241004';
const REP_NURSE = '0821241005';
const REP_OTHER = '0821241006';

beforeEach(function (): void {
    // A Tuesday. November is the last whole month before.
    $this->travelTo(new DateTimeImmutable('2027-12-14 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', REP_OWNER);
    Update::query()->updateOrCreate(['key' => 'reports'], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    $this->in = function (Closure $work, ?Centre $c = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($c ?? $this->centre)->id, $work);
    };
    ($this->in)(function (): void {
        $this->owner = StaffMember::query()->sole();

        foreach ([[REP_MANAGER, 'practice-manager'], [REP_MONEY, 'centre-finance'], [REP_QUALITY, 'quality-lead'], [REP_NURSE, 'nurse']] as [$phone, $role]) {
            app(Team::class)->invite(Phone::from($phone), "Person {$role}", [$role], $this->owner);
        }

        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
        $this->service = Service::create(['name' => 'Doctor visit', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'standard'])->id;
        $this->rare = Service::create(['name' => 'Rare test', 'kind' => 'test', 'minutes' => 15, 'vat_kind' => 'standard'])->id;
    });
    // Patients of one age and sex. Returns their ids.
    $this->people = fn (int $many, int $age = 30, string $sex = 'female', string $payer = 'cash', ?Centre $c = null): array => ($this->in)(fn (): array => array_map(function () use ($age, $sex, $payer): string {
        $n = (int) Patient::query()->max('file_number') + 1;

        return Patient::create(['file_number' => $n, 'first_name' => "Name{$n}", 'last_name' => 'Hidden', 'birth_date' => Carbon::parse('2027-11-30')->subYears($age)->subDays(5)->toDateString(), 'id_kind' => 'none', 'sex' => $sex, 'payer' => $payer, 'birth_mark' => "b{$n}", 'name_marks' => '{}', 'seconds' => 30, 'registered_by' => StaffMember::query()->oldest()->firstOrFail()->id])->id;
    }, range(1, $many)), $c);
    $this->visits = fn (array $people, string $at, array $more = [], ?Centre $c = null) => ($this->in)(function () use ($people, $at, $more): void {
        foreach ($people as $p) {
            $starts = Carbon::parse($at, 'Africa/Johannesburg');
            Visit::create([...['patient_id' => $p, 'staff_member_id' => StaffMember::query()->oldest()->firstOrFail()->id, 'service_id' => Service::query()->oldest()->oldest('id')->firstOrFail()->id, 'starts_at' => $starts->copy()->utc(), 'ends_at' => $starts->copy()->addMinutes(15)->utc(), 'state' => 'done', 'walk_in' => true, 'arrived_at' => $starts->copy()->utc(), 'inside_at' => $starts->copy()->addMinutes(20)->utc(), 'done_at' => $starts->copy()->addMinutes(32)->utc(), 'key' => (string) Str::uuid(), 'booked_by' => StaffMember::query()->oldest()->firstOrFail()->id], ...$more]);
        }
    }, $c);
    $this->show = function (array $q, string $who = REP_OWNER) {
        Cache::flush();

        return at($this, $who, $this->centre)->get('/centre/reports/show?'.http_build_query($q));
    };
    $this->answer = fn (string $measure, string $split, string $period = 'month', array $filters = []): array => ($this->show)(['measure' => $measure, 'split' => $split, 'period' => $period, 'filters' => $filters])->assertOk()->viewData('page')['props']['answer'];
    $this->row = fn (array $a, string $name): ?array => array_find($a['rows'], fn (array $r): bool => $r['name'] === $name);
});

it('counts the same as counting by hand', function (): void {
    $this->artisan('demo:centre', ['phone' => REP_OTHER, 'name' => 'Many', '--reports' => true])->assertSuccessful();
    $this->centre = Centre::query()->where('name', 'Many')->sole();
    $by = ($this->in)(function (): array {
        $all = Visit::query()->get()->map(fn (Visit $v): array => ['p' => $v->patient_id, 's' => $v->state->value, 'at' => $v->starts_at->copy()->setTimezone('Africa/Johannesburg'), 'w' => $v->inside_at === null || $v->arrived_at === null ? null : $v->arrived_at->diffInSeconds($v->inside_at) / 60]);
        $month = $all->filter(fn (array $v): bool => $v['at']->format('Y-m') === '2027-11');
        $quarter = $all->filter(fn (array $v): bool => $v['at']->toDateString() >= '2027-09-01' && $v['at']->toDateString() <= '2027-11-30');
        $born = Patient::query()->get()->mapWithKeys(fn (Patient $p): array => [$p->id => $p->birth_date]);

        return [
            'monday' => $month->filter(fn (array $v): bool => $v['s'] === 'done' && $v['at']->isMonday()), 'done' => $month->where('s', 'done'), 'wait' => $month->whereNotNull('w')->avg('w'),
            'old' => $quarter->filter(fn (array $v): bool => $v['s'] === 'done' && Carbon::parse($born[$v['p']])->diffInYears(Carbon::parse('2027-11-30')) >= 65)->count(),
            'missed' => 100 * $month->where('s', 'missed')->count() / $month->whereIn('s', ['done', 'missed'])->count(),
            'paid' => (int) Payment::query()->whereBetween('day', ['2027-11-01', '2027-11-30'])->sum('amount_cents'),
        ];
    });
    $this->show = function (array $q) {
        Cache::flush();

        return at($this, REP_OTHER, $this->centre)->get('/centre/reports/show?'.http_build_query($q));
    };
    $five = fn (int|float $n): int => (int) round($n / 5) * 5;
    $visits = ($this->answer)('visits', 'weekday');
    expect($visits['total'])->toBe($five($by['done']->count()))->and(($this->row)($visits, 'Monday')['now'])->toBe($five($by['monday']->count()))
        ->and(($this->answer)('people', 'weekday')['total'])->toBe($five($by['done']->unique('p')->count()))
        ->and(($this->answer)('wait', 'weekday')['total'])->toBe((int) round($by['wait']))
        ->and(($this->answer)('missedShare', 'weekday')['total'])->toBe($five($by['missed']))
        ->and(($this->row)(($this->answer)('visits', 'age', 'quarter'), '65 and older')['now'])->toBe($five($by['old']))
        ->and(($this->answer)('received', 'way')['total'])->toBe((int) round($by['paid'] / 10_000) * 10_000);

    // Every block with every split and every period gives an answer, and never a name of a patient.
    $rules = json_decode((string) file_get_contents(base_path('../../packages/domain/reports.json')), true);
    $asked = 0;

    foreach ($rules['measures'] as $m) {
        foreach ($m['splits'] as $s) {
            $page = ($this->show)(['measure' => $m['key'], 'split' => $s, 'period' => in_array($s, ['month', 'week'], true) ? 'quarter' : 'month'])->assertOk();
            expect(json_encode($page->viewData('page')['props']['answer']))->not->toContain('Khumalo');
            $asked++;
        }
    }

    expect($asked)->toBeGreaterThan(80);
});

it('hides groups under ten patients, on the page, in the sum and in the file', function (): void {
    ($this->visits)(($this->people)(24, 30), '2027-11-02 09:00');
    ($this->visits)(($this->people)(12, 50), '2027-11-03 09:00');
    ($this->visits)($few = ($this->people)(3, 70), '2027-11-04 09:00', ['service_id' => $this->rare]);
    // One patient who comes twelve times is still one patient.
    foreach (range(1, 12) as $i) {
        ($this->visits)([$few[0]], '2027-11-0'.($i % 5 + 4).' 1'.($i % 6).':00', ['service_id' => $this->rare]);
    }

    $ages = ($this->answer)('visits', 'age');
    // 39 different patients, 51 visits. The three old ones are hidden, and the next smallest group with them.
    expect($ages['total'])->toBe(50)->and(($this->row)($ages, '65 and older'))->toMatchArray(['now' => null, 'hidden' => true])->and(($this->row)($ages, '40 to 64')['hidden'])->toBeTrue()
        ->and(($this->row)($ages, '18 to 39')['now'])->toBe(25)->and(($this->row)($ages, 'Under 5'))->toMatchArray(['now' => 0, 'hidden' => false]);
    // That somebody had the rare test does not show either.
    $services = ($this->answer)('visits', 'service');
    expect($services['rows'])->toBe([])->and($services['small'])->toBe(2)->and(json_encode($services))->not->toContain('Rare');
    $file = at($this, REP_OWNER, $this->centre)->get('/centre/reports/file?measure=visits&split=age&period=month')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    expect((string) $file->getContent())->toContain('"65 and older","too few"')->toContain('"18 to 39","25"')->toContain('"All","50"')->not->toContain('Name1')->not->toContain('"15"');
});

it('does not tell by a filter what it hides', function (): void {
    // 40 women and 4 men: with the filter "women" the men could be worked out.
    ($this->visits)(($this->people)(40, 30, 'female'), '2027-11-02 09:00');
    ($this->visits)(($this->people)(4, 30, 'male'), '2027-11-02 09:00');
    expect(($this->answer)('visits', 'weekday')['total'])->toBe(45);
    $women = ($this->answer)('visits', 'weekday', 'month', ['sex' => 'female']);
    expect($women['total'])->toBeNull()->and(($this->row)($women, 'Tuesday')['hidden'])->toBeTrue();
    expect(($this->answer)('visits', 'weekday', 'month', ['sex' => 'male'])['total'])->toBeNull();
    // With two filters each one is also turned around alone.
    expect(($this->answer)('visits', 'weekday', 'month', ['sex' => 'female', 'age' => '18'])['total'])->toBeNull();
    // Six more men on another day: ten in all, so the sum may be shown. But still four on Tuesday.
    ($this->visits)(($this->people)(6, 30, 'male'), '2027-11-03 09:00');
    $women = ($this->answer)('visits', 'weekday', 'month', ['sex' => 'female']);
    expect($women['total'])->toBe(40)->and(($this->row)($women, 'Tuesday')['hidden'])->toBeTrue()->and(($this->row)($women, 'Wednesday')['hidden'])->toBeTrue();
    // Ten more on Tuesday, and ten on Wednesday: now both sides can be shown.
    ($this->visits)(($this->people)(10, 30, 'male'), '2027-11-02 09:00');
    ($this->visits)(($this->people)(10, 30, 'male'), '2027-11-03 09:00');
    expect(($this->answer)('visits', 'weekday', 'month', ['sex' => 'female'])['total'])->toBe(40)->and(($this->answer)('visits', 'weekday', 'month', ['sex' => 'male'])['total'])->toBe(30);
});

it('takes only questions from safe blocks', function (): void {
    $no = fn (array $q) => ($this->show)($q)->assertSessionHas('message.kind', 'stopped');
    $no(['measure' => 'names', 'split' => 'age', 'period' => 'month']);
    $no(['measure' => 'visits', 'split' => "age'); drop table visits", 'period' => 'month']);
    $no(['measure' => 'messages', 'split' => 'age', 'period' => 'month']);
    // Days that still go on, for a question about who the patients are.
    $no(['measure' => 'visits', 'split' => 'age', 'period' => 'now']);
    $no(['measure' => 'visits', 'split' => 'weekday', 'period' => 'now', 'filters' => ['sex' => 'female']]);
    $no(['measure' => 'visits', 'split' => 'weekday', 'period' => 'month', 'filters' => ['patient' => 'x']]);
    $no(['measure' => 'visits', 'split' => 'weekday', 'period' => 'month', 'filters' => ['service' => 'x']]);
    $no(['measure' => 'visits', 'split' => 'weekday', 'period' => 'month', 'filters' => ['sex' => 'female', 'age' => '18', 'payer' => 'cash']]);
    ($this->show)(['measure' => 'visits', 'split' => 'weekday', 'period' => 'now'])->assertOk();
});

it('shows each role what it may know', function (): void {
    at($this, REP_NURSE, $this->centre)->get('/centre/reports')->assertForbidden();
    $keys = fn (string $who): array => array_column(at($this, $who, $this->centre)->get('/centre/reports/show')->assertOk()->viewData('page')['props']['blocks']['measures'], 'key');
    expect($keys(REP_QUALITY))->toContain('visits')->not->toContain('billed')->not->toContain('messages')->and($keys(REP_MONEY))->toContain('received')->not->toContain('messages');
    ($this->show)(['measure' => 'received', 'split' => 'month', 'period' => 'year'], REP_QUALITY)->assertSessionHas('message.kind', 'stopped');
    at($this, REP_QUALITY, $this->centre)->get('/centre/reports/file?measure=received&split=month&period=year')->assertSessionHas('message.kind', 'stopped');
    // How a colleague works is for owner and practice manager only.
    ($this->show)(['measure' => 'visits', 'split' => 'person', 'period' => 'month'], REP_MONEY)->assertSessionHas('message.kind', 'stopped');
    ($this->show)(['measure' => 'visits', 'split' => 'person', 'period' => 'month'], REP_MANAGER)->assertOk();
    // The switch.
    Update::query()->where('key', 'reports')->update(['state' => 'back']);
    app()->forgetScopedInstances();
    at($this, REP_OWNER, $this->centre)->get('/centre/reports')->assertNotFound();
});

it('saves a question, shares it by role, and tells when it is ready', function (): void {
    $save = fn (string $who, array $more = []) => at($this, $who, $this->centre)->post('/centre/reports', [...['name' => 'Money by month', 'question' => ['measure' => 'received', 'split' => 'month', 'period' => 'year', 'filters' => []], 'roles' => ['centre-finance', 'quality-lead'], 'every' => 'month'], ...$more]);
    $save(REP_OWNER)->assertSessionHas('message.kind', 'done');
    $report = ($this->in)(fn () => CentreReport::query()->sole());
    $list = fn (string $who): array => array_column(at($this, $who, $this->centre)->get('/centre/reports')->viewData('page')['props']['saved'], 'name');
    // Shared with the quality lead, who may not see money: it does not show there.
    expect($list(REP_OWNER))->toBe(['Money by month'])->and($list(REP_MONEY))->toBe(['Money by month'])->and($list(REP_QUALITY))->toBe([])->and($list(REP_MANAGER))->toBe([]);
    at($this, REP_QUALITY, $this->centre)->get("/centre/reports/show?id={$report->id}")->assertNotFound();
    at($this, REP_MONEY, $this->centre)->put("/centre/reports/{$report->id}", ['name' => 'Mine now', 'question' => $report->question, 'roles' => [], 'every' => 'never'])->assertSessionHas('message.kind', 'stopped');
    at($this, REP_MONEY, $this->centre)->delete("/centre/reports/{$report->id}")->assertSessionHas('message.kind', 'stopped');
    $save(REP_OWNER, ['roles' => ['nurse']])->assertSessionHas('message.kind', 'stopped');
    $save(REP_QUALITY)->assertSessionHas('message.kind', 'stopped');
    // The name can hold anything a person types, so it is locked.
    expect(DB::connection('pgsql')->transaction(fn () => ($this->in)(fn () => DB::table('centre_reports')->value('name'))))->not->toContain('Money');

    $told = fn (): int => ($this->in)(fn (): int => CentreMessage::query()->where('template', 'report_ready')->count());
    $this->artisan('reports:watch')->assertSuccessful();
    expect($told())->toBe(0);
    $this->travelTo(new DateTimeImmutable('2028-01-01 07:00', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('reports:watch')->assertSuccessful();
    $this->artisan('reports:watch')->assertSuccessful();
    expect($told())->toBe(2)->and(($this->in)(fn () => json_encode(CentreMessage::query()->where('template', 'report_ready')->firstOrFail()->values)))->not->toContain('Money');
    at($this, REP_OWNER, $this->centre)->delete("/centre/reports/{$report->id}")->assertSessionHas('message.kind', 'done');
});

it('writes down who opened, printed and took a report', function (): void {
    ($this->show)(['measure' => 'visits', 'split' => 'age', 'period' => 'month'], REP_QUALITY)->assertOk();
    at($this, REP_QUALITY, $this->centre)->get('/centre/reports/file?measure=visits&split=age&period=month')->assertOk();
    at($this, REP_QUALITY, $this->centre)->postJson('/centre/reports/printed', ['measure' => 'visits', 'split' => 'age', 'period' => 'month'])->assertNoContent();
    expect(($this->in)(fn () => Activity::query()->where('action', 'like', 'report.%')->orderBy('id')->get()->map(fn (Activity $a): array => [$a->action, $a->actor])->all()))->toBe([['report.opened', 'Person quality-lead'], ['report.taken', 'Person quality-lead'], ['report.printed', 'Person quality-lead']]);
});

it('keeps a sum out of the file', function (): void {
    ($this->in)(fn () => Service::query()->whereKey($this->service)->update(['name' => '=HYPERLINK("x")']));
    ($this->visits)(($this->people)(12), '2027-11-02 09:00');
    expect((string) at($this, REP_OWNER, $this->centre)->get('/centre/reports/file?measure=visits&split=service&period=month')->getContent())->toContain("\"'=HYPERLINK(\"\"x\"\")\",\"10\"");
});

it('counts by the clock of the country', function (): void {
    // Half past midnight on Wednesday here is still Tuesday in London.
    ($this->visits)(($this->people)(12), '2027-11-03 00:30');
    ($this->visits)(($this->people)(11), '2027-11-30 23:30');
    $a = ($this->answer)('visits', 'weekday');
    expect(($this->row)($a, 'Wednesday')['now'])->toBe(10)->and(($this->row)($a, 'Tuesday')['now'])->toBe(10)->and($a['total'])->toBe(25);
});

it('gives HQ only months over many centres, and forgets the single ones', function (): void {
    hqMember('hq-data-analyst', '0820000011');
    hqMember('hq-finance', '0820000012');
    at($this, '0820000012')->get('/hq/trends')->assertForbidden();
    $trends = fn (): array => at($this, '0820000011')->get('/hq/trends')->assertOk()->viewData('page')['props']['trends'];
    at($this, REP_MANAGER, $this->centre)->post('/centre/reports/count', ['yes' => true])->assertForbidden();
    at($this, REP_OWNER, $this->centre)->post('/centre/reports/count', ['yes' => true])->assertSessionHas('message.kind', 'done');
    $others = [];

    foreach (range(1, 4) as $i) {
        $others[] = $c = openCentre("Clinic {$i}", '082124200'.$i);
        ($this->in)(fn () => Service::create(['name' => 'Visit', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'standard']), $c);
        at($this, '082124200'.$i, $c)->post('/centre/reports/count', ['yes' => true]);
    }

    // The yes came on 14 December, so January is the first whole month.
    foreach ([$this->centre, ...$others] as $c) {
        ($this->visits)(($this->people)(20, 30, 'female', 'cash', $c), '2027-12-20 09:00', [], $c);
        ($this->visits)([...($this->people)(15, 30, 'female', 'cash', $c), ...($this->people)(12, 50, 'female', 'cash', $c), ...($this->people)(4, 70, 'female', 'cash', $c)], '2028-01-11 09:00', [], $c);
    }

    $this->travelTo(new DateTimeImmutable('2028-02-02 06:40', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('reports:watch')->assertSuccessful();
    // Four old patients of a centre never leave it.
    expect(DB::table('hq_sums')->where(['cut' => 'age', 'part' => '65'])->count())->toBe(0)->and(DB::table('hq_sums')->where('cut', 'all')->count())->toBe(5)
        ->and(DB::table('hq_sums')->where('month', '<', '2028-01-01')->count())->toBe(0)->and($trends()['last'])->toBeNull();
    $this->travelTo(new DateTimeImmutable('2028-02-03 06:40', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('reports:watch')->assertSuccessful();
    $this->artisan('reports:watch')->assertSuccessful();
    expect(DB::table('hq_sums')->count())->toBe(0)->and($t = $trends())->toMatchArray(['taking' => 5, 'all' => 5])->and($t['last'])->toMatchArray(['month' => 'January 2028', 'centres' => 5, 'visits' => 160, 'missed' => 0, 'wait' => 20])
        ->and($t['ages'][2])->toMatchArray(['name' => '18 to 39', 'visits' => 80])->and($t['ages'][4]['visits'])->toBeNull()->and(json_encode($t))->not->toContain('Clinic');
    expect(at($this, REP_OWNER, $this->centre)->get('/centre/reports')->viewData('page')['props']['counted']['others'])->toMatchArray(['month' => 'January 2028', 'wait' => 20]);

    // A no deletes what lies ready.
    ($this->visits)(($this->people)(15), '2028-02-02 09:00');
    $this->travelTo(new DateTimeImmutable('2028-02-10 06:40', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('reports:watch');
    expect(DB::table('hq_sums')->where('for_centre_id', $this->centre->id)->count())->toBeGreaterThan(0);
    at($this, REP_OWNER, $this->centre)->post('/centre/reports/count', ['yes' => false]);
    expect(DB::table('hq_sums')->where('for_centre_id', $this->centre->id)->count())->toBe(0);
});

it('closes a month when one centre is most of it or too few take part', function (): void {
    $sum = fn (int $visits, string $cut = 'all', string $part = '', ?string $id = null): array => ['for_centre_id' => $id ?? (string) Str::uuid(), 'month' => '2027-11-01', 'cut' => $cut, 'part' => $part, 'people' => $visits, 'visits' => $visits, 'missed' => 0, 'waited' => 0, 'minutes' => 0, 'made_at' => now()];
    // One big centre and five small ones. Monday is fine, Tuesday has too few centres, Wednesday is the smallest open one.
    DB::table('hq_sums')->insert([$sum(900), ...array_map(fn (): array => $sum(50), range(1, 5)), ...array_map(fn (): array => $sum(100, 'weekday', '1'), range(1, 6)), ...array_map(fn (): array => $sum(100, 'weekday', '2'), range(1, 4)), ...array_map(fn (): array => $sum(30, 'weekday', '3'), range(1, 5))]);
    $this->artisan('reports:watch')->assertSuccessful();
    $rows = DB::table('hq_trends')->get()->keyBy(fn (object $r): string => $r->cut.$r->part);
    expect($rows['all']->visits)->toBeNull()->and($rows['all']->centres)->toBe(0)->and($rows['weekday1']->visits)->toBe(600)->and($rows['weekday2']->visits)->toBeNull()->and($rows['weekday3']->visits)->toBeNull();
});

it('writes a month for HQ once and for good', function (): void {
    $this->artisan('demo:trends')->assertSuccessful();
    DB::table('hq_trends')->update(['visits' => 1]);
})->throws(QueryException::class);

it('never shows reports of another centre', function (): void {
    at($this, REP_OWNER, $this->centre)->post('/centre/reports', ['name' => 'Mine', 'question' => ['measure' => 'visits', 'split' => 'month', 'period' => 'year'], 'roles' => [], 'every' => 'never'])->assertSessionHas('message.kind', 'done');
    $id = ($this->in)(fn () => CentreReport::query()->sole()->id);
    $other = openCentre('Sunset', REP_OTHER);
    at($this, REP_OTHER, $other)->get("/centre/reports/show?id={$id}")->assertNotFound();
    at($this, REP_OTHER, $other)->delete("/centre/reports/{$id}")->assertNotFound();
});
