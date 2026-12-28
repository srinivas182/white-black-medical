<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Teaching\LessonStep;
use App\Teaching\TeachRules;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

const TEACH_OWNER = '0821590001';
const TEACH_DOCTOR = '0821590002';
const TEACH_NURSE = '0821590003';
const TEACH_DESK = '0821590004';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-08 08:00', new DateTimeZone('Africa/Johannesburg')));
    config(['platform.demo' => false]);
    $this->turn = function (array $keys): void {
        array_map(fn (string $k) => Update::query()->updateOrCreate(['key' => $k], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]), $keys);
        app()->forgetScopedInstances();
    };
    $this->in = function (Centre $c, Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($c->id, $work);
    };
    $this->centre = openCentre('Lessons', TEACH_OWNER, 'hospital');
    $this->ids = ($this->in)($this->centre, function (): array {
        $owner = StaffMember::query()->oldest()->firstOrFail();
        $owner->update(['status' => 'active', 'name' => 'Olga Owner']);
        $add = fn (string $phone, string $name, string $role): string => tap(app(Team::class)->invite(Phone::from($phone), $name, [$role], $owner))->update(['status' => 'active'])->id;

        return ['owner' => $owner->id, 'doctor' => $add(TEACH_DOCTOR, 'Dina Doctor', 'doctor-and-solo-gp'), 'nurse' => $add(TEACH_NURSE, 'Nora Nurse', 'nurse'), 'desk' => $add(TEACH_DESK, 'Ruth Desk', 'receptionist')];
    });
    ($this->turn)(['teach', 'laboratory', 'lab-results', 'plain-results', 'order-sets', 'result-inbox']);
    $this->props = fn (TestResponse $r): array => $r->assertOk()->viewData('page')['props'];
    $this->page = fn (string $who = TEACH_DOCTOR): array => json_decode(json_encode(($this->props)(at($this, $who, $this->centre)->get('/centre/help/learn'))['page']), true);
    $this->send = fn (string $who, string $path, array $data = []) => at($this, $who, $this->centre)->from('/centre/help/learn')->post("/centre/help/learn/{$path}", $data);
    $this->right = function (string $step): int {
        [$course, $key] = explode('.', $step);

        return collect(collect(app(TeachRules::class)->courses)->firstWhere('key', $course)['steps'])->firstWhere('key', $key)['right'];
    };
    $this->learn = fn (string $who, string $step) => ($this->send)($who, 'step', ['step' => $step, 'answer' => ($this->right)($step)]);
    $this->hq = function (): object {
        DB::table('hq_members')->where('role', 'hq-super-admin')->exists() || hqMember('hq-super-admin', '0820000001');

        return at($this, '0820000001');
    };
    $this->report = fn (): array => json_decode(json_encode(($this->props)(($this->hq)()->get('/hq/training/results'))['page']), true);
});

it('is not there before HQ turns it on', function (): void {
    Update::query()->whereKey('teach')->delete();
    app()->forgetScopedInstances();
    at($this, TEACH_DOCTOR, $this->centre)->get('/centre/help/learn')->assertNotFound();
    ($this->send)(TEACH_DOCTOR, 'step', ['step' => 'order.pick', 'answer' => 1])->assertNotFound();
    ($this->send)(TEACH_OWNER, 'champion', ['person' => $this->ids['nurse']])->assertNotFound();
    expect(($this->props)(at($this, TEACH_DOCTOR, $this->centre)->get('/centre'))['teach'])->toBeNull();
    $this->artisan('teach:count')->assertSuccessful();
    expect(DB::table('teach_counts')->count())->toBe(0);
});

it('shows only lessons about the own work and about pages that are open', function (): void {
    $doctor = ($this->page)();
    expect($doctor['courses'])->toHaveKeys(['order', 'show'])->and($doctor['courses'])->not->toHaveKey('bench')->and($doctor['team'])->toBe([])->and($doctor['articles'])->toContain('stand-in');
    expect(($this->page)(TEACH_DESK)['courses'])->toBe([]);
    ($this->learn)(TEACH_DESK, 'order.pick')->assertRedirect();
    expect(session('message')['kind'])->toBe('stopped');

    Update::query()->whereKey('result-inbox')->delete();
    app()->forgetScopedInstances();
    expect(($this->page)()['courses']['order'])->toBe(['pick', 'rules'])->and(($this->page)()['articles'])->not->toContain('stand-in');
});

