<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Account;
use App\Identity\Phone;
use App\Lab\LabOrder;
use App\Lab\LabPlace;
use App\Lab\LabTest;
use App\Messages\CentreMessage;
use App\Notes\Note;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\Ward;
use App\Wards\WardAccessRule;
use App\Wards\WardCall;
use App\Wards\WardSet;
use App\Wards\WardTask;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

const WROUND_OWNER = '0821940001';
const WROUND_DOCTOR = '0821940002';
const WROUND_SECOND = '0821940003';
const WROUND_NURSE = '0821940004';
const WROUND_PORTER = '0821940005';
const WROUND_LEAD = '0821940006';
const WROUND_NEXT = '0821940007';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-13 08:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', WROUND_OWNER, 'hospital');
    $this->turn = fn (string ...$keys) => array_map(fn (string $k) => Update::query()->updateOrCreate(['key' => $k], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]), $keys);
    ($this->turn)('wards', 'ward-round', 'laboratory', 'follow-ups');
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[WROUND_DOCTOR, 'Dr Zulu', ['ward-doctor']], [WROUND_SECOND, 'Dr Khumalo', ['ward-doctor']], [WROUND_NURSE, 'Grace', ['ward-nurse']], [WROUND_PORTER, 'Pam', ['porter-cleaning-and-kitchen']], [WROUND_LEAD, 'Zodwa', ['ward-manager']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->staff = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->name => $m->id])->all();
        $register = fn (string $name, int $n) => app(PatientBook::class)->register(new PatientDetails($name, 'Sibiya', '1983-02-25', 'female', 'none', null, (string) Phone::from('082194010'.$n), 'cash', null, 'yes'), [], 40, $owner)->id;
        $this->ward = Ward::create(['name' => 'Ward A'])->id;
        [$this->patient, $this->other, $this->outside] = [$register('Nomvula', 1), $register('Bongani', 2), $register('Zanele', 3)];
        $lay = function (string $patient, string $bed, int $number): string {
            $stay = Stay::create(['number' => $number, 'patient_id' => $patient, 'why' => 'Reason', 'state' => 'in', 'asked_by' => $this->staff['Dr Zulu'], 'asked_at' => now()->subDays(2), 'in_at' => now()->subDays(2), 'key' => (string) str()->uuid()])->id;
            BedTime::create(['stay_id' => $stay, 'patient_id' => $patient, 'bed_id' => Bed::create(['ward_id' => $this->ward, 'name' => $bed])->id, 'from_at' => now()->subDays(2), 'given_by' => $this->staff['Dr Zulu']]);

            return $stay;
        };
        [$this->stay, $this->stayB] = [$lay($this->patient, '1', 7), $lay($this->other, '2', 8)];
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/beds/round');
    $this->board = fn (string $phone = WROUND_DOCTOR): array => ($this->as)($phone)->get('/centre/beds/round')->assertOk()->viewData('page')['props']['round'];
    $this->page = fn (string $phone = WROUND_DOCTOR): array => ($this->as)($phone)->get("/centre/stays/{$this->stay}/round")->assertOk()->viewData('page')['props']['round'];
    $this->sign = fn (string $phone, string $patient) => ($this->as)($phone)->post("/centre/patients/{$patient}/notes", ['body' => ['found' => 'Slept well'], 'key' => (string) str()->uuid()]);
    $this->call = fn (array $more = [], string $by = WROUND_NURSE) => ($this->as)($by)->post("/centre/stays/{$this->stay}/calls", ['doctor' => $this->staff['Dr Zulu'], 'urgency' => 'soon', 'what' => 'Secretly dizzy', 'now' => 'Lies down', 'ask' => 'Please come', 'key' => (string) str()->uuid(), ...$more]);
    $this->step = fn (string $step, string $by, array $said = []) => ($this->as)($by)->post('/centre/beds/round/calls/'.($this->in)(fn (): string => WardCall::query()->orderByDesc('created_at')->firstOrFail()->id)."/{$step}", $said);
    $this->state = fn (): array => ($this->in)(fn (): array => WardCall::query()->orderByDesc('created_at')->firstOrFail()->only(['state', 'doctor_id', 'answered_by']));
    $this->rule = fn (array $more = [], string $by = WROUND_OWNER) => ($this->as)($by)->post('/centre/beds/round/rule', ['minutes' => ['now' => 10, 'soon' => 30, 'today' => 300], 'name' => 'Dr Next', 'phone' => WROUND_NEXT, 'words' => 'Clinical lead, 1 September', ...$more]);
    $this->write = fn (array $lines, array $more = [], string $by = WROUND_DOCTOR) => ($this->as)($by)->post('/centre/beds/sets', ['name' => 'First day', 'lines' => $lines, ...$more]);
    $this->newest = fn (): string => ($this->in)(fn (): string => WardSet::query()->orderByDesc('created_at')->orderByDesc('id')->firstOrFail()->id);
    $this->order = fn (array $more = [], string $by = WROUND_DOCTOR) => ($this->as)($by)->post("/centre/stays/{$this->stay}/orders", ['set' => null, 'tests' => [], 'tasks' => [], 'key' => (string) str()->uuid(), ...$more]);
});

