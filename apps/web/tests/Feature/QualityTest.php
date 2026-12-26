<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Quality\CheckList;
use App\Quality\CheckRound;
use App\Quality\Infection;
use App\Quality\InfectionAlarm;
use App\Quality\InfectionKind;
use App\Quality\Lesson;
use App\Quality\QualityTask;
use App\Safety\Incident;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const Q_OWNER = '0821633001';
const Q_LEAD = '0821633002';
const Q_NURSE = '0821633003';
const Q_DESK = '0821633004';

beforeEach(function (): void {
    // A Wednesday.
    $this->travelTo(new DateTimeImmutable('2027-09-15 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', Q_OWNER);
    $this->turn = function (string $state = 'done'): void {
        Update::query()->delete();
        Update::query()->create(['key' => 'quality', 'state' => $state, 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        app()->forgetScopedInstances();
    };
    ($this->turn)();
    $this->in = function (Closure $work, ?Centre $c = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($c ?? $this->centre)->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->firstOrFail();

        foreach ([[Q_LEAD, 'Nomvula Sithebe', 'quality-lead'], [Q_NURSE, 'Thandi Radebe', 'nurse'], [Q_DESK, 'Busi Nkosi', 'receptionist']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->staff = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->name => $m->id]);

        foreach (['Lerato', 'Naledi', 'Sipho'] as $i => $first) {
            $this->patients[$i] = app(PatientBook::class)->register(new PatientDetails($first, 'Khumalo', '1980-04-1'.$i, 'female', 'none', null, null, 'cash', null), [], 1, $owner)->refresh();
        }
    });
    $this->as = fn (string $phone): object => at($this, $phone, $this->centre);
    $this->props = fn (TestResponse $r): array => $r->assertOk()->viewData('page')['props'];
    $this->uuid = fn (): string => (string) str()->uuid();
    $this->list = function (string $kind = 'ticks'): CheckList {
        ($this->as)(Q_LEAD)->post('/centre/quality/lists', ['name' => "List {$kind}", 'kind' => $kind, 'lines' => ['Soap is there', ' Soap  is there ', 'Floor is clean', ''], 'every' => 7])->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn (): CheckList => CheckList::query()->where('kind', $kind)->sole());
    };
    $this->incident = function (string $words = 'The wrong file was open, and it was noticed in time.', array $more = []): Incident {
        ($this->as)(Q_NURSE)->post('/centre/safety/report', ['kind' => 'care', 'harm' => 'almost', 'words' => $words, 'place' => 'Desk', 'day' => '2027-09-14', 'named' => true, ...$more])->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn (): Incident => Incident::query()->orderByDesc('number')->firstOrFail());
    };
    $this->kind = function (string $name = 'Wound infection', array $more = []): InfectionKind {
        ($this->as)(Q_LEAD)->post('/centre/infections/kinds', ['name' => $name, 'least' => 2, 'days' => 14, 'report' => 0, 'looked' => true, ...$more])->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn (): InfectionKind => InfectionKind::query()->where('name', $name)->sole());
    };
    $this->ill = fn (InfectionKind $k, int $who, string $began = '2027-09-14', array $more = []): TestResponse => ($this->as)(Q_NURSE)->post('/centre/infections', ['key' => ($this->uuid)(), 'kind' => $k->id, 'who' => 'patient', 'file' => $this->patients[$who]->file_number, 'began' => $began, 'sure' => true, 'from' => 'here', 'place' => 'Room 2', 'apart' => true, ...$more]);
});