it('writes down a right answer once with its day, and never a wrong one', function (): void {
    ($this->send)(TEACH_DOCTOR, 'step', ['step' => 'order.pick', 'answer' => 0])->assertSessionHasErrors('answer');
    expect(($this->in)($this->centre, fn (): int => LessonStep::query()->count()))->toBe(0);
    ($this->learn)(TEACH_DOCTOR, 'order.pick')->assertSessionHasNoErrors();
    ($this->learn)(TEACH_DOCTOR, 'order.pick');
    expect(($this->in)($this->centre, fn (): int => LessonStep::query()->count()))->toBe(1)
        ->and(($this->page)()['steps']['order.pick'])->toBe(['day' => '2027-09-08', 'old' => false])
        ->and(($this->page)(TEACH_OWNER)['team'])->each->toHaveKeys(['name', 'courses']);
    $own = collect(($this->page)(TEACH_OWNER)['team'])->firstWhere('name', 'Dina Doctor');
    expect($own['courses']['order'])->toBeFalse()->and(array_keys($own))->toBe(['name', 'courses']);
    array_map(fn (string $s) => ($this->learn)(TEACH_DOCTOR, "order.{$s}"), ['rules', 'read', 'away']);
    expect(collect(($this->page)(TEACH_OWNER)['team'])->firstWhere('name', 'Dina Doctor')['courses']['order'])->toBeTrue();
    // Who is no manager learns nothing about colleagues.
    expect(($this->page)(TEACH_NURSE)['team'])->toBe([]);
});

it('makes only a changed step new again', function (): void {
    array_map(fn (string $s) => ($this->learn)(TEACH_DOCTOR, "order.{$s}"), ['pick', 'rules', 'read', 'away']);
    $file = json_decode((string) file_get_contents(base_path('../../packages/domain/teach.json')), true);
    $file['courses'][0]['steps'][2]['version'] = 2;
    $path = tempnam(sys_get_temp_dir(), 'teach');
    file_put_contents($path, json_encode($file));
    app()->instance(TeachRules::class, new TeachRules($path));
    app()->forgetScopedInstances();
    $steps = ($this->page)()['steps'];
    expect($steps['order.read']['old'])->toBeTrue()->and($steps['order.pick']['old'])->toBeFalse()
        ->and(collect(($this->page)(TEACH_OWNER)['team'])->firstWhere('name', 'Dina Doctor')['courses']['order'])->toBeFalse();
    ($this->learn)(TEACH_DOCTOR, 'order.read');
    expect(($this->page)()['steps']['order.read']['old'])->toBeFalse();
    unlink($path);
});

it('does not count in the practice centre', function (): void {
    $this->centre->update(['status' => 'practice', 'practice_of' => openCentre('Real one', '0821590009', 'hospital')->id]);
    ($this->learn)(TEACH_DOCTOR, 'order.pick');
    expect(session('message')['kind'])->toBe('stopped')->and(($this->in)($this->centre, fn (): int => LessonStep::query()->count()))->toBe(0);
});

