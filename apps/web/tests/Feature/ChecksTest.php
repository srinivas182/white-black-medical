<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Checks\Mark;
use App\Checks\PolicyNudge;
use App\Checks\Risk;
use App\Checks\RiskLine;
use App\Checks\TaskLine;
use App\Identity\Account;
use App\Identity\Phone;
use App\Inspections\Inspection;
use App\Inspections\InspectionRecords;
use App\LabQuality\LabMethod;
use App\LabQuality\LabMethodVersion;
use App\LabQuality\MethodDesk;
use App\Messages\CentreMessage;
use App\Quality\CheckList;
use App\Quality\CheckRound;
use App\Quality\QualityTask;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

const CK_OWNER = '0821644001';
const CK_LEAD = '0821644002';
const CK_NURSE = '0821644003';
const CK_DESK = '0821644004';

beforeEach(function (): void {
    Storage::fake(config()->string('platform.papers_disk'));
    $this->travelTo(new DateTimeImmutable('2027-09-15 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', CK_OWNER);
    $this->turn = function (array $keys): void {
        Update::query()->delete();
        array_map(fn (string $k) => Update::query()->create(['key' => $k, 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]), $keys);
        app()->forgetScopedInstances();
    };
    ($this->turn)(['quality', 'checks', 'inspections']);
    $this->in = function (Closure $work, ?Centre $c = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($c ?? $this->centre)->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->firstOrFail();

        foreach ([[CK_LEAD, 'Nomvula Sithebe', 'quality-lead'], [CK_NURSE, 'Thandi Radebe', 'nurse'], [CK_DESK, 'Busi Nkosi', 'receptionist']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->staff = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->phone => $m->id]);
    });
    $this->id = fn (string $phone): string => ($this->in)(fn (): string => StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => str_ends_with($m->phone, substr($phone, 1)))->id);
    $this->as = fn (string $phone): object => at($this, $phone, $this->centre);
    $this->props = fn (TestResponse $r): array => $r->assertOk()->viewData('page')['props'];
    $this->uuid = fn (): string => (string) str()->uuid();
    $this->photo = fn (): UploadedFile => UploadedFile::fake()->image('place.jpg', 900, 600);
    $this->list = function (array $lines = ['Soap is there', 'Floor is clean', 'Light works']): CheckList {
        ($this->as)(CK_LEAD)->post('/centre/quality/lists', ['name' => 'Rooms', 'kind' => 'ticks', 'lines' => $lines, 'every' => 7])->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn (): CheckList => CheckList::query()->latest()->firstOrFail());
    };
    /** Soap yes, floor no, light as said. */
    $this->walk = function (CheckList $l, array $more = [], string $who = CK_NURSE, string $light = 'yes'): TestResponse {
        [$a, $b, $c] = array_column($l->lines, 'key');

        return ($this->as)($who)->post("/centre/quality/lists/{$l->id}/rounds", ['key' => ($this->uuid)(), 'place' => 'Room 1', 'ticks' => [$a => 'yes', $b => 'no', $c => $light], ...$more]);
    };
    $this->give = fn (array $more = []): TestResponse => ($this->as)(CK_LEAD)->post('/centre/quality/tasks', ['key' => ($this->uuid)(), 'title' => 'Clean the floor', 'who' => ($this->id)(CK_NURSE), 'due' => '2027-09-17', ...$more]);
    $this->policy = function (string $name = 'Clean hands', array $roles = [], string $by = CK_LEAD, string $ok = CK_OWNER): LabMethodVersion {
        ($this->as)($by)->post('/centre/checks/policies', ['name' => $name, 'tests' => $roles, 'words' => 'Wash them.'])->assertSessionHas('message.kind', 'done');
        $v = ($this->in)(fn (): LabMethodVersion => LabMethodVersion::query()->where('state', 'draft')->latest()->firstOrFail());
        $print = ($this->in)(fn (): string => LabMethodVersion::query()->findOrFail($v->id)->print());
        ($this->as)($ok)->post("/centre/checks/versions/{$v->id}/approve", ['seen' => $print, 'until' => '2029-09-01', 'looked' => true])->assertSessionHas('message.kind', 'done');

        return $v;
    };
    $this->risk = fn (array $more = []): TestResponse => ($this->as)(CK_LEAD)->post('/centre/checks/risks', ['key' => ($this->uuid)(), 'title' => 'The fridge gets warm', 'plan' => 'An alarm', 'likely' => 3, 'bad' => 2, 'for' => ($this->id)(CK_NURSE), 'look' => '2027-10-01', ...$more]);
    $this->bearer = function (string $phone): string {
        $user = Account::query()->get()->firstOrFail(fn ($a): bool => str_ends_with($a->phone, substr($phone, 1)));
        $t = $user->createToken('phone');
        $t->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();

        return $t->plainTextToken;
    };
});