it('does a round with own lines, and nobody can change it later', function (): void {
    $list = ($this->list)();
    expect(array_column($list->lines, 'text'))->toBe(['Soap is there', 'Floor is clean']);
    [$soap, $floor] = array_column($list->lines, 'key');
    $at = "/centre/quality/lists/{$list->id}/rounds";
    ($this->as)(Q_NURSE)->post($at, ['key' => ($this->uuid)(), 'place' => 'Room 1', 'ticks' => [$soap => 'yes']])->assertSessionHasErrors("ticks.{$floor}");
    ($this->as)(Q_NURSE)->post($at, ['key' => ($this->uuid)(), 'place' => 'Room 1', 'ticks' => [$soap => 'none', $floor => 'none']])->assertSessionHasErrors('place');
    $key = ($this->uuid)();
    ($this->as)(Q_NURSE)->post($at, $body = ['key' => $key, 'place' => 'Room 1', 'ticks' => [$soap => 'none', $floor => 'no']])->assertSessionHas('message.title', '0 of 1 are fine');
    ($this->as)(Q_NURSE)->post($at, $body);
    ($this->in)(function () use ($list, $floor): void {
        expect(CheckRound::query()->sole()->only(['good', 'seen']))->toBe(['good' => 0, 'seen' => 1])
            ->and(fn () => DB::transaction(fn () => CheckRound::query()->toBase()->update(['good' => 1])))->toThrow(QueryException::class);
        // The line gets other words, the round keeps what was asked that day.
        expect($list->lines[1]['key'])->toBe($floor);
    });
    ($this->as)(Q_LEAD)->put("/centre/quality/lists/{$list->id}", ['name' => 'Room', 'kind' => 'ticks', 'lines' => ['Floor is clean', 'Light works'], 'every' => 30, 'active' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn () => CheckList::query()->sole()->lines[0]['key']))->toBe($floor);
    $page = ($this->props)(($this->as)(Q_LEAD)->get("/centre/quality/lists/{$list->id}"))['page'];
    expect($page['rounds'][0]['missing'])->toBe(['Floor is clean'])->and($page['places'])->toBe(['Room 1']);
    ($this->as)(Q_DESK)->get("/centre/quality/lists/{$list->id}")->assertForbidden();
});

it('counts clean hands at five moments, without a name', function (): void {
    $list = ($this->list)('hands');
    $keys = array_column($list->lines, 'key');
    $zero = array_fill_keys($keys, ['seen' => 0, 'good' => 0]);
    $at = "/centre/quality/lists/{$list->id}/rounds";
    ($this->as)(Q_LEAD)->post($at, ['key' => ($this->uuid)(), 'place' => 'Ward', 'counts' => [...$zero, 'before' => ['seen' => 2, 'good' => 3]]])->assertSessionHasErrors('counts.before');
    ($this->as)(Q_LEAD)->post($at, ['key' => ($this->uuid)(), 'place' => 'Ward', 'counts' => [...$zero, 'before' => ['seen' => 3, 'good' => 1], 'after' => ['seen' => 2, 'good' => 2]]])->assertSessionHas('message.title', '3 of 5 are fine');
    $board = ($this->props)(($this->as)(Q_LEAD)->get('/centre/quality'))['board'];
    expect($board['months'])->toBe(['labels' => ['Sep'], 'fine' => [60]])->and($board['fails'][0])->toMatchArray(['name' => 'Before touching a patient', 'value' => 2])->and($board['lists'][0]['percent'])->toBe(60)->and($board['lists'][0]['late'])->toBeFalse();
    $this->travel(8)->days();
    expect(($this->props)(($this->as)(Q_LEAD)->get('/centre/quality'))['board']['numbers']['rounds'])->toBe(1);
});