it('needs the own yes of a champion before HQ sees a name', function (): void {
    ($this->send)(TEACH_NURSE, 'champion', ['person' => $this->ids['doctor']]);
    expect(session('message')['kind'])->toBe('stopped');
    ($this->send)(TEACH_OWNER, 'champion', ['person' => $this->ids['nurse']]);
    ($this->send)(TEACH_OWNER, 'champion', ['person' => $this->ids['nurse']]);
    expect(($this->props)(at($this, TEACH_NURSE, $this->centre)->get('/centre'))['teach']['asked'])->toBeTrue()->and(($this->page)()['asked'])->toBeNull()->and(($this->report)()['champions'])->toBe([]);

    // Somebody else cannot say yes for her.
    ($this->send)(TEACH_DOCTOR, 'champion/answer', ['yes' => true]);
    expect(session('message')['kind'])->toBe('stopped')->and(DB::table('champion_names')->count())->toBe(0);
    ($this->send)(TEACH_NURSE, 'champion/answer', ['yes' => true]);
    expect(($this->report)()['champions'])->toBe([['centre' => 'Lessons', 'name' => 'Nora Nurse', 'since' => '2027-09-08']])->and(($this->page)()['champion']['name'])->toBe('Nora Nurse');

    // News is for the champion, and tapped twice it stands there once.
    $key = (string) Str::uuid();
    array_map(fn () => ($this->hq)()->post('/hq/training/results', ['title' => 'Sets are new', 'words' => 'Open one and try it out.', 'key' => $key])->assertSessionHasNoErrors(), [1, 2]);
    expect(($this->page)(TEACH_NURSE)['news'])->toHaveCount(1)->and(($this->page)()['news'])->toBe([]);

    // Hand over: she stays until the next one says yes.
    ($this->send)(TEACH_NURSE, 'champion', ['person' => $this->ids['doctor']]);
    expect(($this->page)(TEACH_NURSE)['champion']['me'])->toBeTrue();
    ($this->send)(TEACH_DOCTOR, 'champion/answer', ['yes' => true]);
    expect(array_column(($this->report)()['champions'], 'name'))->toBe(['Dina Doctor'])->and(($this->page)(TEACH_NURSE)['champion']['me'])->toBeFalse();
    ($this->send)(TEACH_DOCTOR, 'champion/stop');
    expect(($this->report)()['champions'])->toBe([])->and(($this->page)()['champion'])->toBeNull();
});

it('takes the name away from HQ when somebody says no or leaves', function (): void {
    ($this->send)(TEACH_OWNER, 'champion', ['person' => $this->ids['nurse']]);
    ($this->send)(TEACH_NURSE, 'champion/answer', ['yes' => false]);
    expect(($this->page)(TEACH_OWNER)['asked'])->toBeNull()->and(DB::table('champion_names')->count())->toBe(0);
    ($this->send)(TEACH_OWNER, 'champion', ['person' => $this->ids['nurse']]);
    ($this->send)(TEACH_NURSE, 'champion/answer', ['yes' => true]);
    ($this->in)($this->centre, fn () => app(Team::class)->stop(StaffMember::query()->findOrFail($this->ids['nurse']), StaffMember::query()->findOrFail($this->ids['owner'])));
    expect(DB::table('champion_names')->count())->toBe(0)->and(($this->page)(TEACH_OWNER)['champion'])->toBeNull();
});

it('counts votes without a name, and shows them only from ten people on', function (): void {
    ($this->send)(TEACH_DOCTOR, 'vote', ['article' => 'stand-in', 'helped' => true]);
    ($this->send)(TEACH_DOCTOR, 'vote', ['article' => 'stand-in', 'helped' => false]);
    ($this->send)(TEACH_DOCTOR, 'vote', ['article' => 'who-released', 'helped' => false]);
    expect(session('message')['kind'])->toBe('stopped')->and(DB::table('answer_votes')->get(['article', 'helped'])->map(fn (object $r): array => (array) $r)->all())->toBe([['article' => 'stand-in', 'helped' => false]])
        ->and(json_encode(DB::table('answer_votes')->get()))->not->toContain($this->ids['doctor']);
    $of = fn (): array => collect(($this->report)()['answers'])->firstWhere('key', 'stand-in');
    expect($of())->toMatchArray(['votes' => null, 'yes' => null]);
    array_map(fn (int $i) => DB::table('answer_votes')->insert(['article' => 'stand-in', 'mark' => hash('sha256', "v{$i}"), 'helped' => $i < 4, 'created_at' => now()]), range(1, 9));
    expect($of())->toMatchArray(['votes' => 10, 'yes' => 30])->and(($this->report)()['answers'][0]['key'])->toBe('stand-in');
});

