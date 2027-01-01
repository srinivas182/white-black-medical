<?php

declare(strict_types=1);

use App\Centres\StaffMember;
use App\Centres\Team;
use App\Failures\FailMark;
use App\Failures\FailPlan;
use App\Failures\FailPractice;
use App\Failures\NightCall;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Messages\HqMessage;
use App\Quality\QualityTask;
use App\Quality\TaskDesk;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Ward;
use App\Watch\Alarm;
use App\Watch\DutyWeek;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const FAIL_OWNER = '0821980001';
const FAIL_LEAD = '0821980002';
const FAIL_NURSE = '0821980003';
const FAIL_BILLS = '0821980004';
const FAIL_HQ = '0821980005';

beforeEach(function (): void {
    // A night.
    $this->travelTo(new DateTimeImmutable('2027-09-22 02:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', FAIL_OWNER, 'hospital');

    foreach (['wards', 'ward-paper', 'quality', 'failures'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[FAIL_LEAD, 'Lindiwe', ['ward-manager']], [FAIL_NURSE, 'Grace', ['ward-nurse']], [FAIL_BILLS, 'Bella', ['billing-and-claims']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        Ward::create(['name' => 'Ward A']);
        $this->ids = StaffMember::query()->get()->pluck('id', 'name');
    });
    $this->hq = hqMember('hq-support', FAIL_HQ);
    HqMember::query()->whereKey($this->hq->id)->update(['name' => 'Naledi Dube']);
    DutyWeek::create(['start' => DutyWeek::current()->toDateString(), 'first_id' => $this->hq->id, 'second_id' => null, 'by' => 'Test']);
    $this->key = fn (): string => (string) str()->uuid();
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/failures');
    $this->steps = [['key' => null, 'words' => 'Go to each machine', 'who' => 'Nurse in charge', 'minutes' => 2], ['key' => null, 'words' => 'Bring lamps', 'who' => 'Second nurse', 'minutes' => 5], ['key' => null, 'words' => 'Print the list', 'who' => 'Clerk', 'minutes' => null]];
    $this->write = fn (string $by = FAIL_LEAD, array $more = []) => ($this->as)($by)->post('/centre/failures/plans', ['kind' => 'power', 'steps' => $this->steps, 'days' => 60, 'words' => 'Nursing lead', 'key' => ($this->key)(), ...$more]);
    $this->answer = fn (string $step, string $by, array $said = []) => ($this->as)($by)->post('/centre/failures/plans/'.($this->in)(fn () => FailPlan::query()->orderByDesc('created_at')->firstOrFail()->id)."/{$step}", $said);
    $this->start = fn (array $more = [], string $by = FAIL_LEAD) => ($this->as)($by)->post('/centre/failures/practices', ['kind' => 'power', 'places' => 'Ward A', 'people' => [$this->ids['Grace']], 'safe' => true, 'key' => ($this->key)(), ...$more]);
    $this->ready = function (): string {
        ($this->write)()->assertSessionHasNoErrors();
        ($this->answer)('yes', FAIL_OWNER)->assertSessionHas('message.kind', 'done');
        ($this->start)()->assertSessionHasNoErrors();
        $this->stepKeys = array_column(($this->in)(fn () => FailPlan::query()->firstOrFail()->steps), 'key');

        return $this->practice = ($this->in)(fn () => FailPractice::query()->firstOrFail()->id);
    };
    $this->do = fn (string $what, array $said, string $by = FAIL_NURSE) => ($this->as)($by)->post("/centre/failures/practices/{$this->practice}/{$what}", $said);
    $this->mark = fn (int $n, string $state, ?string $words = null) => ($this->do)('steps', ['step' => $this->stepKeys[$n], 'state' => $state, 'words' => $words, 'key' => ($this->key)()]);
    $this->see = fn (string $by = FAIL_LEAD): array => ($this->as)($by)->get("/centre/failures/practices/{$this->practice}")->assertOk()->viewData('page')['props']['practice'];
    $this->board = fn (string $by = FAIL_LEAD): array => ($this->as)($by)->get('/centre/failures')->assertOk()->viewData('page')['props']['board'];
});

it('is gone when it is off, and closed for whoever has nothing to do with it', function (): void {
    ($this->as)(FAIL_BILLS)->get('/centre/failures')->assertForbidden();
    ($this->as)(FAIL_NURSE)->get('/centre/failures')->assertOk();
    ($this->write)(FAIL_NURSE)->assertForbidden();
    ($this->start)([], FAIL_NURSE)->assertForbidden();
    Update::query()->where('key', 'failures')->update(['state' => 'stopped', 'percent' => 0]);
    app()->forgetScopedInstances();
    ($this->as)(FAIL_LEAD)->get('/centre/failures')->assertNotFound();
    ($this->as)(FAIL_LEAD)->post('/centre/failures/calls', ['phone' => '0215550142', 'words' => 'Nothing opens', 'key' => ($this->key)()])->assertNotFound();
});

it('lets a plan count only after the yes of a second person, and the database says so too', function (): void {
    ($this->start)()->assertSessionHas('message.kind', 'stopped');
    ($this->write)()->assertSessionHasNoErrors();
    ($this->write)()->assertSessionHas('message.kind', 'stopped');
    ($this->answer)('yes', FAIL_LEAD)->assertSessionHas('message.kind', 'stopped');
    ($this->answer)('yes', FAIL_NURSE)->assertForbidden();
    expect(($this->board)()['kinds'][0])->plan->toBeNull();
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => FailPlan::query()->sole()->update(['state' => 'agreed', 'answered_by' => $this->ids['Lindiwe'], 'answered_at' => now()]))))->toThrow(QueryException::class);
    ($this->answer)('yes', FAIL_OWNER)->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['kinds'][0])->toMatchArray(['last' => null, 'due' => true])->and(($this->board)()['kinds'][0]['plan']['steps'])->toHaveCount(3);
    // A new one waits, and the one before counts until then.
    $this->travel(1)->minutes();
    $old = ($this->in)(fn () => FailPlan::query()->sole()->steps);
    ($this->write)(FAIL_OWNER, ['steps' => [['key' => $old[1]['key'], 'words' => 'Bring six lamps', 'who' => 'Second nurse', 'minutes' => 4]]])->assertSessionHasNoErrors();
    expect(($this->board)()['kinds'][0]['plan']['steps'])->toHaveCount(3)->and(($this->board)()['kinds'][0]['waits']['steps'][0])->toMatchArray(['key' => $old[1]['key'], 'minutes' => 4]);
    ($this->answer)('no', FAIL_LEAD)->assertSessionHasErrors('words');
    ($this->answer)('no', FAIL_LEAD, ['words' => 'We have four'])->assertSessionHas('message.kind', 'done');
    ($this->answer)('yes', FAIL_LEAD)->assertSessionHas('message.kind', 'stopped');
    expect(($this->board)()['kinds'][0]['waits'])->toBeNull();
    ($this->write)(FAIL_LEAD, ['steps' => [['key' => null, 'words' => '', 'who' => 'x', 'minutes' => 0]], 'days' => 1])->assertSessionHasErrors(['steps.0.words', 'steps.0.who', 'steps.0.minutes', 'days']);
});