it('keeps words and a photo with a point, locked, and only after somebody looked at it', function (): void {
    $l = ($this->list)();
    [$soap, $floor] = array_column($l->lines, 'key');
    ($this->walk)($l, ['photos' => [$floor => ($this->photo)()]])->assertSessionHasErrors('clear');
    expect(($this->in)(fn () => CheckRound::query()->count()))->toBe(0);
    ($this->walk)($l, ['notes' => [$floor => 'Dust', $soap => 'Not kept, it was fine'], 'photos' => [$floor => ($this->photo)()], 'clear' => true])->assertSessionHas('message.kind', 'done');
    $m = ($this->in)(fn (): array => Mark::query()->sole()->only(['id', 'line', 'words', 'photo']));
    expect($m)->toMatchArray(['line' => $floor, 'words' => 'Dust', 'photo' => true]);
    $files = Storage::disk(config()->string('platform.papers_disk'))->allFiles();
    expect($files)->toHaveCount(1)->and(Storage::disk(config()->string('platform.papers_disk'))->get($files[0]))->not->toStartWith("\xFF\xD8");
    $shown = ($this->as)(CK_LEAD)->get("/centre/checks/photos/{$m['id']}")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect($shown->getContent())->toStartWith("\xFF\xD8")->and(($this->props)(($this->as)(CK_LEAD)->get("/centre/quality/lists/{$l->id}"))['page']['rounds'][0]['marks'][0]['photo'])->toBeTrue();
    // Reception neither walks nor repairs.
    ($this->as)(CK_DESK)->get("/centre/checks/photos/{$m['id']}")->assertForbidden();
});

it('takes a photo away when a person is on it, and says so for ever', function (): void {
    $l = ($this->list)();
    $floor = $l->lines[1]['key'];
    ($this->walk)($l, ['photos' => [$floor => ($this->photo)()], 'clear' => true]);
    $id = ($this->in)(fn (): string => Mark::query()->sole()->id);
    ($this->as)(CK_NURSE)->post("/centre/checks/photos/{$id}/away", ['why' => 'A hand is on it'])->assertForbidden();
    ($this->as)(CK_LEAD)->post("/centre/checks/photos/{$id}/away", ['why' => ''])->assertSessionHasErrors('why');
    ($this->as)(CK_LEAD)->post("/centre/checks/photos/{$id}/away", ['why' => 'A hand is on it'])->assertSessionHas('message.kind', 'done');
    expect(Storage::disk(config()->string('platform.papers_disk'))->allFiles())->toBe([]);
    ($this->as)(CK_LEAD)->get("/centre/checks/photos/{$id}")->assertNotFound();
    expect(($this->props)(($this->as)(CK_LEAD)->get("/centre/quality/lists/{$l->id}"))['page']['rounds'][0]['marks'][0])->toMatchArray(['photo' => false, 'gone' => 'A hand is on it (Nomvula Sithebe)']);
});

it('refuses a file that is no picture before anything is written, and a walk is saved once', function (): void {
    $l = ($this->list)();
    $floor = $l->lines[1]['key'];
    ($this->walk)($l, ['photos' => [$floor => UploadedFile::fake()->createWithContent('a.jpg', '<?php echo 1;')], 'clear' => true]);
    expect(($this->in)(fn () => CheckRound::query()->count()))->toBe(0);
    $key = ($this->uuid)();
    ($this->walk)($l, ['key' => $key, 'photos' => [$floor => ($this->photo)()], 'clear' => true]);
    ($this->walk)($l, ['key' => $key, 'photos' => [$floor => ($this->photo)()], 'clear' => true]);
    expect(($this->in)(fn (): array => [CheckRound::query()->count(), Mark::query()->count()]))->toBe([1, 1]);
});