it('gives a task to a person, asks later if it helped, and holds the report open until it is done', function (): void {
    $i = ($this->incident)();
    $give = fn (array $more = []): TestResponse => ($this->as)(Q_LEAD)->post('/centre/quality/tasks', ['key' => ($this->uuid)(), 'title' => 'A sign at the desk', 'who' => $this->staff['Thandi Radebe'], 'due' => '2027-09-17', 'about' => 'incident', 'of' => $i->id, ...$more]);
    $give(['due' => '2027-09-14'])->assertSessionHasErrors('due');
    $give(['who' => ''])->assertSessionHasErrors('who');
    $give()->assertSessionHas('message.kind', 'done');
    ($this->in)(function (): void {
        $m = CentreMessage::query()->where('template', 'task_given')->sole();
        expect($m->values)->toHaveKeys(['centre', 'day', 'link'])->not->toContain('A sign at the desk');
    });
    $task = ($this->in)(fn () => QualityTask::query()->sole());
    $steps = ($this->in)(fn () => $i->steps()->pluck('id')->all());
    foreach ($steps as $s) {
        ($this->as)(Q_LEAD)->post("/centre/safety/incidents/{$i->id}/steps/{$s}", ['note' => 'ok']);
    }
    ($this->as)(Q_LEAD)->post("/centre/safety/incidents/{$i->id}/close", ['learned' => 'We ask for the birth date.'])->assertSessionHas('message.kind', 'stopped');
    // Somebody else cannot say that it is done, the nurse can.
    ($this->as)(Q_DESK)->post("/centre/quality/tasks/{$task->id}/done", ['note' => 'Done'])->assertNotFound();
    expect(($this->props)(($this->as)(Q_NURSE)->get('/centre/quality'))['board']['numbers']['mine'])->toBe(1);
    ($this->as)(Q_NURSE)->post("/centre/quality/tasks/{$task->id}/done", ['note' => 'It hangs there'])->assertSessionHas('message.kind', 'done');
    ($this->as)(Q_LEAD)->post("/centre/safety/incidents/{$i->id}/close", ['learned' => 'We ask for the birth date.'])->assertSessionHas('message.title', 'Closed');
    expect(($this->props)(($this->as)(Q_LEAD)->get('/centre/quality'))['board']['tasks'])->toBe([]);
    $this->travel(31)->days();
    expect(($this->props)(($this->as)(Q_LEAD)->get('/centre/quality'))['board']['tasks'][0]['ask'])->toBeTrue();
    ($this->as)(Q_LEAD)->post("/centre/quality/tasks/{$task->id}/helped", ['yes' => false])->assertSessionHas('message.title', 'Then it needs something else');
    ($this->as)(Q_LEAD)->post("/centre/quality/tasks/{$task->id}/helped", ['yes' => true])->assertSessionHas('message.kind', 'stopped');
});

it('sees when it happened before for the same reason', function (): void {
    $one = ($this->incident)();
    $two = ($this->incident)('A label was on the wrong tube.');
    ($this->incident)('Something about privacy.', ['kind' => 'privacy']);
    foreach ([$one, $two] as $i) {
        ($this->as)(Q_LEAD)->post("/centre/quality/incidents/{$i->id}/why", ['causes' => ['rush', 'made-up']])->assertSessionHasErrors();
        ($this->as)(Q_LEAD)->post("/centre/quality/incidents/{$i->id}/why", ['causes' => ['paper', 'rush']])->assertSessionHas('message.kind', 'done');
    }
    $extra = ($this->props)(($this->as)(Q_LEAD)->get("/centre/safety/incidents/{$two->id}"))['extra'];
    expect($extra['causes'])->toBe(['rush', 'paper'])->and($extra['before']['kind'])->toBe(1)->and($extra['before']['same'][0]['number'])->toBe($one->number);
    // Whoever reported it sees that something happens, not this.
    expect(($this->props)(($this->as)(Q_NURSE)->get("/centre/safety/incidents/{$two->id}"))['extra'])->toBeNull();
    ($this->as)(Q_NURSE)->post("/centre/quality/incidents/{$two->id}/why", ['causes' => ['rush']])->assertForbidden();
});