it('practises with a clock, and what nobody got to counts as not done', function (): void {
    ($this->write)();
    ($this->answer)('yes', FAIL_OWNER);
    ($this->start)(['safe' => false])->assertSessionHasErrors('safe');
    ($this->start)(['people' => [($this->key)()]])->assertSessionHasErrors('people');
    ($this->start)()->assertSessionHasNoErrors();
    ($this->start)()->assertSessionHas('message.kind', 'stopped');
    $this->practice = ($this->in)(fn () => FailPractice::query()->sole()->id);
    $this->stepKeys = array_column(($this->in)(fn () => FailPlan::query()->sole()->steps), 'key');
    $this->travel(4)->minutes();
    ($this->mark)(0, 'done')->assertSessionHasNoErrors();
    $this->travel(3)->minutes();
    // The second tap does not move the minute.
    ($this->mark)(0, 'done');
    ($this->mark)(1, 'missing')->assertSessionHasErrors('words');
    ($this->mark)(1, 'missing', 'No battery');
    ($this->do)('steps', ['step' => 'strange', 'state' => 'done', 'key' => ($this->key)()])->assertNotFound();
    $page = ($this->see)();
    expect(array_column($page['steps'], 'state'))->toBe(['done', 'missing', 'open'])->and(array_column($page['steps'], 'after'))->toBe([4, 7, null])->and($page['points'])->toBe([])->and($page['minutes'])->toBe(7);
    ($this->do)('end', ['stopped' => false, 'words' => 'Buy batteries'])->assertForbidden();
    ($this->do)('end', ['stopped' => false, 'words' => 'Buy batteries'], FAIL_LEAD)->assertSessionHas('message.kind', 'done');
    ($this->mark)(2, 'done')->assertSessionHas('message.kind', 'stopped');
    expect(array_column(($this->see)()['steps'], 'state'))->toBe(['done', 'missing', 'nobody'])->and(array_column(($this->see)()['points'], 'said'))->toBe(['No battery', null]);
    expect(($this->board)())->open->toBe(2)->running->toBeNull()->and(($this->board)()['kinds'][0])->toMatchArray(['last' => '2027-09-22', 'next' => '2027-11-21', 'due' => false])->and(($this->board)()['chart'])->toMatchArray(['worked' => [1], 'missed' => [2]]);
    // What was written stays as it was.
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => FailMark::query()->update(['state' => 'done']))))->toThrow(QueryException::class)
        ->and(fn () => ($this->in)(fn () => DB::transaction(fn () => FailPractice::query()->sole()->update(['words' => 'All fine']))))->toThrow(QueryException::class);
});

