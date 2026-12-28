<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Demo\DemoBench;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Lab\LabBench;
use App\Lab\LabSetup;
use App\Lab\LabWork;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Plain\PlainTest;
use App\Plain\ResultLetter;
use App\Refusal;
use App\ResultWatch\ResultMeasure;
use App\ResultWatch\ResultWatch;
use App\ResultWatch\ResultWatchReport;
use App\Tenancy\CentreContext;
use App\TestWords\ReaderDesk;
use App\TestWords\TestTextRead;
use App\TestWords\TestWordDesk;
use App\TestWords\WordReader;
use App\Updates\Update;
use App\Updates\UpdateDesk;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    // A Wednesday.
    $this->travelTo(new DateTimeImmutable('2027-09-08 08:00', new DateTimeZone('Africa/Johannesburg')));
    config(['platform.demo' => false]);
    $this->hq = function (string $role = 'hq-super-admin', string $phone = '0820000001'): object {
        Account::forPhone(Phone::from($phone));
        HqMember::query()->where('role', $role)->exists() || hqMember($role, $phone);

        return at($this, $phone);
    };
    $this->props = fn (TestResponse $r): array => $r->assertOk()->viewData('page')['props'];
    $this->page = fn (): array => ($this->props)(($this->hq)()->get('/hq/results'))['page'];
    $this->turn = function (array $keys, string $state = 'done', int $percent = 100, array $first = []): void {
        array_map(fn (string $k) => Update::query()->updateOrCreate(['key' => $k], ['state' => $state, 'percent' => $percent, 'first' => $first, 'started_at' => now(), 'step_at' => now()]), $keys);
        app()->forgetScopedInstances();
    };
    $this->in = function (Centre $c, Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($c->id, $work);
    };
    /** Numbers of last night, as they would come from many centres. */
    $this->looks = function (array $numbers): void {
        DB::table('result_looks')->upsert([['day' => now()->toDateString(), 'numbers' => json_encode(array_map(fn (array $n): array => array_combine(['centres', 'of', 'bad'], $n), $numbers)), 'counted_at' => now()]], ['day'], ['numbers', 'counted_at']);
        app()->forgetScopedInstances();
    };
    $this->limit = fn (string $key, ?string $value, string $source = 'Meeting of 1 September') => ($this->hq)()->post('/hq/results', ['key' => $key, 'value' => $value, 'source' => $source]);
    $this->verdict = fn (string $key): array => collect(($this->page)()['looks'])->firstWhere('key', $key);
    /** A centre with its own laboratory, a doctor, and one result that is out. */
    $this->lab = function (int $n): array {
        $centre = openCentre("Lab {$n}", "08215800{$n}0", 'hospital');

        return ($this->in)($centre, function () use ($centre, $n): array {
            $owner = StaffMember::query()->oldest()->firstOrFail();
            $owner->update(['status' => 'active', 'roles' => [...$owner->roles, 'doctor-and-solo-gp']]);
            $tech = app(Team::class)->invite(Phone::from("08215800{$n}1"), 'Tech', ['lab-technologist'], $owner);
            $tech->update(['status' => 'active']);
            $p = app(PatientBook::class)->register(new PatientDetails('Lerato', 'Khumalo', '1980-04-15', 'female', 'none', null, null, 'cash', null), [], 1, $owner);
            $setup = app(LabSetup::class);
            $za = Country::of('ZA');
            $test = $setup->test(null, ['lab_id' => $setup->place(null, 'Ours', true, '', true, $owner)->id, 'name' => 'Potassium', 'tube' => 'gold', 'keep' => 'room', 'hours' => null, 'prepare' => '', 'alone' => false, 'active' => true, 'careful' => false], $za, $owner);
            // Invented numbers, only for this test.
            $setup->parts($test, [['name' => 'Potassium', 'unit' => 'mmol/l', 'kind' => 'number', 'least' => '', 'most' => '', 'ranges' => [['sex' => 'any', 'from' => 0, 'to' => null, 'low' => '3.5', 'high' => '5.1', 'callLow' => '2.5', 'callHigh' => '6.5']]]], 60, null, $za, $owner);
            PlainTest::query()->create(['test_id' => $test->id, 'about' => 'x', 'parts' => [], 'written_by' => $owner->id, 'text_key' => 'potassium', 'part_keys' => [$test->refresh()->parts[0]['key'] => 'potassium']]);
            $out = function (string $value) use ($p, $test, $centre, $owner, $tech): LabWork {
                $w = app(DemoBench::class)->tube($p, $test, 30, false, $centre, $owner);
                app(LabBench::class)->type($w, [$test->parts[0]['key'] => $value], '', '', false, 0, $tech);

                return app(LabBench::class)->release($w->refresh(), [], 1, $centre, $owner);
            };

            return ['centre' => $centre, 'owner' => $owner, 'out' => $out];
        });
    };
    $this->letter = fn (LabWork $w, StaffMember $by, array $more = []): ResultLetter => tap(new ResultLetter(['work_id' => $w->id, 'result_id' => $w->released_id, 'head' => 'well', 'next' => 'none', 'lang' => 'en', 'shown_by' => $by->id]), fn (ResultLetter $l) => $l->forceFill($more)->save());
    $this->measure = function (): void {
        app()->forgetScopedInstances();
        app(ResultMeasure::class)->run();
        app()->forgetScopedInstances();
    };
    /** Our words about potassium get a signature. */
    $this->sign = function (string $about = ''): string {
        $desk = app(TestWordDesk::class);
        WordReader::query()->exists() || app(ReaderDesk::class)->invite('doctor', 'Naledi Mokoena', 'MP 0000001', '', 'HQ');
        $now = $desk->all()['potassium'];
        $mark = $about === '' ? $now['mark'] : $desk->write('potassium', $about, $now['why'], $now['next']['mark'] ?? $now['mark'], 'HQ');
        $desk->answer('potassium', 'yes', '', $mark, WordReader::query()->firstOrFail());

        return $mark;
    };
});