it('tells the team without names, and counts how many have read it', function (): void {
    $i = ($this->incident)(more: ['patient' => $this->patients[0]->id]);
    $tell = fn (string $words, array $more = []): TestResponse => ($this->as)(Q_LEAD)->post('/centre/quality/lessons', ['key' => ($this->uuid)(), 'incident' => $i->id, 'title' => 'Ask for the birth date', 'words' => $words, 'nameless' => true, ...$more]);
    $tell('Thandi Radebe opened the wrong file.')->assertSessionHas('message.kind', 'stopped');
    $tell('The file of KHUMALO was open.')->assertSessionHas('message.kind', 'stopped');
    $tell('Two files were mixed up.', ['nameless' => false])->assertSessionHasErrors('nameless');
    $tell('Two files were mixed up. We ask for the birth date.')->assertSessionHas('message.kind', 'done');
    $tell('Once more the same thing.')->assertSessionHas('message.kind', 'stopped');
    $lesson = ($this->in)(fn () => Lesson::query()->sole());
    $board = ($this->props)(($this->as)(Q_DESK)->get('/centre/quality'))['board'];
    expect($board['numbers']['unread'])->toBe(1)->and($board['lessons'][0]['readers'])->toBeNull()->and($board['lead'])->toBeFalse()->and($board['tasks'])->toBe([])->and($board['causes'])->toBe([]);
    ($this->as)(Q_DESK)->post("/centre/quality/lessons/{$lesson->id}/read")->assertSessionHas('message.kind', 'done');
    ($this->as)(Q_DESK)->post("/centre/quality/lessons/{$lesson->id}/read");
    expect(($this->props)(($this->as)(Q_LEAD)->get('/centre/quality'))['board']['lessons'][0]['readers'])->toBe(2);
    ($this->as)(Q_DESK)->delete("/centre/quality/lessons/{$lesson->id}")->assertForbidden();
    ($this->as)(Q_LEAD)->delete("/centre/quality/lessons/{$lesson->id}");
    expect(($this->props)(($this->as)(Q_DESK)->get('/centre/quality'))['board']['lessons'])->toBe([]);
});

it('says when there are more infections than usual, once, and tells no name in the message', function (): void {
    $k = ($this->kind)();
    ($this->ill)($k, 0, '2027-07-20')->assertSessionHas('message.kind', 'done');
    ($this->ill)($k, 1)->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn () => InfectionAlarm::query()->count()))->toBe(0);
    ($this->ill)($k, 2)->assertSessionHas('message.kind', 'done');
    ($this->ill)($k, 1)->assertSessionHas('message.kind', 'stopped');
    ($this->as)(Q_NURSE)->post('/centre/infections', ['key' => ($this->uuid)(), 'kind' => $k->id, 'who' => 'staff', 'began' => '2027-09-15', 'sure' => false, 'from' => 'unknown'])->assertSessionHas('message.kind', 'done');
    ($this->in)(function (): void {
        $alarm = InfectionAlarm::query()->sole();
        expect($alarm->only(['count', 'usual']))->toBe(['count' => 2, 'usual' => 2]);
        $sent = CentreMessage::query()->where('template', 'care_now')->get();
        // The owner and the quality lead, once each.
        expect($sent)->toHaveCount(2)->and(json_encode($sent->pluck('values')))->not->toContain('Wound');
    });
    $alarm = ($this->in)(fn () => InfectionAlarm::query()->sole());
    ($this->as)(Q_LEAD)->post('/centre/quality/tasks', ['key' => ($this->uuid)(), 'title' => 'Clean Room 2 twice a day', 'who' => $this->staff['Thandi Radebe'], 'due' => '2027-09-16', 'about' => 'alarm', 'of' => $alarm->id]);
    ($this->as)(Q_LEAD)->post("/centre/infections/alarms/{$alarm->id}", ['words' => 'The dressing trolley was not cleaned.'])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(Q_NURSE)->post('/centre/quality/tasks/'.($this->in)(fn () => QualityTask::query()->sole()->id).'/done', ['note' => 'Done each day']);
    ($this->as)(Q_LEAD)->post("/centre/infections/alarms/{$alarm->id}", ['words' => 'The dressing trolley was not cleaned.'])->assertSessionHas('message.title', 'Closed');
    // Something else is not counted.
    $wrong = ($this->in)(fn () => Infection::query()->where('patient_id', $this->patients[2]->id)->sole());
    ($this->as)(Q_NURSE)->post("/centre/infections/{$wrong->id}/end", ['wrong' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->props)(($this->as)(Q_LEAD)->get('/centre/infections'))['board']['kinds'][0])->toMatchArray(['now' => 2]);
});