it('does not count a practice that something real has stopped', function (): void {
    ($this->ready)();
    ($this->mark)(0, 'missing', 'Too few people');
    ($this->mark)(0, 'open');
    ($this->do)('end', ['stopped' => true, 'words' => 'A real emergency'], FAIL_LEAD);
    expect(($this->see)())->stopped->toBeTrue()->points->toBe([])->and(($this->board)()['kinds'][0])->toMatchArray(['last' => null, 'due' => true])->and(($this->board)()['chart']['labels'])->toBe([]);
});

it('gives what did not work to somebody, and only somebody else says that it is better', function (): void {
    ($this->ready)();
    ($this->mark)(0, 'done');
    ($this->mark)(1, 'missing', 'No battery');
    ($this->mark)(2, 'done');
    $give = fn (array $more = [], string $by = FAIL_LEAD) => ($this->do)('tasks', ['step' => $this->stepKeys[1], 'title' => 'Batteries for all lamps', 'who' => $this->ids['Lindiwe'], 'due' => '2027-09-30', 'key' => ($this->key)(), ...$more], $by);
    $give()->assertNotFound();
    ($this->do)('end', ['stopped' => false, 'words' => 'Buy batteries'], FAIL_LEAD);
    $give([], FAIL_NURSE)->assertForbidden();
    $give(['step' => $this->stepKeys[0]])->assertNotFound();
    $give()->assertSessionHas('message.kind', 'done');
    $give()->assertSessionHas('message.kind', 'stopped');
    expect(($this->board)()['open'])->toBe(1)->and(($this->see)()['points'][0]['task'])->toMatchArray(['state' => 'open', 'mayLook' => false, 'who' => 'Lindiwe']);
    $task = ($this->in)(fn () => QualityTask::query()->sole()->id);
    expect(collect(($this->as)(FAIL_OWNER)->get('/centre/quality')->assertOk()->viewData('page')['props'])->flatten(8)->all())->toContain('practice');
    ($this->in)(fn () => app(TaskDesk::class)->done($task, 'Bought eight', false, $this->centre, StaffMember::query()->findOrFail($this->ids['Lindiwe'])));
    expect(($this->board)()['open'])->toBe(1)->and(($this->see)()['points'][0]['task'])->toMatchArray(['state' => 'look', 'mayLook' => false]);
    ($this->do)('looks', ['step' => $this->stepKeys[1], 'fine' => true], FAIL_LEAD)->assertSessionHas('message.kind', 'stopped');
    ($this->do)('looks', ['step' => $this->stepKeys[1], 'fine' => false], FAIL_OWNER)->assertSessionHasErrors('words');
    ($this->do)('looks', ['step' => $this->stepKeys[1], 'fine' => true], FAIL_OWNER)->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['open'])->toBe(0)->and(($this->see)()['points'][0]['task']['state'])->toBe('fine');
    // Without Quality nobody can give it, and the page says so.
    Update::query()->where('key', 'quality')->update(['state' => 'stopped', 'percent' => 0]);
    app()->forgetScopedInstances();
    expect(($this->as)(FAIL_LEAD)->get("/centre/failures/practices/{$this->practice}")->assertOk()->viewData('page')['props']['may'])->toBe(['lead' => true, 'give' => false]);
});