it('shows what was not fine and has no person, until there is a task or the next walk is fine', function (): void {
    $l = ($this->list)();
    [, $floor, $light] = array_column($l->lines, 'key');
    ($this->walk)($l, light: 'no');
    $loose = fn (): array => array_column(($this->props)(($this->as)(CK_LEAD)->get('/centre/quality'))['board']['checks']['loose'], 'line');
    expect($loose())->toBe([$floor, $light]);
    $round = ($this->in)(fn (): string => CheckRound::query()->sole()->id);
    ($this->give)(['about' => 'round', 'of' => $round, 'line' => $floor])->assertSessionHas('message.kind', 'done');
    expect($loose())->toBe([$light]);
    $this->travel(1)->days();
    // The floor is still dirty, but somebody has the task already.
    ($this->walk)($l);
    expect($loose())->toBe([])->and(($this->props)(($this->as)(CK_NURSE)->get('/centre/quality'))['board']['checks']['loose'])->toBe([]);
});

it('counts a repair only when somebody else has looked at it', function (): void {
    $l = ($this->list)();
    ($this->walk)($l);
    $round = ($this->in)(fn (): string => CheckRound::query()->sole()->id);
    ($this->give)(['about' => 'round', 'of' => $round, 'line' => $l->lines[1]['key'], 'photo' => true]);
    $id = ($this->in)(fn (): string => QualityTask::query()->sole()->id);
    $done = fn (array $more = []): TestResponse => ($this->as)(CK_NURSE)->post("/centre/quality/tasks/{$id}/done", ['note' => 'It is clean', ...$more]);
    $done()->assertSessionHasErrors('picture');
    $done(['picture' => ($this->photo)()])->assertSessionHasErrors('clear');
    $done(['picture' => ($this->photo)(), 'clear' => true])->assertSessionHas('message.kind', 'done');
    $task = fn (): array => ($this->props)(($this->as)(CK_LEAD)->get('/centre/quality'))['board']['tasks'][0];
    expect($task())->toMatchArray(['look' => 'wait', 'mayLook' => true])->and($task()['marks'])->toHaveCount(1);
    ($this->as)(CK_NURSE)->post("/centre/quality/tasks/{$id}/judge", ['fine' => true])->assertForbidden();
    ($this->as)(CK_LEAD)->post("/centre/quality/tasks/{$id}/judge", ['fine' => false])->assertSessionHasErrors('words');
    ($this->as)(CK_LEAD)->post("/centre/quality/tasks/{$id}/judge", ['fine' => false, 'words' => 'The corner is dirty'])->assertSessionHas('message.kind', 'done');
    expect(($this->props)(($this->as)(CK_NURSE)->get('/centre/quality'))['board']['tasks'][0])->toMatchArray(['look' => 'back', 'done' => null]);
    $done(['picture' => ($this->photo)(), 'clear' => true]);
    ($this->as)(CK_LEAD)->post("/centre/quality/tasks/{$id}/judge", ['fine' => true])->assertSessionHas('message.title', 'It is fine');
    ($this->as)(CK_LEAD)->post("/centre/quality/tasks/{$id}/judge", ['fine' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->in)(function (): void {
        expect(QualityTask::query()->sole()->only(['look', 'alone']))->toBe(['look' => 'fine', 'alone' => false])->and(TaskLine::query()->count())->toBe(4)
            ->and(fn () => DB::transaction(fn () => TaskLine::query()->toBase()->update(['by_id' => ($this->uuid)()])))->toThrow(QueryException::class);
    });
});

it('lets nobody judge the own repair while a second person is there, and says it when there is none', function (): void {
    ($this->risk)();
    $risk = ($this->in)(fn (): string => Risk::query()->sole()->id);
    ($this->give)(['about' => 'risk', 'of' => $risk, 'who' => ($this->id)(CK_LEAD)]);
    $id = ($this->in)(fn (): string => QualityTask::query()->sole()->id);
    ($this->as)(CK_LEAD)->post("/centre/quality/tasks/{$id}/done", ['note' => 'The alarm works']);
    ($this->as)(CK_LEAD)->post("/centre/quality/tasks/{$id}/judge", ['fine' => true])->assertSessionHas('message.kind', 'stopped');
    $owner = ($this->id)(CK_OWNER);
    ($this->in)(fn () => StaffMember::query()->whereKey($owner)->update(['roles' => json_encode(['receptionist'])]));
    ($this->as)(CK_LEAD)->post("/centre/quality/tasks/{$id}/judge", ['fine' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn () => QualityTask::query()->sole()->alone))->toBeTrue()
        ->and(($this->props)(($this->as)(CK_LEAD)->get('/centre/checks/folder'))['folder']['repairs'][0]['alone'])->toBeTrue();
});

it('has policies with a second person, a new sign-off after a change, and who has not read', function (): void {
    ($this->as)(CK_NURSE)->post('/centre/checks/policies', ['name' => 'Mine', 'words' => 'x'])->assertForbidden();
    ($this->as)(CK_LEAD)->post('/centre/checks/policies', ['name' => 'Clean hands', 'tests' => ['king'], 'words' => 'x'])->assertSessionHasErrors('tests.0');
    ($this->as)(CK_LEAD)->post('/centre/checks/policies', ['name' => 'Clean hands', 'tests' => ['nurse', 'receptionist'], 'words' => 'Wash them.']);
    [$id, $print, $policy] = ($this->in)(fn (): array => [($v = LabMethodVersion::query()->sole())->id, $v->print(), $v->method_id]);
    ($this->as)(CK_LEAD)->post("/centre/checks/versions/{$id}/approve", ['seen' => $print, 'until' => '2029-09-01', 'looked' => true])->assertSessionHas('message.kind', 'stopped');
    // Nobody sees a draft but whoever may approve it.
    expect(($this->props)(($this->as)(CK_NURSE)->get('/centre/checks/policies'))['page']['rows'])->toBe([])->and(($this->props)(($this->as)(CK_NURSE)->get("/centre/checks/policies/{$policy}"))['policy']['draft'])->toBeNull();
    ($this->as)(CK_OWNER)->post("/centre/checks/versions/{$id}/approve", ['seen' => 'old', 'until' => '2029-09-01', 'looked' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(CK_OWNER)->post("/centre/checks/versions/{$id}/approve", ['seen' => $print, 'until' => '2029-09-01', 'looked' => true])->assertSessionHas('message.kind', 'done');
    $row = fn (): array => ($this->props)(($this->as)(CK_LEAD)->get('/centre/checks/policies'))['page']['rows'][0];
    expect($row())->toMatchArray(['number' => 1, 'readers' => 0, 'people' => 2, 'mustRead' => false]);
    ($this->as)(CK_NURSE)->post("/centre/checks/versions/{$id}/read", [])->assertSessionHasErrors('understood');
    ($this->as)(CK_NURSE)->post("/centre/checks/versions/{$id}/read", ['understood' => true])->assertSessionHas('message.kind', 'done');
    expect($row()['readers'])->toBe(1);
    $people = ($this->props)(($this->as)(CK_LEAD)->get("/centre/checks/policies/{$policy}"))['policy']['people'];
    expect(array_column($people, 'at', 'name')['Busi Nkosi'])->toBeNull()->and(array_column($people, 'at', 'name')['Thandi Radebe'])->toBe('2027-09-15 10:00')
        // Colleagues do not see who has not read.
        ->and(($this->props)(($this->as)(CK_NURSE)->get("/centre/checks/policies/{$policy}"))['policy']['people'])->toBeNull();
    // Other words: everybody reads again.
    ($this->as)(CK_LEAD)->post('/centre/checks/policies', ['id' => $policy, 'name' => 'Clean hands', 'tests' => ['nurse', 'receptionist'], 'words' => 'Wash them well.', 'changed' => 'Well']);
    expect($row()['readers'])->toBe(1);
    [$new, $print] = ($this->in)(fn (): array => [($v = LabMethodVersion::query()->where('state', 'draft')->sole())->id, $v->print()]);
    ($this->as)(CK_OWNER)->post("/centre/checks/versions/{$new}/approve", ['seen' => $print, 'until' => '2029-09-01', 'looked' => true]);
    expect($row())->toMatchArray(['number' => 2, 'readers' => 0]);
    ($this->as)(CK_NURSE)->post("/centre/checks/versions/{$id}/read", ['understood' => true])->assertSessionHas('message.kind', 'stopped');
});

it('lets a person who works alone approve the own policy with a reason that everybody sees', function (): void {
    $lead = ($this->id)(CK_LEAD);
    ($this->in)(fn () => StaffMember::query()->whereKeyNot($lead)->update(['status' => 'left']));
    ($this->as)(CK_LEAD)->post('/centre/checks/policies', ['name' => 'Clean hands', 'words' => 'Wash them.']);
    [$id, $print, $policy] = ($this->in)(fn (): array => [($v = LabMethodVersion::query()->sole())->id, $v->print(), $v->method_id]);
    $yes = fn (array $more = []): TestResponse => ($this->as)(CK_LEAD)->post("/centre/checks/versions/{$id}/approve", ['seen' => $print, 'until' => '2029-09-01', 'looked' => true, ...$more]);
    $yes()->assertSessionHasErrors('alone');
    $yes(['alone' => 'I work alone here'])->assertSessionHas('message.kind', 'done');
    expect(($this->props)(($this->as)(CK_LEAD)->get("/centre/checks/policies/{$policy}"))['policy']['current']['alone'])->toBe('I work alone here');
});

it('keeps policies and methods of the laboratory apart', function (): void {
    $v = ($this->policy)();
    ($this->in)(function () use ($v): void {
        expect(LabMethod::query()->count())->toBe(0)->and(MethodDesk::of('policy')->count())->toBe(1)
            ->and(fn () => app(MethodDesk::class)->read($v->id, StaffMember::query()->firstOrFail()))->toThrow(ModelNotFoundException::class);
    });
});

it('reminds who has not read, once in three days, without a word about what', function (): void {
    ($this->policy)('Needles and what they do', ['nurse', 'receptionist']);
    ($this->as)(CK_NURSE)->post('/centre/checks/policies/ask')->assertForbidden();
    ($this->as)(CK_LEAD)->post('/centre/checks/policies/ask')->assertSessionHas('message.title', '2 colleagues were asked');
    ($this->as)(CK_LEAD)->post('/centre/checks/policies/ask')->assertSessionHas('message.title', 'Nobody was asked');
    ($this->in)(function (): void {
        expect(PolicyNudge::query()->count())->toBe(2);
        $sent = CentreMessage::query()->where('template', 'policy_read')->get();
        expect($sent)->toHaveCount(2)->and(json_encode($sent->pluck('values')))->not->toContain('Needles');
    });
    $this->travel(4)->days();
    ($this->as)(CK_LEAD)->post('/centre/checks/policies/ask')->assertSessionHas('message.title', '2 colleagues were asked');
});

it('has a list of risks in the words of the centre, and never loses what was thought before', function (): void {
    ($this->risk)(['likely' => 4])->assertSessionHasErrors('likely');
    ($this->risk)(['look' => '2027-09-15'])->assertSessionHasErrors('look');
    ($this->risk)()->assertSessionHas('message.kind', 'done');
    ($this->risk)(['title' => 'Somebody falls', 'likely' => 1, 'bad' => 2]);
    ($this->as)(CK_LEAD)->post('/centre/checks/risks/words', ['likely' => ['Never', 'Now and then', 'Always'], 'bad' => ['Small', 'Bad', 'Terrible']])->assertSessionHas('message.kind', 'done');
    $page = fn (string $who = CK_LEAD): array => ($this->props)(($this->as)($who)->get('/centre/checks/risks'))['page'];
    expect($page()['rows'][0])->toMatchArray(['number' => 1, 'size' => 6, 'level' => 'high', 'open' => true])->and($page()['rows'][1])->toMatchArray(['number' => 2, 'level' => 'low'])->and($page()['words']['bad'][2])->toBe('Terrible');
    $id = $page()['rows'][0]['id'];
    $body = ['words' => 'The alarm works', 'plan' => 'An alarm and a battery', 'likely' => 1, 'bad' => 2, 'for' => ($this->id)(CK_NURSE), 'look' => '2028-01-01'];
    ($this->as)(CK_NURSE)->post("/centre/checks/risks/{$id}", $body)->assertForbidden();
    $this->travelTo(new DateTimeImmutable('2027-10-02 10:00', new DateTimeZone('Africa/Johannesburg')));
    expect($page()['numbers'])->toBe(['open' => 2, 'high' => 1, 'late' => 2, 'smaller' => 0])->and($page(CK_NURSE)['lead'])->toBeFalse();
    ($this->as)(CK_LEAD)->post("/centre/checks/risks/{$id}", $body)->assertSessionHas('message.kind', 'done');
    $row = collect($page()['rows'])->firstWhere('id', $id);
    expect($row)->toMatchArray(['size' => 2, 'first' => 6, 'late' => false])->and(array_column($row['lines'], 'size'))->toBe([2, 6]);
    ($this->as)(CK_LEAD)->post("/centre/checks/risks/{$id}", [...$body, 'over' => true]);
    ($this->as)(CK_LEAD)->post("/centre/checks/risks/{$id}", $body)->assertSessionHas('message.kind', 'stopped');
    ($this->in)(fn () => expect(fn () => DB::transaction(fn () => RiskLine::query()->toBase()->delete()))->toThrow(QueryException::class));
    ($this->as)(CK_DESK)->get('/centre/checks/risks')->assertForbidden();
});

it('puts everything into one folder, also what is late', function (): void {
    $l = ($this->list)();
    ($this->walk)($l);
    $this->travel(6)->days();
    ($this->walk)($l);
    $this->travel(12)->days();
    ($this->walk)($l);
    $this->travel(9)->days();
    $round = ($this->in)(fn (): string => CheckRound::query()->latest()->firstOrFail()->id);
    ($this->give)(['about' => 'round', 'of' => $round, 'line' => $l->lines[1]['key'], 'due' => now()->toDateString()]);
    $id = ($this->in)(fn (): string => QualityTask::query()->sole()->id);
    $this->travel(2)->days();
    ($this->as)(CK_NURSE)->post("/centre/quality/tasks/{$id}/done", ['note' => 'Clean']);
    ($this->policy)('Clean hands', ['nurse']);
    ($this->risk)(['look' => '2027-12-01']);
    $f = ($this->props)(($this->as)(CK_LEAD)->get('/centre/checks/folder'))['folder'];
    // First walk, one after 6 days, one after 12 days, and today one is waiting.
    expect($f['numbers'])->toBe(['walks' => 4, 'inTime' => 2, 'good' => 6, 'seen' => 9, 'repaired' => 1, 'repairedInTime' => 0, 'must' => 1, 'has' => 0])
        ->and($f['walks'])->toHaveCount(3)->and($f['repairs'][0])->toMatchArray(['look' => 'wait', 'place' => 'Room 1'])->and($f['risks'])->toHaveCount(1)->and($f['policies'][0])->toMatchArray(['readers' => 0, 'people' => 1]);
    expect(($this->props)(($this->as)(CK_LEAD)->get('/centre/checks/folder?from=2027-09-15&to=2027-09-15'))['folder']['numbers']['walks'])->toBe(1);
    // Nonsense in the address opens the usual months.
    expect(($this->props)(($this->as)(CK_LEAD)->get('/centre/checks/folder?from=2027-99-99&to=abc'))['folder']['from'])->toBe('2027-04-14');
    ($this->as)(CK_NURSE)->get('/centre/checks/folder')->assertForbidden();
});

it('takes no name of a colleague in the words', function (): void {
    ($this->risk)(['title' => 'Thandi Radebe forgets the fridge'])->assertSessionHas('message.kind', 'stopped');
    $l = ($this->list)();
    ($this->walk)($l, ['notes' => [$l->lines[1]['key'] => 'Busi Nkosi did not clean']])->assertSessionHas('message.kind', 'stopped');
    expect(($this->in)(fn (): array => [Risk::query()->count(), CheckRound::query()->count()]))->toBe([0, 0]);
});

it('lets the care app walk without internet and send it later', function (): void {
    $l = ($this->list)();
    [$soap, $floor, $light] = array_column($l->lines, 'key');
    $this->travel(3)->days();
    $token = ($this->bearer)(CK_NURSE);
    $base = "/api/v1/centres/{$this->centre->id}/checks";
    $pack = $this->withToken($token)->getJson($base)->assertOk()->json('pack');
    expect($pack['lists'][0]['lines'])->toHaveCount(3)->and($pack['walks'])->toBeTrue();
    $body = ['key' => ($this->uuid)(), 'at' => '2027-09-16T08:00:00.000Z', 'place' => 'Cellar', 'ticks' => [$soap => 'yes', $floor => 'no', $light => 'none'], 'notes' => [$floor => 'Wet'], 'photos' => [$floor => ($this->photo)()], 'clear' => '1'];
    $this->withToken($token)->post("{$base}/lists/{$l->id}/rounds", $body, ['Accept' => 'application/json'])->assertOk()->assertExactJson(['good' => 1, 'seen' => 2]);
    $this->withToken($token)->post("{$base}/lists/{$l->id}/rounds", $body, ['Accept' => 'application/json'])->assertOk();
    ($this->in)(fn () => expect(CheckRound::query()->sole()->created_at->toIso8601ZuluString())->toBe('2027-09-16T08:00:00Z')->and(CheckRound::query()->sole()->sent_at)->not->toBeNull());
    // A phone with a wrong clock: the time of our server counts.
    $this->withToken($token)->post("{$base}/lists/{$l->id}/rounds", [...$body, 'key' => ($this->uuid)(), 'at' => '2031-01-01T00:00:00Z', 'photos' => []], ['Accept' => 'application/json'])->assertOk();
    ($this->in)(fn () => expect(CheckRound::query()->whereNull('sent_at')->sole()->created_at->isSameDay(now()))->toBeTrue());
    $v = ($this->policy)('Clean hands', ['nurse']);
    app('auth')->forgetGuards();
    expect($this->withToken($token)->getJson($base)->json('pack.policies.0.name'))->toBe('Clean hands');
    $this->withToken($token)->postJson("{$base}/versions/{$v->id}/read", ['understood' => true])->assertOk()->assertJsonPath('pack.policies', []);
    $desk = ($this->bearer)(CK_DESK);
    app('auth')->forgetGuards();
    expect($this->withToken($desk)->getJson($base)->assertOk()->json('pack.walks'))->toBeFalse();
});

it('is not there before the update is on, and quality goes on as before', function (): void {
    ($this->turn)(['quality']);
    $l = ($this->list)();

    foreach (['policies', 'risks', 'folder'] as $page) {
        ($this->as)(CK_LEAD)->get("/centre/checks/{$page}")->assertNotFound();
    }

    ($this->walk)($l, ['notes' => [$l->lines[1]['key'] => 'Dust']])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn () => Mark::query()->count()))->toBe(0)->and(($this->props)(($this->as)(CK_LEAD)->get('/centre/quality'))['board']['checks'])->toBeNull();
    $round = ($this->in)(fn (): string => CheckRound::query()->sole()->id);
    ($this->give)(['about' => 'round', 'of' => $round, 'photo' => true]);
    $id = ($this->in)(fn (): string => QualityTask::query()->sole()->id);
    ($this->as)(CK_NURSE)->post("/centre/quality/tasks/{$id}/done", ['note' => 'Clean'])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn () => QualityTask::query()->sole()->look))->toBe('');
    // Checks without quality is nothing.
    ($this->turn)(['checks']);
    ($this->as)(CK_LEAD)->get('/centre/checks/policies')->assertNotFound();
});