it('reminds of the official report and never says that it was sent by itself', function (): void {
    ($this->as)(Q_LEAD)->post('/centre/infections/kinds', ['name' => 'X', 'least' => 2, 'days' => 14, 'report' => 24])->assertSessionHasErrors('looked');
    $k = ($this->kind)('Has to be reported', ['report' => 24]);
    ($this->ill)($k, 0)->assertSessionHas('message.title', 'On the list. Now report it');
    $one = ($this->in)(fn () => Infection::query()->sole());
    $row = fn (string $phone): array => ($this->props)(($this->as)($phone)->get('/centre/infections'))['board'];
    expect($row(Q_NURSE)['rows'][0]['report'])->toMatchArray(['until' => '16 Sep, 10:00', 'late' => false, 'done' => null]);
    $this->travel(25)->hours();
    expect($row(Q_NURSE)['rows'][0]['report']['late'])->toBeTrue()->and($row(Q_NURSE)['numbers']['report'])->toBe(1);
    ($this->as)(Q_NURSE)->post("/centre/infections/{$one->id}/reported", ['number' => 'N-1'])->assertSessionHasErrors('sent');
    // The list changes: what stands on the list keeps its own time.
    ($this->as)(Q_LEAD)->put("/centre/infections/kinds/{$k->id}", ['name' => 'Has to be reported', 'least' => 2, 'days' => 14, 'report' => 0, 'looked' => true, 'active' => true]);
    expect($row(Q_NURSE)['numbers']['report'])->toBe(1);
    ($this->as)(Q_NURSE)->post("/centre/infections/{$one->id}/reported", ['number' => 'N-1', 'sent' => true])->assertSessionHas('message.kind', 'done');
    expect($row(Q_NURSE)['numbers']['report'])->toBe(0);
});

it('shows who is ill only to those who need it', function (): void {
    ($this->ill)(($this->kind)(), 0);
    $see = fn (string $phone): array => ($this->props)(($this->as)($phone)->get('/centre/infections'))['board'];
    expect($see(Q_NURSE)['rows'][0]['name'])->toContain('Khumalo')
        // The quality lead may not open files: the number is enough.
        ->and($see(Q_LEAD)['rows'][0])->toMatchArray(['name' => 'File '.$this->patients[0]->file_number, 'patient' => null])
        ->and($see(Q_OWNER)['rows'])->toBe([])->and($see(Q_OWNER)['numbers']['open'])->toBe(1);
    ($this->as)(Q_DESK)->get('/centre/infections')->assertForbidden();
    // Keep apart stands in the file for the care team only.
    $file = "/centre/patients/{$this->patients[0]->id}";
    expect(($this->props)(($this->as)(Q_NURSE)->get($file))['apart'])->toBe(['Wound infection'])->and(($this->props)(($this->as)(Q_DESK)->get($file))['apart'])->toBeNull();
    ($this->in)(fn () => expect(DB::table('infections')->value('words'))->toBeNull());
});

it('shows nothing of another centre', function (): void {
    ($this->ill)(($this->kind)(), 0);
    ($this->list)();
    $other = openCentre('Moonlight', '0821633009');
    expect(($this->in)(fn (): array => [Infection::query()->count(), CheckList::query()->count(), InfectionKind::query()->count()], $other))->toBe([0, 0, 0]);
});

it('closes the pages when the function goes back, and Safety goes on', function (): void {
    $i = ($this->incident)();
    ($this->turn)('back');
    foreach (['/centre/quality', '/centre/infections'] as $path) {
        ($this->as)(Q_LEAD)->get($path)->assertNotFound();
    }
    $page = ($this->props)(($this->as)(Q_LEAD)->get("/centre/safety/incidents/{$i->id}"));
    expect($page['extra'])->toBeNull()->and($page['quality'])->toBeNull();
    expect(($this->props)(($this->as)(Q_NURSE)->get("/centre/patients/{$this->patients[0]->id}"))['apart'])->toBeNull();
});