it('is off until it is turned on', function (): void {
    Update::query()->whereKey('ward-round')->delete();

    foreach (['/centre/beds/round', '/centre/beds/sets', "/centre/stays/{$this->stay}/round"] as $path) {
        ($this->as)(WROUND_DOCTOR)->get($path)->assertNotFound();
    }

    ($this->call)()->assertNotFound();
    ($this->as)(WROUND_DOCTOR)->get("/centre/patients/{$this->patient}/story")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('round', null));
});

describe('the round', function (): void {
    it('counts somebody as seen when a doctor signed a note about today', function (): void {
        expect(array_column(($this->board)()['rows'], 'seen'))->toBe([null, null]);
        ($this->sign)(WROUND_NURSE, $this->patient)->assertSessionHas('message.kind', 'done');
        // A note of a nurse is not a round.
        expect(array_column(($this->board)()['rows'], 'seen'))->toBe([null, null]);
        $this->travel(5)->minutes();
        ($this->sign)(WROUND_DOCTOR, $this->patient)->assertSessionHas('message.kind', 'done');
        $b = ($this->board)();
        expect($b['rows'][0]['id'])->toBe($this->stayB)->and($b['rows'][1]['seen'])->toBe(['by' => 'Dr Zulu', 'at' => '08:05'])->and($b['chart']['seen'][13])->toBe(1)->and($b['chart']['there'][13])->toBe(2);
        expect(($this->page)()['next']['id'])->toBe($this->stayB);
        // Tomorrow it begins again.
        $this->travel(1)->days();
        expect(array_column(($this->board)()['rows'], 'seen'))->toBe([null, null])->and(($this->board)()['rows'][0]['last'])->toBe('2027-09-13');
    });

    it('opens the story for the ward staff, and only of people with a stay', function (): void {
        foreach ([WROUND_DOCTOR, WROUND_NURSE] as $phone) {
            ($this->as)($phone)->get("/centre/patients/{$this->patient}/story")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('centre/Story')->where('round', $this->stay));
            ($this->as)($phone)->get("/centre/patients/{$this->patient}/passport")->assertOk();
            ($this->as)($phone)->get("/centre/patients/{$this->outside}/story")->assertForbidden();
            ($this->sign)($phone, $this->outside)->assertForbidden();
            ($this->as)($phone)->get("/centre/patients/{$this->patient}")->assertForbidden();
            ($this->as)($phone)->get('/centre/patients')->assertForbidden();
        }

        ($this->as)(WROUND_PORTER)->get("/centre/patients/{$this->patient}/story")->assertForbidden();
        // A while after the stay late results still need somebody. Then it closes.
        ($this->in)(fn () => Stay::query()->whereKey($this->stay)->update(['state' => 'gone', 'way' => 'home', 'ended_at' => now()]));
        ($this->as)(WROUND_DOCTOR)->get("/centre/patients/{$this->patient}/story")->assertOk();
        $this->travel(31)->days();
        ($this->as)(WROUND_DOCTOR)->get("/centre/patients/{$this->patient}/story")->assertForbidden();
    });

    it('follows the rule of the hospital about wards', function (): void {
        ($this->turn)('ward-access');
        ($this->in)(fn () => WardAccessRule::create(['on' => true, 'before_minutes' => 30, 'after_minutes' => 30, 'open_minutes' => 60, 'always' => ['ward-doctor'], 'words' => 'x', 'made_by' => $this->staff['Dr Zulu']]));
        ($this->as)(WROUND_NURSE)->get("/centre/stays/{$this->stay}/round")->assertInertia(fn (AssertableInertia $p) => $p->component('centre/WardDoor'));
        ($this->as)(WROUND_NURSE)->get("/centre/patients/{$this->patient}/story")->assertInertia(fn (AssertableInertia $p) => $p->component('centre/WardDoor'));
        $b = ($this->board)(WROUND_NURSE);
        expect($b['rows'])->toBe([])->and($b['elsewhere'])->toBe(2);
        ($this->call)()->assertSessionHas('message.title', 'Another ward');
        expect(($this->board)()['rows'])->toHaveCount(2);
    });

    it('is not for a porter', function (): void {
        ($this->as)(WROUND_PORTER)->get('/centre/beds/round')->assertForbidden();
        ($this->as)(WROUND_PORTER)->get('/centre/beds/sets')->assertForbidden();
        ($this->call)(by: WROUND_PORTER)->assertForbidden();
    });
});