it('counts centre by centre, and only sums leave a centre', function (): void {
    ($this->turn)(['laboratory', 'lab-results', 'plain-results', 'test-words']);
    $mark = ($this->sign)();
    [$a, $b] = [($this->lab)(1), ($this->lab)(2)];
    ($this->in)($a['centre'], function () use ($a): void {
        ($this->letter)($a['out']('4.2'), $a['owner'], ['opened_at' => now()]);
        ($this->letter)($a['out']('4.3'), $a['owner'], ['asked_at' => now()->subHours(30), 'opened_at' => now()->subHours(31)]);
        // It cannot wait, and nobody has called.
        $a['out']('7.1')->update(['released_at' => now()->subHours(3)]);
    });
    ($this->in)($b['centre'], fn () => ($this->letter)($b['out']('4.4'), $b['owner'], ['created_at' => now()->subDays(6)]));
    ($this->measure)();
    $all = DB::table('result_weeks')->where('text_key', 'all')->orderBy('week')->get();
    expect($all->map(fn (object $w): array => [$w->week, $w->centres, $w->shown, $w->opened, json_decode($w->waits)])->all())->toBe([['2027-08-30', 1, 1, 0, [0, 0, 0, 0]], ['2027-09-06', 1, 2, 2, [0, 0, 1, 0]]])
        ->and(DB::table('result_weeks')->where(['text_key' => 'potassium', 'mark' => $mark])->sum('shown'))->toEqual(3);
    $n = json_decode(DB::table('result_looks')->sole()->numbers, true);
    expect($n['call'])->toEqual(['centres' => 1, 'of' => 1, 'bad' => 1])->and($n['open'])->toEqual(['centres' => 1, 'of' => 1, 'bad' => 1])->and($n['wait'])->toEqual(['centres' => 1, 'of' => 1, 'bad' => 1])->and($n['stuck']['of'])->toBe(2);
    $rows = json_encode([DB::table('result_weeks')->get(), DB::table('result_looks')->get(), DB::table('result_needs')->get()]);
    expect($rows)->not->toContain('Khumalo')->not->toContain('7.1');
    // Twice in one night counts once.
    ($this->measure)();
    expect(DB::table('result_weeks')->where('text_key', 'all')->sum('shown'))->toEqual(3);
});

it('hides numbers that only a few centres made, and still says if it is too much', function (): void {
    ($this->limit)('call', '5')->assertSessionHas('message.kind', 'done');
    ($this->looks)(['call' => [2, 40, 10]]);
    expect(($this->verdict)('call'))->toMatchArray(['verdict' => 'bad', 'value' => null, 'of' => null]);
    ($this->looks)(['call' => [9, 40, 10]]);
    expect(($this->verdict)('call'))->toMatchArray(['verdict' => 'bad', 'value' => 25.0, 'of' => 40]);
    ($this->looks)(['call' => [9, 29, 10]]);
    expect(($this->verdict)('call')['verdict'])->toBe('few');
    // Exactly the limit is not more than the limit.
    ($this->looks)(['call' => [9, 40, 2]]);
    expect(($this->verdict)('call')['verdict'])->toBe('good');
    DB::table('result_weeks')->insert(['week' => '2027-09-06', 'text_key' => 'all', 'centres' => 4, 'shown' => 77, 'opened' => 5, 'asked' => 0, 'waits' => '[0,0,0,0]', 'counted_at' => now()]);
    $w = ($this->page)()['weeks'];
    expect(array_sum($w['shown']))->toBe(0)->and($w['hidden'])->toBe(1);
});