it('makes the demo, and shows it to an inspector without a photo', function (): void {
    config(['platform.demo' => true]);
    $this->artisan('demo:centre', ['phone' => '0821644090', 'name' => 'Demo', '--quality' => '0821644091', '--checks' => true, '--inspectors' => true])->assertSuccessful();
    $demo = Centre::query()->where('name', 'Demo')->sole();
    ($this->in)(fn () => expect(Risk::query()->count())->toBe(6)->and(MethodDesk::of('policy')->count())->toBe(4)->and(Mark::query()->where('photo', true)->count())->toBeGreaterThan(3), $demo);
    foreach (['', 'policies', 'risks', 'folder'] as $page) {
        at($this, '0821644091', $demo)->get($page === '' ? '/centre/quality' : "/centre/checks/{$page}")->assertOk();
    }
    // An inspection that shows them: names of policies and numbers, no photo.
    $sheet = fn (string $subject): array => ($this->in)(fn (): array => app(InspectionRecords::class)->sheet($subject, Inspection::query()->orderBy('records_from')->orderBy('id')->firstOrFail()->forceFill(['records_from' => now()->subMonths(6)->toDateString(), 'records_until' => now()->toDateString()]), $demo), $demo);
    expect($sheet('policies')['rows'])->toHaveCount(4)->and($sheet('risks')['rows'])->toHaveCount(6)->and($sheet('repairs')['rows'])->not->toBe([])->and(json_encode($sheet('repairs')))->not->toContain('photos');
});