it('calls the support at night, wakes who is on call, and both sides see how fast it went', function (): void {
    $call = fn (array $more = [], string $by = FAIL_NURSE) => ($this->as)($by)->post('/centre/failures/calls', ['phone' => '021 555 0142', 'words' => 'No page opens on Ward A', 'key' => ($this->key)(), ...$more]);
    $call([], FAIL_BILLS)->assertForbidden();
    $call(['phone' => 'x', 'words' => ''])->assertSessionHasErrors(['phone', 'words']);
    $call(['words' => 'Patient 8001015009087 is away'])->assertSessionHas('message.kind', 'stopped');
    $call()->assertSessionHas('message.kind', 'done');
    $call()->assertSessionHas('message.kind', 'stopped');
    $alarm = Alarm::query()->sole();
    expect($alarm)->kind->toBe('hospital')->words->toContain('Hillside')->and(DB::table('alarm_calls')->pluck('hq_member_id')->all())->toBe([$this->hq->id]);
    // Neither the number nor the words stand in a message or in plain letters.
    // An address made by chance can hold the same four numbers, so those are taken out first.
    expect(preg_replace('/[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}/', '', (string) json_encode(HqMessage::query()->get())))->not->toContain('0142')->not->toContain('Ward A')->and((string) DB::table('night_calls')->value('phone'))->not->toContain('0142');
    $mine = fn (): array => ($this->board)(FAIL_NURSE)['call'];
    expect($mine())->toMatchArray(['taken' => null, 'real' => true]);
    ($this->as)(FAIL_NURSE)->post("/centre/failures/calls/{$mine()['id']}/back")->assertSessionHas('message.kind', 'stopped');
    $hq = fn () => at($this, FAIL_HQ)->from('/hq/on-call');
    $hq()->post("/hq/on-call/{$alarm->id}/over", ['words' => 'It was a cable box'])->assertSessionHas('message.kind', 'stopped');
    $this->travel(3)->minutes();
    $hq()->post("/hq/on-call/{$alarm->id}/take");
    $line = $hq()->get('/hq/on-call')->assertOk()->viewData('page')['props']['page']['open'][0];
    expect($line['hospital'])->toMatchArray(['by' => 'Grace', 'phone' => '021 555 0142', 'words' => 'No page opens on Ward A', 'real' => true, 'back' => null]);
    $this->travel(2)->minutes();
    ($this->as)(FAIL_NURSE)->post("/centre/failures/calls/{$mine()['id']}/back")->assertSessionHas('message.kind', 'done');
    expect($mine())->toMatchArray(['taken' => 'Naledi Dube', 'takenAfter' => 3, 'back' => 5]);
    // The program never says by itself that a hospital works again.
    $this->artisan('watch:look');
    expect($alarm->refresh()->ended_at)->toBeNull();
    $hq()->post("/hq/on-call/{$alarm->id}/over", ['words' => 'It was a cable box without power'])->assertSessionHas('message.kind', 'done');
    expect(($this->board)(FAIL_NURSE))->call->toBeNull()->and(($this->board)(FAIL_NURSE)['calls'][0])->toMatchArray(['lesson' => 'It was a cable box without power', 'takenAfter' => 3]);
    $page = $hq()->get('/hq/on-call')->viewData('page')['props']['page'];
    expect($page['nights'])->toMatchArray(['real' => 1, 'practised' => 0, 'half' => 3, 'back' => 5])->and(end($page['nights']['chart']['night']))->toBe(3)->and(end($page['nights']['chart']['day']))->toBe(0)->and($page['toExplain'])->toBe([]);
});

it('practises the call too, and a practice never stands in the way of a real one', function (): void {
    ($this->ready)();
    ($this->do)('call', ['phone' => '021 555 0142', 'words' => 'Practice: no power', 'key' => ($this->key)()])->assertSessionHas('message.kind', 'done');
    expect(Alarm::query()->sole()->kind)->toBe('practice')->and(($this->see)()['call'])->toMatchArray(['real' => false, 'taken' => null])->and(($this->board)()['call'])->toBeNull();
    ($this->as)(FAIL_NURSE)->post('/centre/failures/calls', ['phone' => '021 555 0142', 'words' => 'Now it is real', 'key' => ($this->key)()])->assertSessionHas('message.kind', 'done');
    expect(Alarm::query()->whereNull('ended_at')->count())->toBe(2);
    $practised = NightCall::query()->whereNotNull('practice_id')->sole();
    ($this->as)(FAIL_NURSE)->post("/centre/failures/calls/{$practised->id}/over", ['words' => 'Practised'])->assertSessionHas('message.kind', 'done');
    expect($practised->alarm->refresh()->lesson)->toBe('Practised')->and(Alarm::query()->whereNull('ended_at')->sole()->kind)->toBe('hospital');
    // Another hospital finds neither the call nor the practice.
    $other = openCentre('Other', '0821980009', 'hospital');
    $them = fn () => at($this, '0821980009', $other);
    $them()->post("/centre/failures/calls/{$practised->id}/over", ['words' => 'Mine'])->assertNotFound();
    $them()->get("/centre/failures/practices/{$this->practice}")->assertNotFound();
});

it('prints a plan that counts, and says when a newer one is out', function (): void {
    ($this->write)();
    $id = ($this->in)(fn () => FailPlan::query()->sole()->id);
    $paper = fn () => ($this->as)(FAIL_NURSE)->get("/centre/failures/plans/{$id}/paper");
    $paper()->assertNotFound();
    ($this->answer)('yes', FAIL_OWNER);
    expect($paper()->assertOk()->viewData('page')['props']['sheet'])->newer->toBeFalse();
    $this->travel(1)->minutes();
    ($this->write)(FAIL_OWNER);
    ($this->answer)('yes', FAIL_LEAD);
    expect($paper()->viewData('page')['props']['sheet'])->newer->toBeTrue();
});