describe('a call to a doctor', function (): void {
    it('goes out without a word about the patient', function (): void {
        ($this->call)()->assertSessionHas('message.kind', 'done');
        [$to, $text] = ($this->in)(function (): array {
            $m = CentreMessage::query()->where('template', 'ward_call')->sole();

            return [$m->phone, (string) json_encode($m->values)];
        });
        expect($to)->toBe((string) Phone::from(WROUND_DOCTOR))->and($text)->not->toContain('Nomvula')->not->toContain('dizzy')->not->toContain('Ward A');
        // What can wait for the round is no message.
        ($this->call)(['urgency' => 'today']);
        expect(($this->in)(fn (): int => CentreMessage::query()->where('template', 'ward_call')->count()))->toBe(1)->and(($this->board)()['calls'])->toHaveCount(2);
        ($this->as)(WROUND_DOCTOR)->get('/centre')->assertInertia(fn (AssertableInertia $p) => $p->where('beds', 2)->where('wardCalls', 2));
        ($this->in)(fn () => expect(Activity::query()->where('action', 'round.called')->first()?->patient_id)->toBe($this->patient)->and(DB::table('ward_calls')->value('what'))->not->toContain('dizzy'));
    });

    it('needs a doctor, a reason and what is needed, and counts once when tapped twice', function (): void {
        ($this->call)(['what' => '', 'ask' => '', 'urgency' => '', 'doctor' => ''])->assertSessionHasErrors(['what', 'ask', 'urgency', 'doctor']);
        ($this->call)(['doctor' => $this->staff['Grace']])->assertSessionHasErrors('doctor');
        ($this->call)(by: WROUND_DOCTOR)->assertSessionHasErrors(['doctor' => 'Choose somebody else than yourself.']);
        $key = (string) str()->uuid();
        ($this->call)(['key' => $key]);
        ($this->call)(['key' => $key]);
        expect(($this->in)(fn (): int => WardCall::query()->count()))->toBe(1);
    });

    it('is answered by a doctor, and ends at the bed', function (): void {
        ($this->call)();
        ($this->step)('coming', WROUND_NURSE)->assertSessionHas('message.kind', 'stopped');
        $this->travel(4)->minutes();
        ($this->step)('coming', WROUND_SECOND)->assertSessionHas('message.kind', 'done');
        // Whoever comes has it now.
        expect(($this->state)())->toMatchArray(['state' => 'coming', 'doctor_id' => $this->staff['Dr Khumalo'], 'answered_by' => $this->staff['Dr Khumalo']]);
        $this->travel(6)->minutes();
        ($this->step)('here', WROUND_NURSE)->assertSessionHas('message.kind', 'done');
        $b = ($this->board)();
        expect($b['middle'])->toBe(4)->and($b['calls'][0]['state'])->toBe('here')->and(array_column($b['calls'][0]['lines'], 'kind'))->toBe(['asked', 'coming', 'here']);
        ($this->step)('coming', WROUND_DOCTOR)->assertSessionHas('message.kind', 'stopped');
    });

    it('can be answered in words, given away, or taken back with a reason', function (): void {
        ($this->call)();
        ($this->step)('said', WROUND_DOCTOR)->assertSessionHasErrors('words');
        ($this->step)('pass', WROUND_DOCTOR, ['to' => $this->staff['Grace']])->assertSessionHasErrors('to');
        ($this->step)('pass', WROUND_DOCTOR, ['to' => $this->staff['Dr Zulu']])->assertSessionHas('message.kind', 'stopped');
        ($this->step)('pass', WROUND_DOCTOR, ['to' => $this->staff['Dr Khumalo'], 'words' => 'I am in theatre'])->assertSessionHas('message.kind', 'done');
        // Nobody has answered yet: the time runs on.
        expect(($this->state)())->toMatchArray(['state' => 'open', 'doctor_id' => $this->staff['Dr Khumalo'], 'answered_by' => null])->and(($this->in)(fn (): int => CentreMessage::query()->where('template', 'ward_call')->count()))->toBe(2);
        ($this->step)('said', WROUND_SECOND, ['words' => 'Let her lie down, I come at ten'])->assertSessionHas('message.kind', 'done');
        // The clock stands still in a test. Without this step it would be chance which call is the newest.
        $this->travel(1)->minutes();
        ($this->call)();
        ($this->step)('off', WROUND_NURSE)->assertSessionHasErrors('words');
        ($this->step)('off', WROUND_NURSE, ['words' => 'She is well again'])->assertSessionHas('message.kind', 'done');
        // Nobody answered this one, so it does not count as an answer.
        expect(($this->state)()['answered_by'])->toBeNull();
    });

    it('has no time of ours, and tells the next person after the time of the hospital', function (): void {
        ($this->call)();
        $this->travel(5)->hours();
        $this->artisan('wards:calls')->assertSuccessful();
        expect(($this->board)()['calls'][0]['left'])->toBeNull()->and(($this->in)(fn (): int => CentreMessage::query()->where('template', 'ward_call_late')->count()))->toBe(0);
        ($this->rule)(by: WROUND_LEAD)->assertForbidden();
        ($this->rule)(['minutes' => ['now' => 40, 'soon' => 30, 'today' => 300]])->assertSessionHasErrors('minutes.soon');
        ($this->rule)(['phone' => '12'])->assertSessionHasErrors('phone');
        ($this->rule)(['words' => ''])->assertSessionHasErrors('words');
        ($this->rule)()->assertSessionHas('message.kind', 'done');
        ($this->call)();
        $this->travel(29)->minutes();
        $this->artisan('wards:calls');
        expect(($this->board)()['rows'][0]['call'])->toBe('open');
        $this->travel(2)->minutes();
        $this->artisan('wards:calls');
        $this->artisan('wards:calls');
        $phones = ($this->in)(fn (): array => CentreMessage::query()->where('template', 'ward_call_late')->get()->map(fn (CentreMessage $m): string => $m->phone)->all());
        $b = ($this->board)();
        expect($phones)->toBe([(string) Phone::from(WROUND_NEXT)])->and($b['rows'][0]['call'])->toBe('late')->and($b['calls'][0]['left'])->toBe(-1)->and(array_column($b['calls'][0]['lines'], 'kind'))->toBe(['asked', 'late']);
    });

    it('cannot be changed afterwards', function (): void {
        ($this->call)();
        expect(fn () => ($this->in)(fn () => DB::table('ward_call_lines')->update(['kind' => 'here'])))->toThrow(QueryException::class)->and(fn () => ($this->in)(fn () => DB::table('ward_calls')->delete()))->toThrow(QueryException::class)->and(fn () => ($this->in)(fn () => DB::table('ward_orders')->update(['set_id' => null])))->toThrow(QueryException::class);
    });

    it('is not possible after the stay', function (): void {
        ($this->in)(fn () => Stay::query()->whereKey($this->stay)->update(['state' => 'gone', 'way' => 'home', 'ended_at' => now()]));
        ($this->call)()->assertSessionHas('message.kind', 'stopped');
        ($this->order)(['tasks' => [['words' => 'Weigh her', 'due' => 'today']]])->assertSessionHas('message.kind', 'stopped');
    });
});