it('keeps words only when several people in several centres look for the same', function (): void {
    ($this->send)(TEACH_DOCTOR, 'missed', ['words' => 'Thabo 0821234567']);
    expect(session('message')['kind'])->toBe('stopped');
    ($this->send)(TEACH_DOCTOR, 'missed', ['words' => '  Print   Results ']);
    ($this->send)(TEACH_DOCTOR, 'missed', ['words' => 'print results']);
    expect(DB::table('answer_gaps')->count())->toBe(1)->and(json_encode(DB::table('answer_gaps')->get()))->not->toContain('print')->and(($this->report)()['wishes'])->toBe([]);
    $mark = DB::table('answer_gaps')->value('words_mark');
    // Four more of the same centre are not enough.
    array_map(fn (int $i) => DB::table('answer_gaps')->insert(['words_mark' => $mark, 'mark' => hash('sha256', "p{$i}"), 'place' => DB::table('answer_gaps')->value('place'), 'created_at' => now()]), range(1, 4));
    ($this->send)(TEACH_NURSE, 'missed', ['words' => 'print results']);
    expect(($this->report)()['wishes'])->toBe([]);
    array_map(fn (int $i) => DB::table('answer_gaps')->insert(['words_mark' => $mark, 'mark' => hash('sha256', "q{$i}"), 'place' => hash('sha256', "c{$i}"), 'created_at' => now()]), [1, 2]);
    ($this->send)(TEACH_OWNER, 'missed', ['words' => 'print results']);
    expect(($this->report)()['wishes'])->toBe([['name' => 'print results', 'value' => 9]]);
    $this->travel(91)->days();
    $this->artisan('teach:count')->assertSuccessful();
    expect(DB::table('answer_gaps')->count() + DB::table('answer_wishes')->count())->toBe(0);
});

it('tells HQ how far a centre is, never who, and calls the untrained first', function (): void {
    $this->artisan('teach:count')->assertSuccessful();
    $row = fn (): object => DB::table('teach_counts')->where('for_centre_id', $this->centre->id)->first();
    expect($row()->reach)->toBe('none');
    ($this->turn)(['test-words']);
    DB::table('result_needs')->insert(['for_centre_id' => $this->centre->id, 'needs' => json_encode(['no_doctor']), 'counted_at' => now()]);
    $calls = ($this->report)()['calls'];
    expect($calls)->not->toBe([])->and($calls[0])->toMatchArray(['name' => 'Lessons', 'reach' => 'none', 'champion' => null]);
    expect(collect(($this->report)()['courses'])->pluck('all')->unique()->all())->toBe([null]);

    foreach ([TEACH_DOCTOR, TEACH_NURSE, TEACH_OWNER] as $who) {
        foreach (($this->page)($who)['courses'] as $course => $steps) {
            array_map(fn (string $s) => ($this->learn)($who, "{$course}.{$s}"), $steps);
        }

        $who === TEACH_DOCTOR && expect($row()->reach)->toBe('some');
    }

    expect($row()->reach)->toBe('all')->and(json_encode($row()))->not->toContain('Dina');
    hqMember('hq-support', '0820000002');
    at($this, '0820000002')->get('/hq/training/results')->assertForbidden();
});

it('keeps lessons of one centre from another, and never changes one', function (): void {
    ($this->learn)(TEACH_DOCTOR, 'order.pick');
    $other = openCentre('Other', '0821590008', 'hospital');
    expect(($this->in)($other, fn (): int => LessonStep::query()->count()))->toBe(0);
    expect(fn () => ($this->in)($this->centre, fn () => DB::table('lesson_steps')->delete()))->toThrow(QueryException::class);
});

it('names in the answers only buttons that exist, in the same words', function (): void {
    $code = '';

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('js'), FilesystemIterator::SKIP_DOTS)) as $file) {
        str_ends_with($file->getFilename(), '.tsx') && $code .= file_get_contents($file->getPathname());
    }

    $book = json_decode((string) file_get_contents(base_path('../../packages/domain/teach.json')), true);
    $missing = [];

    foreach ($book['articles'] as $a) {
        preg_match_all('/\*\*(.+?)\*\*/', implode(' ', $a['steps']), $found);
        array_map(function (string $b) use ($code, $a, &$missing): void {
            str_contains($code, ">{$b}<") || str_contains($code, "'{$b}'") || str_contains($code, "\"{$b}\"") || $missing[] = "{$a['key']}: {$b}";
        }, $found[1]);
    }

    expect($missing)->toBe([]);
});

it('fills a demo', function (): void {
    config(['platform.demo' => true]);
    $this->artisan('demo:teach', ['owner' => TEACH_OWNER, '--ask' => true])->assertSuccessful();
    $this->artisan('demo:teach', ['owner' => TEACH_OWNER, '--ask' => true])->assertSuccessful();
    expect(($this->page)(TEACH_OWNER)['asked']['me'])->toBeTrue();
});
