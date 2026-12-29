<?php

declare(strict_types=1);

use App\Care\VitalSigns;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\ScoreDesk;
use App\Wards\ShiftDesk;
use App\Wards\Stay;
use App\Wards\Ward;
use App\Wards\WardCare;
use App\Wards\WardScore;
use App\Wards\WardScoreRule;
use App\Wards\WardTask;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const WNURSE_OWNER = '0821970001';
const WNURSE_GRACE = '0821970002';
const WNURSE_THABO = '0821970003';
const WNURSE_DESK = '0821970004';
const WNURSE_DOCTOR = '0821970005';
const WNURSE_LEAD = '0821970006';

/** Numbers that nobody could take for real ones. */
function wnurseRule(array $more = []): array
{
    return ['replaces' => null, 'name' => 'Made up', 'source' => 'Invented for a test', 'from' => 16, 'to' => null, 'pregnant' => false,
        'parts' => ['pulse' => [['to' => '30', 'points' => '4'], ['to' => '222', 'points' => '0'], ['to' => '', 'points' => '5']], 'temperature' => [['to' => '39,5', 'points' => '0'], ['to' => '', 'points' => '2']], 'awake' => ['alert' => '0', 'confused' => '6', 'voice' => '6', 'pain' => '6', 'none' => '6']],
        'steps' => [['from' => 0, 'one' => null, 'again' => 480, 'call' => '', 'words' => 'Go on'], ['from' => 5, 'one' => 4, 'again' => 60, 'call' => 'soon', 'words' => 'Call the doctor of the ward']], ...$more];
}

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-20 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', WNURSE_OWNER, 'hospital');

    foreach (['wards', 'ward-round', 'ward-nurse', 'ward-paper'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[WNURSE_GRACE, 'Grace', ['ward-nurse']], [WNURSE_THABO, 'Thabo', ['ward-nurse']], [WNURSE_DESK, 'Rita', ['receptionist']], [WNURSE_DOCTOR, 'Dr Zulu', ['ward-doctor']], [WNURSE_LEAD, 'Lead', ['ward-manager']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $of = fn (string $name): string => StaffMember::query()->get()->firstWhere('name', $name)->id;
        [$this->grace, $this->thabo, $this->doctor] = [$of('Grace'), $of('Thabo'), $of('Dr Zulu')];
        $ward = Ward::create(['name' => 'Ward A'])->id;

        foreach ([['Nomvula', 'female', '1950-02-20'], ['Sipho', 'male', '1980-02-20'], ['Lwazi', 'male', '2020-02-20'], ['Thandi', 'female', '1995-02-20']] as $i => [$first, $sex, $born]) {
            $patient = app(PatientBook::class)->register(new PatientDetails($first, 'Dube', $born, $sex, 'none', null, null, 'cash', null, null), [], 40, $owner)->id;
            $stay = Stay::create(['number' => $i + 1, 'patient_id' => $patient, 'why' => 'A test', 'state' => 'in', 'asked_by' => $owner->id, 'asked_at' => now()->subDay(), 'in_at' => now()->subDay(), 'key' => (string) str()->uuid()])->id;
            BedTime::create(['stay_id' => $stay, 'patient_id' => $patient, 'bed_id' => Bed::create(['ward_id' => $ward, 'name' => (string) ($i + 1)])->id, 'from_at' => now()->subDay(), 'until_at' => null, 'given_by' => $owner->id]);
            $this->{$first} = $stay;
        }
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/beds/shift');
    $this->post = fn (string $path, array $said, string $by = WNURSE_GRACE) => ($this->as)($by)->post("/centre/{$path}", ['key' => (string) str()->uuid(), ...$said]);
    $this->board = fn (string $by = WNURSE_GRACE): array => ($this->as)($by)->get('/centre/beds/shift')->assertOk()->viewData('page')['props']['shift'];
    $this->chart = fn (string $stay): array => ($this->as)(WNURSE_GRACE)->get("/centre/stays/{$stay}/chart")->assertOk()->viewData('page')['props']['chart'];
    $this->person = fn (string $stay, string $by = WNURSE_GRACE): array => collect(($this->board)($by)['people'])->firstWhere('id', $stay);
    $this->tasks = fn (string $stay): array => collect(($this->board)()['tasks'])->where('stay', $stay)->values()->all();
    $this->rule = function (array $more = []): string {
        ($this->post)('beds/scores', wnurseRule($more), WNURSE_LEAD)->assertSessionHasNoErrors();
        $id = ($this->in)(fn () => WardScoreRule::query()->whereNull('signed_at')->whereNull('off_at')->latest()->firstOrFail()->id);
        ($this->post)("beds/scores/{$id}/sign", ['read' => true, 'as' => 'Clinical lead'], WNURSE_DOCTOR)->assertSessionHasNoErrors();

        return $id;
    };
});

it('is gone when it is off, or when the round is off', function (string $key): void {
    Update::query()->where('key', $key)->delete();
    app()->forgetScopedInstances();
    ($this->as)(WNURSE_GRACE)->get('/centre/beds/shift')->assertNotFound();
    ($this->as)(WNURSE_GRACE)->get("/centre/stays/{$this->Sipho}/chart")->assertNotFound();
    ($this->post)("stays/{$this->Sipho}/vitals", ['pulse' => '80'])->assertNotFound();
})->with(['ward-nurse', 'ward-round']);

it('is only for people who care for patients', function (): void {
    ($this->as)(WNURSE_DESK)->get('/centre/beds/shift')->assertForbidden();
    ($this->as)(WNURSE_DESK)->get("/centre/stays/{$this->Sipho}/chart")->assertForbidden();
    ($this->post)('beds/scores', wnurseRule(), WNURSE_GRACE)->assertForbidden();
    expect(($this->board)()['people'])->toHaveCount(4);
});

describe('tasks by the hour', function (): void {
    it('stand in the order of their hour, and come back by themselves', function (): void {
        ($this->post)("stays/{$this->Sipho}/plan", ['kind' => 'task', 'words' => 'Turn him to the other side', 'at' => '2027-09-20T11:00', 'every' => 120])->assertSessionHasNoErrors();
        ($this->post)("stays/{$this->Nomvula}/plan", ['kind' => 'task', 'words' => 'Weigh her', 'at' => '2027-09-20T10:30'])->assertSessionHasNoErrors();
        ($this->post)("stays/{$this->Nomvula}/plan", ['kind' => 'task', 'words' => 'Ask who fetches her'])->assertSessionHasNoErrors();
        expect(array_column(($this->board)()['tasks'], 'at'))->toBe(['2027-09-20 10:30', '2027-09-20 11:00', null]);
        $this->travel(75)->minutes();
        $task = ($this->tasks)($this->Sipho)[0];
        expect($task['left'])->toBe(-15);
        ($this->post)("stays/{$this->Sipho}/tasks/{$task['id']}/done", [])->assertSessionHasNoErrors();
        // The hour stays where it was planned, although it was late.
        expect(($this->tasks)($this->Sipho))->toHaveCount(1)->and(($this->tasks)($this->Sipho)[0]['at'])->toBe('2027-09-20 13:00');
        $board = ($this->board)();
        expect($board['done'])->toBe(1)->and(array_sum($board['chart']['inTime']))->toBe(1);
    });

    it('come back once when several hours were missed, and count as late', function (): void {
        ($this->post)("stays/{$this->Sipho}/plan", ['kind' => 'task', 'words' => 'Turn him', 'at' => '2027-09-20T11:00', 'every' => 120]);
        $this->travel(7)->hours();
        ($this->post)("stays/{$this->Sipho}/tasks/".($this->tasks)($this->Sipho)[0]['id'].'/done', []);
        expect(($this->tasks)($this->Sipho))->toHaveCount(1)->and(($this->tasks)($this->Sipho)[0]['at'])->toBe('2027-09-20 19:00')
            ->and(array_sum(($this->board)()['chart']['late']))->toBe(1);
    });

    it('are moved with a reason and a new hour, and never vanish', function (): void {
        ($this->post)("stays/{$this->Sipho}/plan", ['kind' => 'task', 'words' => 'Walk with him', 'at' => '2027-09-20T10:30']);
        $id = ($this->tasks)($this->Sipho)[0]['id'];
        ($this->post)("stays/{$this->Sipho}/tasks/{$id}/later", ['words' => '', 'at' => '2027-09-20T12:00'])->assertSessionHasErrors('words');
        ($this->post)("stays/{$this->Sipho}/tasks/{$id}/later", ['words' => 'He sleeps', 'at' => '2027-09-20T09:00'])->assertSessionHasErrors('at');
        ($this->post)("stays/{$this->Sipho}/tasks/{$id}/later", ['words' => 'He sleeps', 'at' => '2027-09-20T12:00'])->assertSessionHasNoErrors();
        expect(($this->tasks)($this->Sipho)[0])->at->toBe('2027-09-20 12:00')->moved->toMatchArray(['words' => 'He sleeps', 'by' => 'Grace']);
        ($this->in)(fn () => expect(fn () => DB::transaction(fn () => DB::table('ward_task_moves')->update(['to_at' => now()])))->toThrow(QueryException::class));
    });

    it('take no dose, no odd time, and no taking back by somebody else', function (): void {
        ($this->post)("stays/{$this->Sipho}/plan", ['kind' => 'task', 'words' => 'Give 5 mg', 'at' => '2027-09-20T11:00'])->assertSessionHas('message.kind', 'stopped');
        ($this->post)("stays/{$this->Sipho}/plan", ['kind' => 'task', 'words' => 'Wash him', 'at' => '2027-09-20T08:00'])->assertSessionHasErrors('at');
        ($this->post)("stays/{$this->Sipho}/plan", ['kind' => 'task', 'words' => 'Wash him', 'every' => 240])->assertSessionHasErrors('at');
        ($this->post)("stays/{$this->Sipho}/plan", ['kind' => 'task', 'words' => 'Wash him'], WNURSE_DOCTOR);
        ($this->post)("stays/{$this->Sipho}/plan", ['kind' => 'task', 'words' => 'Comb his hair']);
        [$doctors, $mine] = array_column(($this->tasks)($this->Sipho), 'id');
        ($this->post)("stays/{$this->Sipho}/tasks/{$doctors}/off", ['words' => 'No time'])->assertSessionHas('message.kind', 'stopped');
        ($this->post)("stays/{$this->Sipho}/tasks/{$mine}/off", ['words' => 'He did it alone'])->assertSessionHas('message.kind', 'done');
    });

    it('count once when tapped twice', function (): void {
        $key = (string) str()->uuid();
        foreach ([1, 2] as $_) {
            ($this->post)("stays/{$this->Sipho}/plan", ['kind' => 'task', 'words' => 'Wash him', 'key' => $key]);
        }
        expect(($this->tasks)($this->Sipho))->toHaveCount(1);
    });

    it('stand on the paper with their hour', function (): void {
        ($this->post)("stays/{$this->Sipho}/plan", ['kind' => 'task', 'words' => 'Walk with him', 'at' => '2027-09-20T10:30']);
        $ward = ($this->in)(fn () => Ward::query()->sole()->id);
        $rows = ($this->as)(WNURSE_GRACE)->get("/centre/beds/paper/{$ward}")->viewData('page')['props']['paper']['sheet']['rows'];
        expect(collect($rows)->firstWhere('id', $this->Sipho)['tasks'][0]['at'])->toBe('2027-09-20 10:30');
    });
});

describe('measuring', function (): void {
    it('is kept with name and time, ends the task, and plans the next one', function (): void {
        ($this->post)("stays/{$this->Sipho}/plan", ['kind' => 'measure', 'at' => '2027-09-20T10:00', 'every' => 240], WNURSE_DOCTOR)->assertSessionHasNoErrors();
        $id = ($this->tasks)($this->Sipho)[0]['id'];
        ($this->post)("stays/{$this->Sipho}/tasks/{$id}/done", [])->assertSessionHas('message.kind', 'stopped');
        ($this->post)("stays/{$this->Sipho}/vitals", ['pulse' => '80', 'temperature' => '37,1', 'time' => '09:50'])->assertRedirect("/centre/stays/{$this->Sipho}/chart");
        expect(($this->tasks)($this->Sipho))->toHaveCount(1)->and(($this->tasks)($this->Sipho)[0])->at->toBe('2027-09-20 13:50')->every->toBe(240);
        expect(($this->chart)($this->Sipho)['sets'][0])->by->toBe('Grace')->at->toBe('2027-09-20 09:50')->total->toBeNull();
        // Nobody else makes the time longer than the doctor wanted.
        ($this->post)("stays/{$this->Sipho}/plan", ['kind' => 'measure', 'at' => '2027-09-20T20:00', 'every' => 1440])->assertSessionHas('message.kind', 'stopped');
    });

    it('knows that 23:50 was yesterday', function (): void {
        $this->travelTo(new DateTimeImmutable('2027-09-21 00:10', new DateTimeZone('Africa/Johannesburg')));
        ($this->post)("stays/{$this->Sipho}/vitals", ['pulse' => '80', 'time' => '23:50'])->assertSessionHasNoErrors();
        ($this->post)("stays/{$this->Sipho}/vitals", ['pulse' => '80', 'time' => '06:00'])->assertSessionHasErrors('time');
        expect(($this->chart)($this->Sipho)['sets'][0]['at'])->toBe('2027-09-20 23:50');
    });

    it('asks once more when the weight jumps', function (): void {
        ($this->post)("stays/{$this->Sipho}/vitals", ['weight' => '80'])->assertSessionHasNoErrors();
        $this->travel(5)->minutes();
        ($this->post)("stays/{$this->Sipho}/vitals", ['weight' => '18'])->assertSessionHasErrors(['weight', 'sure']);
    });
});

describe('the warning score', function (): void {
    it('does not exist before the hospital has signed one', function (): void {
        ($this->post)("stays/{$this->Sipho}/vitals", ['pulse' => '230', 'temperature' => '41', 'awake' => 'none']);
        expect(($this->chart)($this->Sipho))->score->toBeNull()->silent->toBe('off')->and(($this->person)($this->Sipho)['score'])->toBeNull();
        ($this->post)('beds/scores', wnurseRule(), WNURSE_LEAD);
        ($this->post)("stays/{$this->Sipho}/vitals", ['pulse' => '230', 'temperature' => '41', 'awake' => 'none']);
        expect(($this->chart)($this->Sipho)['silent'])->toBe('off');
    });

    it('needs a second person, a doctor, and is never changed after that', function (): void {
        ($this->post)('beds/scores', wnurseRule(), WNURSE_DOCTOR);
        $id = ($this->in)(fn () => WardScoreRule::query()->sole()->id);
        ($this->post)("beds/scores/{$id}/sign", ['read' => true, 'as' => 'Clinical lead'], WNURSE_DOCTOR)->assertSessionHas('message.kind', 'stopped');
        ($this->post)("beds/scores/{$id}/sign", ['read' => true, 'as' => 'Clinical lead'], WNURSE_LEAD)->assertForbidden();
        ($this->post)("beds/scores/{$id}/off", [], WNURSE_LEAD);
        ($this->post)('beds/scores', wnurseRule(), WNURSE_LEAD);
        $draft = ($this->in)(fn () => WardScoreRule::query()->whereNull('off_at')->sole()->id);
        ($this->post)("beds/scores/{$draft}/sign", ['read' => false, 'as' => ''], WNURSE_DOCTOR)->assertSessionHasErrors(['read', 'as']);
        ($this->post)("beds/scores/{$draft}/off", [], WNURSE_LEAD);
        $signed = ($this->rule)();
        ($this->in)(function () use ($signed): void {
            expect(fn () => DB::transaction(fn () => DB::table('ward_score_rules')->where('id', $signed)->update(['parts' => '{}'])))->toThrow(QueryException::class)
                ->and(fn () => DB::transaction(fn () => DB::table('ward_score_rules')->where('id', $signed)->delete()))->toThrow(QueryException::class)
                ->and(fn () => DB::transaction(fn () => DB::table('ward_scores')->update(['result' => ''])))->toThrow(QueryException::class);
        });
    });

    it('counts what the hospital wrote, and says what follows', function (): void {
        ($this->rule)();
        ($this->post)("stays/{$this->Sipho}/vitals", ['pulse' => '222', 'temperature' => '39,5', 'awake' => 'alert'])->assertSessionHasNoErrors();
        expect(($this->person)($this->Sipho)['score'])->toMatchArray(['total' => 0, 'before' => null, 'call' => '', 'high' => false, 'again' => 480]);
        expect(($this->tasks)($this->Sipho)[0])->kind->toBe('measure')->at->toBe('2027-09-20 18:00')->every->toBeNull();
        $this->travel(2)->hours();
        ($this->post)("stays/{$this->Sipho}/vitals", ['pulse' => '223', 'temperature' => '39,6', 'awake' => 'alert']);
        expect(($this->person)($this->Sipho)['score'])->toMatchArray(['total' => 7, 'before' => 0, 'call' => 'soon', 'high' => true, 'called' => false, 'words' => 'Call the doctor of the ward']);
        expect(($this->tasks)($this->Sipho))->toHaveCount(1)->and(($this->tasks)($this->Sipho)[0]['at'])->toBe('2027-09-20 13:00');
        ($this->post)("stays/{$this->Sipho}/calls", ['doctor' => $this->doctor, 'urgency' => 'soon', 'what' => 'The score went from 0 to 7', 'ask' => 'Please come']);
        expect(($this->person)($this->Sipho)['score']['called'])->toBeTrue();
    });

    it('takes the sooner one of the doctor and the hospital, and goes back to the doctor', function (): void {
        ($this->rule)();
        ($this->post)("stays/{$this->Sipho}/plan", ['kind' => 'measure', 'at' => '2027-09-20T10:00', 'every' => 240], WNURSE_DOCTOR);
        ($this->post)("stays/{$this->Sipho}/vitals", ['pulse' => '20', 'temperature' => '37', 'awake' => 'alert']);
        // One value alone is enough here, the sum is 4.
        expect(($this->person)($this->Sipho)['score'])->toMatchArray(['total' => 4, 'one' => true, 'high' => true])->and(($this->tasks)($this->Sipho)[0]['at'])->toBe('2027-09-20 11:00');
        $this->travel(1)->hours();
        ($this->post)("stays/{$this->Sipho}/vitals", ['pulse' => '70', 'temperature' => '37', 'awake' => 'alert']);
        expect(($this->tasks)($this->Sipho)[0]['at'])->toBe('2027-09-20 15:00');
    });

    it('shows no sum with a hole in it, and the task stays', function (): void {
        ($this->rule)();
        ($this->post)("stays/{$this->Sipho}/plan", ['kind' => 'measure', 'at' => '2027-09-20T10:00', 'every' => 240]);
        ($this->post)("stays/{$this->Sipho}/vitals", ['pulse' => '230']);
        expect(($this->chart)($this->Sipho))->score->toBeNull()->missing->toEqualCanonicalizing(['temperature', 'awake'])->and(($this->tasks)($this->Sipho)[0]['at'])->toBe('2027-09-20 10:00');
    });

    it('is silent for a child, in pregnancy, and when nobody asked', function (): void {
        ($this->rule)();
        $all = ['pulse' => '80', 'temperature' => '37', 'awake' => 'alert'];
        ($this->post)("stays/{$this->Lwazi}/vitals", $all);
        ($this->post)("stays/{$this->Thandi}/vitals", $all);
        expect(($this->chart)($this->Lwazi)['silent'])->toBe('nobody')->and(($this->chart)($this->Thandi)['silent'])->toBe('ask');
        $this->travel(1)->minutes();
        ($this->post)("stays/{$this->Thandi}/vitals", [...$all, 'pregnant' => 'yes']);
        expect(($this->chart)($this->Thandi)['silent'])->toBe('nobody');
        ($this->rule)(['name' => 'For mothers', 'pregnant' => true]);
        $this->travel(1)->minutes();
        ($this->post)("stays/{$this->Thandi}/vitals", [...$all, 'pregnant' => 'yes']);
        expect(($this->chart)($this->Thandi))->silent->toBeNull()->score->total->toBe(0);
    });

    it('counts a correction anew, and not at all when it was never true', function (): void {
        ($this->rule)();
        ($this->post)("stays/{$this->Sipho}/vitals", ['pulse' => '230', 'temperature' => '37', 'awake' => 'alert']);
        $set = ($this->in)(fn () => VitalSigns::query()->sole()->id);
        ($this->post)("stays/{$this->Sipho}/vitals/{$set}/correct", ['pulse' => '80', 'temperature' => '37', 'awake' => 'alert', 'why' => 'Wrong key'])->assertSessionHasNoErrors();
        expect(($this->person)($this->Sipho)['score']['total'])->toBe(0)->and(($this->tasks)($this->Sipho)[0]['at'])->toBe('2027-09-20 18:00');
        $new = ($this->in)(fn () => VitalSigns::query()->whereNotNull('corrects_id')->sole()->id);
        ($this->post)("stays/{$this->Sipho}/vitals/{$new}/correct", ['taken_out' => true, 'why' => 'Another patient']);
        expect(($this->person)($this->Sipho)['score'])->toBeNull()->and(($this->tasks)($this->Sipho)[0]['left'])->toBeLessThanOrEqual(0);
    });

    it('is refused with holes, falling numbers, doses, or for the same people twice', function (): void {
        $bad = fn (array $more, string $key) => ($this->post)('beds/scores', wnurseRule($more), WNURSE_LEAD)->assertSessionHasErrors($key);
        $bad(['parts' => ['pulse' => [['to' => '90', 'points' => '1'], ['to' => '50', 'points' => '0'], ['to' => '', 'points' => '1']]]], 'parts.pulse');
        $bad(['parts' => ['pulse' => [['to' => '90', 'points' => ''], ['to' => '', 'points' => '1']]]], 'parts.pulse');
        $bad(['parts' => []], 'parts');
        $bad(['steps' => [['from' => 2, 'one' => null, 'again' => 60, 'call' => '', 'words' => 'Look']]], 'steps');
        $bad(['to' => 3], 'to');
        ($this->rule)();
        ($this->post)('beds/scores', wnurseRule(['name' => 'Again']), WNURSE_LEAD);
        $second = ($this->in)(fn () => WardScoreRule::query()->whereNull('signed_at')->sole()->id);
        ($this->post)("beds/scores/{$second}/sign", ['read' => true, 'as' => 'Clinical lead'], WNURSE_DOCTOR)->assertSessionHas('message.kind', 'stopped');
    });

    it('goes over to a new version only when that one is signed', function (): void {
        $first = ($this->rule)();
        ($this->post)('beds/scores', wnurseRule(['replaces' => $first, 'name' => 'Second']), WNURSE_LEAD);
        expect(($this->in)(fn () => ScoreDesk::signed()->sole()->name))->toBe('Made up');
        $second = ($this->in)(fn () => WardScoreRule::query()->whereNull('signed_at')->sole()->id);
        ($this->post)("beds/scores/{$second}/sign", ['read' => true, 'as' => 'Clinical lead'], WNURSE_DOCTOR);
        expect(($this->in)(fn () => ScoreDesk::signed()->sole()->name))->toBe('Second');
    });
});

it('says who looks after whom, and hands over only when the other one takes it', function (): void {
    ($this->post)("stays/{$this->Sipho}/plan", ['kind' => 'task', 'words' => 'Wash him', 'at' => '2027-09-20T10:10']);
    ($this->post)("stays/{$this->Sipho}/care/take", []);
    $this->travel(1)->hours();
    $late = fn (string $by): ?int => ($this->as)($by)->get('/centre/beds/shift')->viewData('page')['props']['wardLate'] ?? null;
    expect(($this->person)($this->Sipho)['nurse']['name'])->toBe('Grace')->and($late(WNURSE_GRACE))->toBe(1)->and($late(WNURSE_THABO))->toBe(0);
    ($this->post)("stays/{$this->Sipho}/care/give", ['to' => $this->thabo, 'words' => ''])->assertSessionHasErrors('words');
    ($this->post)("stays/{$this->Sipho}/care/give", ['to' => $this->thabo, 'words' => 'He drinks little'])->assertSessionHasNoErrors();
    expect(($this->person)($this->Sipho))->nurse->toMatchArray(['name' => 'Grace'])->offered->toMatchArray(['name' => 'Thabo', 'words' => 'He drinks little']);
    $this->travel(1)->minutes();
    ($this->post)("stays/{$this->Sipho}/care/take", [], WNURSE_THABO);
    expect(($this->person)($this->Sipho))->nurse->toMatchArray(['name' => 'Thabo'])->offered->toBeNull()->told->toMatchArray(['words' => 'He drinks little']);
    ($this->post)("stays/{$this->Sipho}/care/leave", ['words' => 'I go'])->assertSessionHas('message.kind', 'stopped');
    ($this->in)(fn () => expect(WardCare::query()->count())->toBe(3)->and(fn () => DB::transaction(fn () => DB::table('ward_cares')->delete()))->toThrow(QueryException::class));
});

it('keeps the score and the words locked in the database', function (): void {
    ($this->rule)();
    ($this->post)("stays/{$this->Sipho}/vitals", ['pulse' => '80', 'temperature' => '37', 'awake' => 'alert']);
    ($this->in)(fn () => expect(DB::table('ward_scores')->value('result'))->not->toContain('total')->and(WardScore::query()->sole()->result['total'])->toBe(0));
});

it('stops coming back when it is switched off, and the round goes on', function (): void {
    ($this->post)("stays/{$this->Sipho}/plan", ['kind' => 'task', 'words' => 'Turn him', 'at' => '2027-09-20T11:00', 'every' => 120]);
    $id = ($this->tasks)($this->Sipho)[0]['id'];
    Update::query()->where('key', ShiftDesk::UPDATE)->delete();
    app()->forgetScopedInstances();
    ($this->post)("stays/{$this->Sipho}/tasks/{$id}/done", [])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn () => WardTask::query()->count()))->toBe(1);
});