describe('sets of orders', function (): void {
    beforeEach(function (): void {
        ($this->in)(function (): void {
            $own = LabPlace::create(['name' => 'Own laboratory', 'own' => true, 'phone' => '', 'active' => true]);
            $far = LabPlace::create(['name' => 'Far laboratory', 'own' => false, 'phone' => '', 'active' => true]);
            $test = fn (LabPlace $l, string $name, bool $careful = false): string => LabTest::create(['lab_id' => $l->id, 'name' => $name, 'tube' => 'purple', 'keep' => 'room', 'hours' => null, 'prepare' => '', 'alone' => false, 'active' => true, 'careful' => $careful, 'copied_on' => '2027-09-01', 'copied_by' => $this->staff['Dr Zulu']])->id;
            [$this->blood, $this->far, $this->careful] = [$test($own, 'Blood count'), $test($far, 'Far test'), $test($own, 'Careful test', true)];
        });
        $this->lines = [['kind' => 'test', 'test' => $this->blood], ['kind' => 'test', 'test' => $this->far], ['kind' => 'task', 'words' => 'Weigh the patient', 'due' => 'today'], ['kind' => 'think', 'words' => 'Whom may we call?']];
    });

    it('are written by the hospital and signed by another doctor', function (): void {
        ($this->write)($this->lines, by: WROUND_NURSE)->assertForbidden();
        ($this->write)([])->assertSessionHasErrors('lines');
        ($this->write)([['kind' => 'task', 'words' => '', 'due' => 'today']])->assertSessionHasErrors('lines.0.words');
        ($this->write)([['kind' => 'test', 'test' => $this->careful]])->assertSessionHas('message.kind', 'stopped');
        ($this->write)([['kind' => 'task', 'words' => 'Give 500 mg twice', 'due' => 'now']])->assertSessionHas('message.kind', 'stopped');
        ($this->write)($this->lines)->assertSessionHas('message.kind', 'done');
        $set = ($this->newest)();
        ($this->order)(['set' => $set, 'tasks' => [['words' => 'Weigh the patient', 'due' => 'today']]])->assertSessionHas('message.kind', 'stopped');
        ($this->as)(WROUND_DOCTOR)->post("/centre/beds/sets/{$set}/sign", ['read' => true])->assertSessionHas('message.kind', 'stopped');
        ($this->as)(WROUND_LEAD)->post("/centre/beds/sets/{$set}/sign", ['read' => true])->assertForbidden();
        ($this->as)(WROUND_SECOND)->post("/centre/beds/sets/{$set}/sign", ['read' => false])->assertSessionHasErrors('read');
        ($this->as)(WROUND_SECOND)->post("/centre/beds/sets/{$set}/sign", ['read' => true])->assertSessionHas('message.kind', 'done');
        expect(fn () => ($this->in)(fn () => WardSet::query()->whereKey($set)->update(['name' => 'Other'])))->toThrow(QueryException::class)
            ->and(fn () => ($this->in)(fn () => WardSet::create(['name' => 'Own', 'lines' => [], 'made_by' => $this->staff['Dr Zulu'], 'signed_by' => $this->staff['Dr Zulu'], 'signed_at' => now()])))->toThrow(QueryException::class);
    });

    it('keep the old version until the new one is signed', function (): void {
        ($this->write)($this->lines);
        $old = ($this->newest)();
        ($this->as)(WROUND_SECOND)->post("/centre/beds/sets/{$old}/sign", ['read' => true]);
        $this->travel(1)->minutes();
        ($this->write)([['kind' => 'task', 'words' => 'Only this', 'due' => 'now']], ['replaces' => $old, 'name' => 'First day, new']);
        $new = ($this->newest)();
        expect(array_column(($this->page)()['sets'], 'id'))->toBe([$old]);
        ($this->as)(WROUND_SECOND)->post("/centre/beds/sets/{$new}/sign", ['read' => true]);
        expect(array_column(($this->page)()['sets'], 'id'))->toBe([$new]);
        ($this->order)(['set' => $old, 'tasks' => [['words' => 'Weigh the patient', 'due' => 'today']]])->assertSessionHas('message.kind', 'stopped');
        ($this->as)(WROUND_LEAD)->post("/centre/beds/sets/{$new}/off")->assertSessionHas('message.kind', 'done');
        expect(($this->page)()['sets'])->toBe([])->and(($this->in)(fn (): int => WardSet::query()->count()))->toBe(2);
    });

    it('order only what was ticked', function (): void {
        ($this->write)($this->lines);
        $set = ($this->newest)();
        ($this->as)(WROUND_SECOND)->post("/centre/beds/sets/{$set}/sign", ['read' => true]);
        ($this->order)(['set' => $set])->assertSessionHasErrors('lines');
        ($this->order)(['set' => $set, 'tests' => [$this->blood]], WROUND_NURSE)->assertForbidden();
        ($this->order)(['set' => $set, 'tests' => [$this->careful], 'reason' => 'Weak'])->assertSessionHas('message.kind', 'stopped');
        ($this->order)(['set' => $set, 'tests' => [$this->blood]])->assertSessionHasErrors('reason');
        ($this->order)(['set' => $set, 'tests' => [$this->far], 'reason' => 'Weak'])->assertSessionHasErrors('by');
        ($this->order)(['tasks' => [['words' => 'Give 2 tablets', 'due' => 'now']]])->assertSessionHas('message.kind', 'stopped');
        ($this->order)(['tasks' => [['words' => 'x', 'due' => 'now']]])->assertSessionHasErrors('tasks.0.words');
        expect(($this->in)(fn (): int => LabOrder::query()->count() + WardTask::query()->count()))->toBe(0);
        $key = (string) str()->uuid();
        $said = ['set' => $set, 'tests' => [$this->blood], 'tasks' => [['words' => 'Weigh the patient', 'due' => 'today'], ['words' => 'My own task', 'due' => 'now']], 'reason' => 'Weak', 'key' => $key];
        ($this->order)($said)->assertSessionHas('message.kind', 'done');
        ($this->order)($said);
        expect(($this->in)(fn (): array => [LabOrder::query()->count(), WardTask::query()->count()]))->toBe([1, 2])->and(array_column(($this->page)(WROUND_NURSE)['tasks'], 'words'))->toBe(['Weigh the patient', 'My own task']);
        // The same test a short time later: look again first.
        ($this->order)(['set' => $set, 'tests' => [$this->blood], 'reason' => 'Weak'])->assertSessionHasErrors('sure');
        ($this->order)(['set' => $set, 'tests' => [$this->blood], 'reason' => 'Weak', 'sure' => true])->assertSessionHas('message.kind', 'done');
    });

    it('give the ward tasks that end once, with a name', function (): void {
        ($this->order)(['tasks' => [['words' => 'Weigh the patient', 'due' => 'today'], ['words' => 'Ask the family', 'due' => 'stay']]]);
        [$a, $b] = array_column(($this->page)()['tasks'], 'id');
        $end = fn (string $task, string $how, string $by, array $said = []) => ($this->as)($by)->post("/centre/stays/{$this->stay}/tasks/{$task}/{$how}", $said);
        $end($a, 'done', WROUND_NURSE)->assertSessionHas('message.kind', 'done');
        $end($a, 'done', WROUND_NURSE)->assertSessionHas('message.kind', 'stopped');
        $end($b, 'off', WROUND_NURSE, ['words' => 'No'])->assertSessionHas('message.kind', 'stopped');
        $end($b, 'off', WROUND_DOCTOR)->assertSessionHasErrors('words');
        $end($b, 'off', WROUND_DOCTOR, ['words' => 'They were here'])->assertSessionHas('message.kind', 'done');
        // A task of another stay is not found here.
        ($this->as)(WROUND_NURSE)->post("/centre/stays/{$this->stayB}/tasks/{$b}/done")->assertNotFound();
        expect(($this->board)()['rows'][0]['tasks'])->toBe(0);
    });
});