it('lets nobody but the owner of the limits write them, and keeps every one', function (): void {
    ($this->limit)('call', '5', 'x')->assertSessionHasErrors('source');
    ($this->limit)('call', '101')->assertSessionHasErrors('value');
    ($this->limit)('blood', '5')->assertSessionHasErrors('key');
    ($this->limit)('call', null)->assertSessionHas('message.kind', 'stopped');
    ($this->limit)('call', '0')->assertSessionHas('message.kind', 'done');
    ($this->limit)('call', '5')->assertSessionHas('message.kind', 'done');
    ($this->limit)('call', null)->assertSessionHas('message.kind', 'done');
    expect(($this->verdict)('call'))->toMatchArray(['verdict' => 'none', 'limit' => null])->and(DB::table('result_limits')->orderBy('id')->pluck('value')->all())->toBe([0, 5, null]);
    expect(fn () => DB::transaction(fn () => DB::table('result_limits')->update(['value' => 9])))->toThrow(QueryException::class);
    ($this->hq)('hq-onboarding-and-training', '0820000002')->get('/hq/results')->assertOk();
    ($this->hq)('hq-onboarding-and-training', '0820000002')->post('/hq/results', ['key' => 'call', 'value' => '5', 'source' => 'Meeting'])->assertForbidden();
    ($this->hq)('hq-finance', '0820000003')->get('/hq/results')->assertForbidden();
});

it('gives results to more centres only with limits, fresh numbers and nothing bad', function (): void {
    $centre = openCentre('Sunrise', '0821580090', 'hospital');
    ($this->turn)(['lab-results', 'day-list'], 'running', 0, [$centre->id]);
    $stops = fn (string $key): ?string => app(ResultWatch::class)->stops($key);
    expect($stops('day-list'))->toBeNull()->and($stops('laboratory'))->toBeNull()->and($stops('lab-results'))->toContain('not counted');
    ($this->looks)(['call' => [9, 90, 1], 'read' => [9, 90, 2]]);
    expect($stops('lab-results'))->toContain('what is too much');
    ($this->limit)('call', '5');
    ($this->limit)('read', '10');
    expect($stops('lab-results'))->toBeNull();
    ($this->looks)(['call' => [9, 90, 9], 'read' => [9, 90, 2]]);
    expect($stops('lab-results'))->toContain('told too late');
    ($this->looks)(['call' => [9, 90, 1], 'read' => [9, 90, 2]]);
    $this->travel(49)->hours();
    expect($stops('lab-results'))->toContain('not counted');
    // The same words stand where a person gives the next step.
    $row = Update::query()->findOrFail('lab-results');
    DB::table('update_counts')->insert(['update_key' => 'lab-results', 'step' => $row->step, 'hour' => now(), 'with_it' => true, 'pages' => 900]);
    expect(fn () => app(UpdateDesk::class)->next('lab-results', HqMember::query()->firstOrFail()))->toThrow(Refusal::class, 'not counted');
});

it('pauses by itself when a number is bad, never takes a result away, and lets a person go on', function (): void {
    $centre = openCentre('Sunrise', '0821580090', 'hospital');
    ($this->limit)('call', '5');
    ($this->turn)(['lab-results', 'plain-results'], 'running', 10, [$centre->id]);
    $this->travel(1)->hours();
    ($this->looks)(['call' => [9, 90, 20]]);
    expect(app(UpdateDesk::class)->watch())->toBe(['lab-results is paused']);
    $row = Update::query()->findOrFail('lab-results');
    expect($row->state)->toBe('paused')->and($row->why)->toContain('told too late')->and(Update::query()->findOrFail('plain-results')->state)->toBe('running');
    $this->travel(1)->minutes();
    app(UpdateDesk::class)->goOn('lab-results', 'We called the two centres', HqMember::query()->firstOrFail());
    app()->forgetScopedInstances();
    expect(app(UpdateDesk::class)->watch())->toBe([]);
    // The next night it is still bad.
    $this->travel(1)->days();
    ($this->looks)(['call' => [9, 90, 20]]);
    expect(app(UpdateDesk::class)->watch())->toBe(['lab-results is paused']);
});