it('gives the care app the same steps', function (): void {
    ($this->rule)();
    ($this->post)("stays/{$this->Sipho}/plan", ['kind' => 'task', 'words' => 'Wash him', 'at' => '2027-09-20T11:00']);
    $task = ($this->tasks)($this->Sipho)[0]['id'];
    $t = Account::forPhone(Phone::from(WNURSE_GRACE))->createToken('phone');
    $t->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();
    app('auth')->forgetGuards();
    $this->flushSession()->withToken($t->plainTextToken);
    $app = fn (string $method, string $path, array $said = []) => $this->json($method, "/api/v1/centres/{$this->centre->id}/{$path}", $said);
    $app('post', "stays/{$this->Sipho}/vitals", ['key' => (string) str()->uuid(), 'pulse' => '230', 'temperature' => '37', 'awake' => 'alert'])->assertOk()->assertJsonPath('message.kind', 'done');
    $app('get', 'ward-shift')->assertOk()->assertJsonCount(4, 'page.people');
    $app('get', "stays/{$this->Sipho}/chart")->assertOk()->assertJsonPath('page.score.total', 5);
    $app('post', "stays/{$this->Sipho}/tasks/{$task}/later", ['key' => (string) str()->uuid(), 'words' => 'He sleeps', 'at' => '2027-09-20T12:00'])->assertOk();
    $app('post', "stays/{$this->Sipho}/care/take", ['key' => (string) str()->uuid()])->assertOk();
    $app('post', "stays/{$this->Sipho}/vitals", ['key' => (string) str()->uuid(), 'pulse' => '900'])->assertUnprocessable();
});

it('fills a shift with made-up people, and one of them gets worse', function (): void {
    $this->artisan('demo:centre', ['phone' => '0821970050', 'name' => 'Demo', '--beds' => '', '--round' => '', '--nurse' => '0821970051'])->assertSuccessful();
    $centre = Centre::query()->where('name', 'Demo')->sole();
    $b = at($this, '0821970051', $centre)->get('/centre/beds/shift')->assertOk()->viewData('page')['props']['shift'];
    $bad = collect($b['people'])->where('score.high', true)->where('score.call', 'soon')->values();
    expect($bad)->toHaveCount(1)->and($bad[0]['score']['called'])->toBeFalse()->and($b['done'])->toBeGreaterThan(20)->and(collect($b['people'])->whereNotNull('offered'))->toHaveCount(1)->and($b['rules'])->toBeTrue();
});