it('has the same steps in the care app', function (): void {
    ($this->call)();
    $phone = function (string $of): string {
        $t = Account::forPhone(Phone::from($of))->createToken('phone');
        $t->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();
        app('auth')->forgetGuards();

        return $t->plainTextToken;
    };
    $base = "/api/v1/centres/{$this->centre->id}";
    $this->flushSession()->withToken($phone(WROUND_DOCTOR))->getJson("{$base}/ward-round")->assertOk()->assertJsonPath('page.calls.0.what', 'Secretly dizzy');
    $id = $this->getJson("{$base}/stays/{$this->stay}/round")->assertOk()->assertJsonPath('page.place', 'Ward A, bed 1')->json('page.calls.0.id');
    $this->postJson("{$base}/ward-round/calls/{$id}/said")->assertStatus(422)->assertJsonValidationErrors('words');
    $this->postJson("{$base}/ward-round/calls/{$id}/coming")->assertOk()->assertJsonPath('message.kind', 'done');
    $this->getJson("{$base}/patients/{$this->patient}/story")->assertOk();
    $this->getJson("{$base}/patients/{$this->outside}/story")->assertForbidden();
    app('auth')->forgetGuards();
    $this->withToken($phone(WROUND_NURSE))->postJson("{$base}/stays/{$this->stay}/calls", ['doctor' => $this->staff['Dr Zulu'], 'urgency' => 'now', 'what' => 'Again', 'ask' => 'Come', 'key' => (string) str()->uuid()])->assertOk();
    app('auth')->forgetGuards();
    $this->withToken($phone(WROUND_PORTER))->getJson("{$base}/ward-round")->assertForbidden();
});

it('has a demo', function (): void {
    $this->artisan('demo:centre', ['phone' => '0821940099', 'name' => 'Demo hospital', '--beds' => '', '--round' => '0821940098'])->assertSuccessful();
    $demo = Centre::query()->where('name', 'Demo hospital')->sole();
    $page = at($this, '0821940098', $demo)->get('/centre/beds/round')->assertOk()->viewData('page')['props']['round'];
    expect(array_count_values(array_column($page['calls'], 'state')))->toBe(['open' => 2, 'coming' => 1])->and($page['toSign'])->toBe(1)->and(count(array_filter($page['rows'], fn (array $r): bool => $r['seen'] !== null)))->toBe(2);
    app(CentreContext::class)->run($demo->id, fn () => expect(Note::query()->count())->toBeGreaterThan(2));
});