it('says what holds a centre back', function (): void {
    $a = ($this->lab)(1)['centre'];
    $b = openCentre('Empty', '0821580080', 'hospital');
    ($this->turn)(['laboratory', 'lab-results', 'plain-results', 'signing']);
    ($this->measure)();
    $needs = DB::table('result_needs')->pluck('needs', 'for_centre_id')->map(fn (string $n): array => json_decode($n));
    expect($needs[$a->id])->toBe([])->and($needs[$b->id])->toBe(['no_lab', 'no_own', 'one_only', 'no_doctor', 'no_words']);
    ($this->in)($a, function (): void {
        StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => in_array('lab-technologist', $m->roles, true))->update(['status' => 'stopped']);
    });
    ($this->measure)();
    $page = ($this->page)();
    $f = collect($page['functions'])->keyBy('key');
    expect($f['lab-results'])->toMatchArray(['has' => 2, 'of' => 2, 'ready' => 0, 'state' => 'done', 'stops' => null])->and($f['plain-results']['ready'])->toBe(1)
        // Without an own laboratory nobody has to be called.
        ->and($page['held'])->toBe([['id' => $a->id, 'name' => 'Lab 1', 'needs' => ['one_only']]]);
});

it('keeps the signed words for patients until a doctor has signed the new ones', function (): void {
    $old = ($this->sign)();
    $desk = app(TestWordDesk::class);
    $t = $desk->all()['potassium'];
    ($this->hq)()->post('/hq/test-words/potassium', ['about' => 'New and shorter words.', 'why' => $t['why'], 'mark' => $old])->assertSessionHasErrors('old');
    ($this->hq)()->post('/hq/test-words/potassium', ['about' => 'New and shorter words.', 'why' => $t['why'], 'mark' => $old, 'old' => 'stay'])->assertSessionHas('message.kind', 'done');
    $now = $desk->all()['potassium'];
    expect($now)->toMatchArray(['state' => 'signed', 'mark' => $old, 'about' => $t['about']])->and($now['next']['about'])->toBe('New and shorter words.')->and($desk->open()['potassium']['about'])->toBe($t['about']);
    // A no to the draft takes nothing from the patients.
    $desk->answer('potassium', 'no', 'Too short', $now['next']['mark'], WordReader::query()->firstOrFail());
    expect($desk->all()['potassium'])->toMatchArray(['state' => 'signed', 'mark' => $old])->and($desk->all()['potassium']['next']['asked'])->toBe('Too short');
    $this->travel(1)->minutes();
    $new = ($this->sign)('These words are better now.');
    expect($desk->all()['potassium'])->toMatchArray(['state' => 'signed', 'mark' => $new, 'next' => null]);
    // Taken back: the older signed words do not come up again.
    $this->travel(1)->minutes();
    $desk->back('potassium', 'Wrong', $new, 'HQ');
    expect($desk->all()['potassium']['state'])->toBe('asked')->and($desk->open())->not->toHaveKey('potassium');
});

it('takes wrong words away at once, before anybody signs new ones', function (): void {
    $old = ($this->sign)();
    $t = app(TestWordDesk::class)->all()['potassium'];
    ($this->hq)()->post('/hq/test-words/potassium', ['about' => 'New and right words.', 'why' => $t['why'], 'mark' => $old, 'old' => 'wrong'])->assertSessionHas('message.kind', 'done');
    expect(app(TestWordDesk::class)->all()['potassium'])->toMatchArray(['state' => 'wait', 'about' => 'New and right words.', 'next' => null])->and(TestTextRead::query()->where('answer', 'back')->count())->toBe(1);
});

it('compares new words with the ones before them, only from enough centres', function (): void {
    $old = ($this->sign)();
    $this->travel(1)->minutes();
    $new = ($this->sign)('These words are better now.');
    $row = fn (string $mark, string $week, int $centres, int $opened): array => ['week' => $week, 'text_key' => 'potassium', 'mark' => $mark, 'centres' => $centres, 'shown' => $opened, 'opened' => $opened, 'asked' => 0, 'waits' => '[0,0,0,0]', 'counted_at' => now()];
    DB::table('result_weeks')->insert([$row($old, '2027-08-23', 8, 200), $row($old, '2027-08-30', 2, 50), $row($new, '2027-09-06', 8, 150)]);

    foreach (range(1, 9) as $i) {
        DB::table('test_text_stucks')->insert(['id' => (string) str()->uuid7(), 'text_key' => 'potassium', 'mark' => $i < 9 ? $old : $new, 'lang' => 'en', 'why' => 'word', 'print' => hash('sha256', "p{$i}"), 'created_at' => now()]);
    }

    expect(app(ResultWatchReport::class)->compare(['potassium' => $new, 'sodium' => 'x']))->toBe(['potassium' => ['now' => ['opened' => 150, 'stuck' => 1], 'before' => ['opened' => 200, 'stuck' => 8]]]);
    expect(($this->page)()['texts'])->toBe([['key' => 'potassium', 'title' => 'Potassium', 'opened' => 150, 'asked' => 0, 'stuck' => 1]]);
});
