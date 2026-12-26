<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Connections\CentreConnection;
use App\Counsel\CounselRoom;
use App\Diary\DaysAway;
use App\Diary\Visit;
use App\Diary\WorkHours;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\PhoneDesk\PhoneCall;
use App\PhoneDesk\PhoneTry;
use App\Prices\Service;
use App\Rounds\Round;
use App\Safety\WorkPaper;
use App\Staff\Learned;
use App\Staff\LeaveDesk;
use App\Staff\StaffLeave;
use App\Staff\StaffWork;
use App\Staff\Training;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const W_OWNER = '0821322001';
const W_HR = '0821322002';
const W_AGENT = '0821322003';
const W_DOCTOR = '0821322004';
const W_DOCTOR2 = '0821322005';
const W_NURSE = '0821322006';
const W_COUNSEL = '0821322007';
const W_COUNSEL2 = '0821322008';
const W_DESK = '0821322009';
const W_WALKER = '0821322010';
const W_WALKER2 = '0821322011';

beforeEach(function (): void {
    // A Monday.
    $this->travelTo(new DateTimeImmutable('2027-07-05 10:00', new DateTimeZone('Africa/Johannesburg')));
    config(['queue.default' => 'sync']);
    $this->centre = openCentre('Sunrise', W_OWNER);
    $this->turn = function (array $keys = ['staff', 'phone-desk', 'counsel', 'rounds']): void {
        Update::query()->delete();
        array_map(fn (string $k) => Update::query()->create(['key' => $k, 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]), $keys);
        app()->forgetScopedInstances();
    };
    ($this->turn)();
    $this->in = function (Closure $work, ?Centre $c = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($c ?? $this->centre)->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->oldest()->firstOrFail();
        CentreConnection::create(['kind' => 'sms', 'service' => 'test', 'keys' => ['word' => 'yes'], 'test_ok' => true, 'tested_at' => now()]);

        foreach ([[W_HR, 'human-resources'], [W_AGENT, 'call-centre-agent'], [W_DOCTOR, 'doctor-and-solo-gp'], [W_DOCTOR2, 'doctor-and-solo-gp'], [W_NURSE, 'nurse'], [W_COUNSEL, 'counsellor-psychologist-or-social-worker'], [W_COUNSEL2, 'counsellor-psychologist-or-social-worker'], [W_DESK, 'receptionist'], [W_WALKER, 'community-health-worker'], [W_WALKER2, 'community-health-worker']] as [$phone, $role]) {
            app(Team::class)->invite(Phone::from($phone), "P {$phone}", [$role], $owner);
        }

        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
        $this->ids = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [str_replace('P ', '', $m->name) => $m->id])->put(W_OWNER, $owner->id)->all();
        $new = fn (string $first, string $last, string $born, ?array $aid = null): string => app(PatientBook::class)->register(new PatientDetails($first, $last, $born, 'female', 'none', null, '+27721321099', $aid === null ? 'cash' : 'medical_aid', $aid, 'yes'), [], 1, $owner)->id;
        $this->zanele = $new('Zanele', 'Dube', '1991-04-17', ['scheme' => 'Discovery Health', 'plan' => '', 'member' => '40001234', 'dependant' => '00']);
        $this->sipho = $new('Sipho', 'Nkosi', '1975-03-30');
        $this->service = Service::create(['name' => 'HIV test and talk', 'kind' => 'treatment', 'vat_kind' => 'exempt', 'minutes' => 30, 'offered' => true])->id;

        foreach ([W_DOCTOR, W_DOCTOR2, W_NURSE] as $phone) {
            foreach (range(1, 5) as $d) {
                WorkHours::create(['staff_member_id' => $this->ids[$phone], 'weekday' => $d, 'starts' => '08:00', 'ends' => '16:00']);
            }
        }
    });
    $this->as = fn (string $phone): object => at($this, $phone, $this->centre);
    $this->props = fn (TestResponse $r): array => $r->assertOk()->viewData('page')['props'];
    $this->key = fn (): string => (string) str()->uuid();
    $this->visit = fn (string $patient, string $who, string $at): string => ($this->in)(fn (): string => Visit::create(['patient_id' => $patient, 'staff_member_id' => $this->ids[$who], 'service_id' => $this->service, 'starts_at' => $s = now('Africa/Johannesburg')->parse($at, 'Africa/Johannesburg')->utc(), 'ends_at' => $s->copy()->addMinutes(30), 'key' => ($this->key)(), 'reason' => 'SECRET reason'])->id);
    $this->ask = fn (string $phone, array $more = []) => ($this->as)($phone)->post('/centre/work/leaves', ['key' => ($this->key)(), 'kind' => 'yearly', 'first' => '2027-07-12', 'last' => '2027-07-16', ...$more]);
    $this->leave = fn (): StaffLeave => ($this->in)(fn (): StaffLeave => StaffLeave::query()->latest()->firstOrFail());
    $this->sent = fn (string $template): int => ($this->in)(fn (): int => CentreMessage::query()->where('template', $template)->count());
    $this->call = function (array $more = [], string $phone = W_AGENT): string {
        ($this->as)($phone)->post('/centre/calls', ['key' => ($this->key)(), 'way' => 'in', 'name' => 'Zanele Dube', 'phone' => '0721321099', 'about' => 'change', ...$more])->assertSessionHasNoErrors();

        return ($this->in)(fn (): string => PhoneCall::query()->latest()->orderByDesc('id')->firstOrFail()->id);
    };
    $this->check = fn (string $call, array $more = [], string $phone = W_AGENT) => ($this->as)($phone)->post("/centre/calls/{$call}/check", ['name' => 'Zanele Dube', 'born' => '1991-04-17', 'kind' => 'aid', 'value' => '1234', ...$more]);
});

/* ---------- Days off ---------- */

it('lets somebody ask, and somebody else answer, with a line in the diary that gives no reason', function (): void {
    ($this->ask)(W_DOCTOR, ['kind' => 'family'])->assertRedirect('/centre/mine')->assertSessionHas('message.kind', 'done');
    expect(($this->sent)('leave_asked'))->toBe(2)->and(($this->in)(fn (): int => DaysAway::query()->count()))->toBe(0);
    $leave = ($this->leave)();
    expect($leave->days)->toBe(5);
    ($this->as)(W_DOCTOR)->post("/centre/work/leaves/{$leave->id}/answer", ['yes' => true])->assertForbidden();
    ($this->as)(W_HR)->post("/centre/work/leaves/{$leave->id}/answer", ['yes' => true, 'days' => 4])->assertSessionHas('message.kind', 'done');
    expect(($this->sent)('leave_answer'))->toBe(1)->and(($this->leave)()->days)->toBe(4)
        ->and(($this->in)(fn (): array => DaysAway::query()->get()->map(fn (DaysAway $d): array => [$d->staff_member_id, $d->first_day, $d->last_day])->all()))->toBe([[$this->ids[W_DOCTOR], '2027-07-12', '2027-07-16']]);
    ($this->as)(W_HR)->post("/centre/work/leaves/{$leave->id}/answer", ['yes' => true])->assertSessionHas('message.kind', 'stopped');
    // The log is read by others: it says away, never why.
    expect(($this->in)(fn (): string => (string) json_encode(Activity::query()->get(['action', 'details'])->all())))->not->toContain('family');
});

it('answers no only with words, and never the own question', function (): void {
    ($this->ask)(W_HR);
    $leave = ($this->leave)();
    ($this->as)(W_HR)->post("/centre/work/leaves/{$leave->id}/answer", ['yes' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(W_OWNER)->post("/centre/work/leaves/{$leave->id}/answer", ['yes' => false])->assertSessionHasErrors('words');
    ($this->as)(W_OWNER)->post("/centre/work/leaves/{$leave->id}/answer", ['yes' => false, 'words' => 'We close the books that week'])->assertSessionHas('message.kind', 'done');
    expect(($this->leave)()->state)->toBe('no');
    ($this->ask)(W_HR)->assertSessionHas('message.kind', 'done');
    ($this->ask)(W_HR, ['first' => '2027-07-16', 'last' => '2027-07-20'])->assertSessionHas('message.kind', 'stopped');
});

it('keeps no illness, and shows colleagues only that somebody is away', function (): void {
    ($this->as)(W_HR)->post('/centre/work/leaves', ['key' => ($this->key)(), 'person' => $this->ids[W_NURSE], 'kind' => 'sick', 'first' => '2027-07-05', 'last' => '2027-07-07', 'words' => 'She has diabetes'])->assertSessionHasErrors('words');
    ($this->as)(W_HR)->post('/centre/work/leaves', ['key' => ($this->key)(), 'person' => $this->ids[W_NURSE], 'kind' => 'sick', 'first' => '2027-07-05', 'last' => '2027-07-07'])->assertSessionHas('message.kind', 'done');
    expect(($this->leave)()->state)->toBe('yes');
    ($this->as)(W_DOCTOR)->get('/centre/work')->assertForbidden();
    ($this->as)(W_DOCTOR)->post('/centre/work/leaves', ['key' => ($this->key)(), 'person' => $this->ids[W_NURSE], 'kind' => 'sick', 'first' => '2027-08-05', 'last' => '2027-08-07'])->assertForbidden();
    expect((string) json_encode(($this->props)(($this->as)(W_DOCTOR)->get('/centre/mine'))['work']))->not->toContain('sick","first')
        ->and((string) json_encode(($this->props)(($this->as)(W_OWNER)->get('/centre/diary/plan'))['people']))->toContain('2027-07-05')->not->toContain('sick');
    $board = ($this->props)(($this->as)(W_HR)->get('/centre/work'))['board'];
    expect($board['numbers']['away'])->toBe(1)->and(collect($board['people'])->firstWhere('id', $this->ids[W_NURSE])['left']['sick'])->toBe(['of' => 30, 'used' => 3]);
});

it('counts the days from the first day of work', function (): void {
    ($this->as)(W_HR)->post("/centre/work/people/{$this->ids[W_NURSE]}/dates", ['started' => '2025-06-01', 'last' => '', 'week' => 5, 'yearly' => 18])->assertSessionHas('message.kind', 'done');
    // In the year of work before this one: it does not count any more.
    ($this->in)(fn () => StaffLeave::create(['staff_member_id' => $this->ids[W_NURSE], 'kind' => 'yearly', 'first_day' => '2027-05-03', 'last_day' => '2027-05-04', 'days' => 2, 'state' => 'yes', 'asked_by' => $this->ids[W_HR], 'key' => ($this->key)()]));
    ($this->as)(W_HR)->post('/centre/work/leaves', ['key' => ($this->key)(), 'person' => $this->ids[W_NURSE], 'kind' => 'yearly', 'first' => '2027-07-02', 'last' => '2027-07-05']);
    expect(($this->props)(($this->as)(W_NURSE)->get('/centre/mine'))['work']['left'])->toBe(['yearly' => ['of' => 18, 'used' => 2], 'sick' => ['of' => 30, 'used' => 0], 'from' => '2027-06-01']);
});

it('ends days off earlier when somebody is back, and gives the diary back', function (): void {
    ($this->as)(W_HR)->post('/centre/work/leaves', ['key' => ($this->key)(), 'person' => $this->ids[W_DOCTOR], 'kind' => 'yearly', 'first' => '2027-07-05', 'last' => '2027-07-09']);
    $this->travelTo(now()->addDays(2));
    ($this->as)(W_DOCTOR2)->post('/centre/work/leaves/'.($this->leave)()->id.'/back')->assertNotFound();
    ($this->as)(W_DOCTOR)->post('/centre/work/leaves/'.($this->leave)()->id.'/back')->assertSessionHas('message.kind', 'done');
    expect(($this->leave)()->only(['state', 'last_day', 'days']))->toBe(['state' => 'yes', 'last_day' => '2027-07-06', 'days' => 2])->and(($this->in)(fn (): string => DaysAway::query()->sole()->last_day))->toBe('2027-07-06');
    ($this->ask)(W_DOCTOR);
    ($this->as)(W_DOCTOR)->post('/centre/work/leaves/'.($this->in)(fn (): string => StaffLeave::query()->where('state', 'asked')->sole()->id).'/back');
    expect(($this->in)(fn (): int => StaffLeave::query()->where('state', 'back')->count()))->toBe(1);
});

/* ---------- Who takes over ---------- */

it('gives visits, home visits, calls and private talks to a colleague, each to the right one', function (): void {
    $visit = ($this->visit)($this->zanele, W_DOCTOR, '2027-07-12 09:00');
    ($this->visit)($this->sipho, W_DOCTOR, '2027-07-19 09:00');
    ($this->as)(W_HR)->post('/centre/work/leaves', ['key' => ($this->key)(), 'person' => $this->ids[W_DOCTOR], 'kind' => 'yearly', 'first' => '2027-07-12', 'last' => '2027-07-16'])->assertRedirectContains('/cover');
    $path = '/centre/work/leaves/'.($this->leave)()->id.'/cover';
    $cover = ($this->props)(($this->as)(W_HR)->get($path))['cover'];
    // HR may not see patients: a line, a day, no name.
    expect(array_column($cover['lines'], 'id'))->toBe([$visit])->and($cover['lines'][0]['patient'])->toBeNull()->and((string) json_encode($cover))->not->toContain('Zanele')->not->toContain('SECRET')->not->toContain('HIV');
    expect(($this->props)(($this->as)(W_OWNER)->get($path))['cover']['lines'][0]['patient'])->toBe('Zanele Dube');
    $can = array_column($cover['team'], 'can', 'id');
    expect($can[$this->ids[W_DOCTOR2]])->toContain('visit')->and($can[$this->ids[W_NURSE]])->not->toContain('visit');
    ($this->as)(W_HR)->post($path, ['to' => $this->ids[W_NURSE], 'ids' => [$visit]])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(W_HR)->post($path, ['to' => $this->ids[W_DOCTOR2], 'ids' => [$visit]])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): string => Visit::query()->findOrFail($visit)->staff_member_id))->toBe($this->ids[W_DOCTOR2])->and(($this->sent)('visit_person'))->toBe(1)->and(($this->sent)('cover_asked'))->toBe(1)
        ->and(($this->props)(($this->as)(W_HR)->get($path))['cover']['lines'])->toBe([])->and(($this->props)(($this->as)(W_HR)->get('/centre/work'))['board']['leaves'][0]['cover'])->toBe('P '.W_DOCTOR2);
});

it('leaves a visit where it is when the colleague is not free, and gives the others', function (): void {
    $taken = ($this->visit)($this->zanele, W_DOCTOR, '2027-07-12 09:10');
    $free = ($this->visit)($this->sipho, W_DOCTOR, '2027-07-13 09:10');
    $early = ($this->in)(fn (): string => Visit::create(['patient_id' => $this->sipho, 'staff_member_id' => $this->ids[W_DOCTOR], 'service_id' => $this->service, 'starts_at' => '2027-07-14 15:45:00+02', 'ends_at' => '2027-07-14 16:15:00+02', 'key' => ($this->key)()])->id);
    ($this->visit)($this->sipho, W_DOCTOR2, '2027-07-12 09:30');
    ($this->as)(W_HR)->post('/centre/work/leaves', ['key' => ($this->key)(), 'person' => $this->ids[W_DOCTOR], 'kind' => 'yearly', 'first' => '2027-07-12', 'last' => '2027-07-16']);
    ($this->as)(W_HR)->post('/centre/work/leaves/'.($this->leave)()->id.'/cover', ['to' => $this->ids[W_DOCTOR2], 'ids' => [$taken, $free, $early]])->assertSessionHas('message.title', '1 line is given, 2 could not');
    expect(($this->in)(fn (): array => Visit::query()->whereKey([$taken, $free, $early])->orderBy('starts_at')->pluck('staff_member_id')->all()))->toBe([$this->ids[W_DOCTOR], $this->ids[W_DOCTOR2], $this->ids[W_DOCTOR]])
        ->and(($this->props)(($this->as)(W_HR)->get('/centre/work'))['board']['numbers']['open'])->toBe(2);
});

it('lets another counsellor call for a private talk, without a name for HR and without a word of the notes', function (): void {
    ($this->as)(W_COUNSEL)->post("/centre/counsel/new/{$this->zanele}", ['key' => ($this->key)(), 'by' => 'patient', 'limits' => true])->assertSessionHas('message.kind', 'done');
    ($this->in)(fn () => CounselRoom::query()->sole()->update(['contact_on' => '2027-07-07']));
    ($this->as)(W_HR)->post('/centre/work/leaves', ['key' => ($this->key)(), 'person' => $this->ids[W_COUNSEL], 'kind' => 'sick', 'first' => '2027-07-05', 'last' => '2027-07-09']);
    $path = '/centre/work/leaves/'.($this->leave)()->id.'/cover';
    // Not even the owner sees who it is.
    $line = ($this->props)(($this->as)(W_OWNER)->get($path))['cover']['lines'][0];
    expect($line['kind'])->toBe('talk')->and($line['patient'])->toBeNull();
    ($this->as)(W_HR)->post($path, ['to' => $this->ids[W_DOCTOR], 'ids' => [$line['id']]])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(W_HR)->post($path, ['to' => $this->ids[W_COUNSEL2], 'ids' => [$line['id']]])->assertSessionHas('message.kind', 'done');
    expect(($this->props)(($this->as)(W_HR)->get($path))['cover']['lines'])->toBe([]);
    $call = ($this->in)(fn (): PhoneCall => PhoneCall::query()->sole());
    expect($call->about)->toBe('cover')->and($call->next_on)->toBe('2027-07-07');
    // Only the new counsellor sees this call.
    foreach ([W_AGENT, W_OWNER, W_DOCTOR, W_COUNSEL] as $other) {
        expect(($this->props)(($this->as)($other)->get('/centre/calls'))['board']['rows'])->toBe([]);
        ($this->as)($other)->get("/centre/calls/{$call->id}")->assertNotFound();
    }
    expect(array_column(($this->props)(($this->as)(W_COUNSEL2)->get('/centre/calls'))['board']['rows'], 'name'))->toBe(['Zanele Dube']);
    // Somebody who may be in danger is never closed as "not reached".
    foreach (range(1, 3) as $i) {
        ($this->as)(W_COUNSEL2)->post("/centre/calls/{$call->id}/later", ['what' => 'no', 'next' => '2027-07-08', 'part' => 'any']);
    }
    ($this->as)(W_COUNSEL2)->post("/centre/calls/{$call->id}/end", ['how' => 'gone'])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(W_COUNSEL2)->post("/centre/calls/{$call->id}/end", ['how' => 'helped'])->assertSessionHas('message.kind', 'done');
    expect(($this->props)(($this->as)(W_HR)->get($path))['cover']['lines'])->toBe([]);
});

it('gives a home visit and an open call too', function (): void {
    ($this->in)(fn () => Round::create(['patient_id' => $this->sipho, 'staff_member_id' => $this->ids[W_WALKER], 'day' => '2027-07-06', 'about' => ['address' => 'A', 'why' => 'B', 'careful' => '', 'tasks' => []], 'made_by' => $this->ids[W_NURSE], 'key' => ($this->key)()]));
    $call = ($this->call)(['about' => 'question']);
    ($this->as)(W_AGENT)->post("/centre/calls/{$call}/care", ['who' => $this->ids[W_WALKER]])->assertSessionHas('message.kind', 'done');
    ($this->as)(W_HR)->post('/centre/work/leaves', ['key' => ($this->key)(), 'person' => $this->ids[W_WALKER], 'kind' => 'other', 'first' => '2027-07-05', 'last' => '2027-07-07']);
    $path = '/centre/work/leaves/'.($this->leave)()->id.'/cover';
    $lines = ($this->props)(($this->as)(W_HR)->get($path))['cover']['lines'];
    expect(array_column($lines, 'kind'))->toBe(['round', 'call'])->and(array_filter(array_column($lines, 'patient')))->toBe([]);
    ($this->as)(W_HR)->post($path, ['to' => $this->ids[W_WALKER2], 'ids' => array_column($lines, 'id')])->assertSessionHas('message.title', '2 lines are given');
    expect(($this->in)(fn (): array => [Round::query()->sole()->staff_member_id, PhoneCall::query()->sole()->owner_id]))->toBe([$this->ids[W_WALKER2], $this->ids[W_WALKER2]]);
});

/* ---------- Last day, papers, training ---------- */

it('stops access the morning after the last day, and shows what is still planned', function (): void {
    ($this->visit)($this->zanele, W_DOCTOR, '2027-07-12 09:00');
    ($this->as)(W_HR)->post("/centre/work/people/{$this->ids[W_HR]}/dates", ['last' => '2027-07-09', 'week' => 5, 'yearly' => 15])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(W_HR)->post("/centre/work/people/{$this->ids[W_OWNER]}/dates", ['last' => '2027-07-09', 'week' => 5, 'yearly' => 15])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(W_HR)->post("/centre/work/people/{$this->ids[W_DOCTOR]}/dates", ['last' => '2027-07-01', 'week' => 5, 'yearly' => 15])->assertSessionHasErrors('last');
    ($this->as)(W_HR)->post("/centre/work/people/{$this->ids[W_DOCTOR]}/dates", ['started' => '2020-01-01', 'last' => '2027-07-09', 'week' => 5, 'yearly' => 15])->assertSessionHas('message.kind', 'done');
    expect(collect(($this->props)(($this->as)(W_HR)->get('/centre/work'))['board']['people'])->firstWhere('id', $this->ids[W_DOCTOR])['open'])->toBe(1);
    ($this->as)(W_HR)->post("/centre/work/people/{$this->ids[W_DOCTOR]}/cover", ['to' => $this->ids[W_DOCTOR2], 'ids' => ($this->in)(fn (): array => Visit::query()->pluck('id')->all())])->assertSessionHas('message.kind', 'done');
    $state = fn (): string => ($this->in)(fn (): string => StaffMember::query()->findOrFail($this->ids[W_DOCTOR])->status);
    $this->travelTo(new DateTimeImmutable('2027-07-09 08:30', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('safety:watch')->assertSuccessful();
    expect($state())->toBe('active');
    // Also when the pages were turned off in between.
    ($this->turn)([]);
    $this->travelTo(new DateTimeImmutable('2027-07-10 08:30', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('safety:watch')->assertSuccessful();
    expect($state())->toBe('stopped');
});

it('says who still has to learn what, and reminds once before it ends', function (): void {
    ($this->as)(W_HR)->post('/centre/work/trainings/starter')->assertSessionHas('message.kind', 'done');
    ($this->as)(W_HR)->post('/centre/work/trainings/starter')->assertSessionHas('message.kind', 'stopped');
    ($this->as)(W_HR)->post('/centre/work/trainings', ['title' => 'fire and the way OUT', 'months' => 12])->assertSessionHasErrors('title');
    ($this->as)(W_HR)->post('/centre/work/trainings', ['title' => 'Wounds', 'months' => 12, 'roles' => ['nurse']])->assertSessionHas('message.kind', 'done');
    $id = fn (string $title): string => ($this->in)(fn (): string => Training::query()->where('title', $title)->sole()->id);
    $board = fn (): array => ($this->props)(($this->as)(W_HR)->get('/centre/work'))['board'];
    expect(collect($board()['trainings'])->firstWhere('title', 'Wounds')['missing'])->toBe([['id' => $this->ids[W_NURSE], 'name' => 'P '.W_NURSE]]);
    $did = fn (string $title, array $people, string $day, string $proof = 'Red Cross, 4471') => ($this->as)(W_HR)->post("/centre/work/trainings/{$id($title)}/learned", ['people' => $people, 'day' => $day, 'proof' => $proof]);
    $did('Wounds', [$this->ids[W_NURSE]], '2027-07-06')->assertSessionHasErrors('day');
    $did('Wounds', [$this->ids[W_NURSE]], '2026-07-20', '')->assertSessionHasErrors('proof');
    $did('Wounds', [$this->ids[W_NURSE]], '2026-07-20')->assertSessionHas('message.kind', 'done');
    $did('First day at work', array_values($this->ids), '2027-07-01')->assertSessionHas('message.title', 'Written down for 11 people');
    $all = $board();
    expect(collect($all['trainings'])->firstWhere('title', 'Wounds')['missing'])->toBe([])->and($all['learned'][0]['ends'])->toBe('2027-07-20')->and($all['learned'][0]['state'])->toBe('soon')->and($all['numbers']['renew'])->toBe(1)
        ->and(($this->props)(($this->as)(W_NURSE)->get('/centre/mine'))['work']['todo'])->not->toContain('First day at work')->toContain('Fire and the way out');
    $this->artisan('safety:watch');
    $this->artisan('safety:watch');
    expect(($this->sent)('training_ends'))->toBe(1);
    $line = ($this->in)(fn (): string => Learned::query()->whereNotNull('ends_on')->sole()->id);
    ($this->as)(W_HR)->post("/centre/work/learned/{$line}/gone")->assertSessionHas('message.kind', 'done');
    expect(collect($board()['trainings'])->firstWhere('title', 'Wounds')['have'])->toBe(0);
});

it('writes a registration into the same list as Safety, and reminds the person too', function (): void {
    ($this->as)(W_HR)->post("/centre/work/people/{$this->ids[W_NURSE]}/papers", ['kind' => 'sanc', 'number' => '123', 'ends' => '2027-07-20'])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): int => WorkPaper::query()->count()))->toBe(1)->and(($this->props)(($this->as)(W_NURSE)->get('/centre/mine'))['work']['papers'][0]['state'])->toBe('soon');
    $this->artisan('safety:watch');
    // The nurse, HR and the owner.
    expect(($this->sent)('paper_ends'))->toBe(3);
});

/* ---------- Calls ---------- */

it('says nothing before the check fits, and never what was wrong', function (): void {
    ($this->visit)($this->zanele, W_DOCTOR, '2027-07-06 09:00');
    $call = ($this->call)();
    $file = ($this->props)(($this->as)(W_AGENT)->get("/centre/calls/{$call}"))['file'];
    expect($file['patient'])->toBeNull()->and($file['visits'])->toBe([]);
    ($this->as)(W_AGENT)->get("/centre/calls/{$call}/visit")->assertNotFound();
    $said = [];

    foreach ([['born' => '1991-04-18'], ['name' => 'Nobody Atall'], ['value' => '9999']] as $wrong) {
        ($this->check)($call, $wrong)->assertSessionHas('message.kind', 'stopped');
        $said[] = session('message.text');
    }

    expect(array_unique($said))->toHaveCount(1)->and(($this->in)(fn (): int => PhoneCall::query()->sole()->wrongs))->toBe(3);
    // Three times is enough, also with the right answer.
    ($this->check)($call)->assertSessionHas('message.title', fn (string $t): bool => ! str_contains($t, 'fits'));
    expect(($this->in)(fn (): ?string => PhoneCall::query()->sole()->patient_id))->toBeNull();
});

it('asks for whole names and one more fact', function (): void {
    foreach ([[['name' => 'Zanele'], 0], [['name' => 'Zan Dub'], 0], [['kind' => 'file', 'value' => '1'], 1], [['kind' => 'phone', 'value' => '072 132 1099'], 1], [['kind' => 'id', 'value' => '1234'], 0], [['name' => 'dube zanele'], 1], [['kind' => 'aid', 'value' => '34'], 0]] as [$more, $fits]) {
        $call = ($this->call)();
        ($this->check)($call, $more);
        expect(($this->in)(fn (): bool => PhoneCall::query()->findOrFail($call)->proven_at !== null))->toBe((bool) $fits, (string) json_encode($more));
    }
});

it('stops an agent who tries names all day', function (): void {
    foreach (range(1, 5) as $i) {
        $call = ($this->call)();
        array_map(fn (int $n) => ($this->check)($call, ['value' => "000{$n}"]), range(1, 3));
        $this->travel(2)->minutes();
    }

    ($this->check)(($this->call)())->assertSessionHas('message.kind', 'stopped');
    expect(($this->in)(fn (): int => PhoneCall::query()->whereNotNull('proven_at')->count()))->toBe(0);
});

it('books, moves and cancels during the call, and never shows what a visit is for', function (): void {
    $visit = ($this->visit)($this->zanele, W_DOCTOR, '2027-07-06 09:00');
    $other = ($this->visit)($this->sipho, W_DOCTOR, '2027-07-06 11:00');
    $call = ($this->call)();
    ($this->check)($call)->assertSessionHas('message.kind', 'done');
    $page = ($this->as)(W_AGENT)->get("/centre/calls/{$call}");
    expect(($this->props)($page)['file']['visits'])->toBe([['id' => $visit, 'day' => '2027-07-06', 'time' => '09:00', 'person' => 'P '.W_DOCTOR]])
        ->and((string) json_encode(($this->props)($page)))->not->toContain('HIV')->not->toContain('SECRET')->and(($this->props)($page)['file']['patient']['fileId'])->toBeNull();
    $moving = ($this->props)(($this->as)(W_AGENT)->get("/centre/calls/{$call}/visits/{$visit}?day=2027-07-07"));
    expect((string) json_encode($moving))->not->toContain('HIV')->not->toContain('SECRET')->not->toContain($this->service)->and($moving['service'])->toBe('same')->and($moving['times']['2027-07-07'])->not->toBe([]);
    ($this->as)(W_AGENT)->put("/centre/calls/{$call}/visits/{$visit}", ['service' => 'same', 'person' => $this->ids[W_DOCTOR], 'day' => '2027-07-07', 'time' => '10:00'])->assertSessionHas('message.title', 'Moved');
    expect(($this->in)(fn (): array => [($v = Visit::query()->findOrFail($visit))->service_id, $v->reason, $v->starts_at->toIso8601ZuluString()]))->toBe([$this->service, 'SECRET reason', '2027-07-07T08:00:00Z']);
    // The visit of somebody else stays closed.
    ($this->as)(W_AGENT)->get("/centre/calls/{$call}/visits/{$other}")->assertNotFound();
    ($this->as)(W_AGENT)->post("/centre/calls/{$call}/visits/{$other}/cancel")->assertNotFound();
    ($this->as)(W_AGENT)->post("/centre/calls/{$call}/visit", ['key' => ($this->key)(), 'service' => $this->service, 'person' => $this->ids[W_DOCTOR2], 'day' => '2027-07-08', 'time' => '08:00'])->assertSessionHas('message.title', 'Booked');
    ($this->as)(W_AGENT)->post("/centre/calls/{$call}/visits/{$visit}/cancel")->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): array => PhoneTry::query()->orderBy('created_at')->orderBy('id')->pluck('what')->sort()->values()->all()))->toBe(['began', 'booked', 'cancelled', 'moved', 'proven']);
    // After half an hour, or for somebody else, the check has to be made again.
    ($this->as)(W_DESK)->get("/centre/calls/{$call}/visit")->assertNotFound();
    $this->travel(31)->minutes();
    ($this->as)(W_AGENT)->get("/centre/calls/{$call}/visit")->assertNotFound();
    // The agent still sees no file.
    ($this->as)(W_AGENT)->get("/centre/patients/{$this->zanele}")->assertForbidden();
});

it('keeps health words out of the list', function (): void {
    ($this->as)(W_AGENT)->post('/centre/calls', ['key' => ($this->key)(), 'way' => 'in', 'name' => 'Z', 'phone' => '0721321099', 'about' => 'question', 'words' => 'Wants the HIV result'])->assertSessionHasErrors('words');
    $call = ($this->call)(['about' => 'question', 'words' => 'Asks about opening hours']);
    ($this->as)(W_AGENT)->post("/centre/calls/{$call}/end", ['how' => 'helped', 'note' => 'Has diabetes'])->assertSessionHasErrors('note');
    expect(($this->in)(fn (): string => (string) DB::table('phone_calls')->value('words')))->not->toContain('opening');
});

it('gives what is about health to the care team, who finish it', function (): void {
    $call = ($this->call)(['about' => 'question']);
    ($this->as)(W_AGENT)->post("/centre/calls/{$call}/care", ['who' => $this->ids[W_DESK]])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(W_AGENT)->post("/centre/calls/{$call}/care", ['who' => $this->ids[W_NURSE]])->assertSessionHas('message.kind', 'done');
    expect(($this->sent)('call_waits'))->toBe(1)->and(($this->props)(($this->as)(W_NURSE)->get('/centre'))['callsWait'])->toBe(1);
    ($this->as)(W_AGENT)->post("/centre/calls/{$call}/end", ['how' => 'helped'])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(W_NURSE)->post("/centre/calls/{$call}/end", ['how' => 'helped'])->assertSessionHas('message.kind', 'done');
    expect(($this->props)(($this->as)(W_NURSE)->get('/centre'))['callsWait'])->toBe(0);
    // An ordinary call is not for the care team.
    $plain = ($this->call)();
    ($this->as)(W_NURSE)->get("/centre/calls/{$plain}")->assertNotFound();
});

it('gives every call back a day, and closes nobody after one try', function (): void {
    $call = ($this->call)();
    ($this->as)(W_AGENT)->post("/centre/calls/{$call}/later", ['what' => 'no', 'part' => 'any'])->assertSessionHasErrors('next');
    ($this->as)(W_AGENT)->post("/centre/calls/{$call}/later", ['what' => 'no', 'next' => '2027-07-04', 'part' => 'any'])->assertSessionHasErrors('next');
    ($this->as)(W_AGENT)->post("/centre/calls/{$call}/later", ['what' => 'no', 'next' => '2027-07-06', 'part' => 'morning'])->assertSessionHas('message.kind', 'done');
    ($this->as)(W_AGENT)->post("/centre/calls/{$call}/end", ['how' => 'gone'])->assertSessionHas('message.kind', 'stopped');
    $board = fn (): array => ($this->props)(($this->as)(W_AGENT)->get('/centre/calls'))['board'];
    expect($board()['numbers']['now'])->toBe(0);
    $this->travel(1)->days();
    expect($board()['numbers']['now'])->toBe(1);
    ($this->as)(W_AGENT)->post('/centre/calls', ['key' => ($this->key)(), 'way' => 'in', 'about' => 'other', 'next' => '2027-07-07'])->assertSessionHasErrors('phone');
});

it('takes a missed call only with the right signature, and puts one number on the list once', function (): void {
    $id = ($this->in)(fn (): string => CentreConnection::create(['kind' => 'phone', 'service' => 'call_hook', 'keys' => ['secret' => str_repeat('k', 30)], 'test_ok' => true, 'tested_at' => now(), 'active' => true])->id);
    $hook = function (array $body, ?string $key = null) use ($id): TestResponse {
        $json = (string) json_encode($body);
        app()->forgetScopedInstances();

        return $this->call('POST', "/api/hooks/calls/{$this->centre->id}/{$id}", [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => 'sha256='.hash_hmac('sha256', $json, $key ?? str_repeat('k', 30))], $json);
    };
    $hook(['id' => '1', 'kind' => 'missed', 'from' => '+27721321099'], 'wrong')->assertForbidden();
    $hook(['id' => '1', 'kind' => 'missed', 'from' => '+27721321099'])->assertOk();
    $hook(['id' => '1', 'kind' => 'missed', 'from' => '+27721321099'])->assertOk();
    $this->travel(5)->minutes();
    $hook(['id' => '2', 'kind' => 'missed', 'from' => '0721321099'])->assertOk();
    $hook(['id' => '3', 'kind' => 'missed', 'from' => 'anonymous'])->assertOk();
    $hook(['id' => '4', 'kind' => 'answered', 'from' => '+27721321098'])->assertOk();
    $row = ($this->props)(($this->as)(W_AGENT)->get('/centre/calls'))['board']['rows'];
    // The number is in the files. The list does not say whose it is.
    expect($row)->toHaveCount(1)->and($row[0]['name'])->toBe('No name yet')->and($row[0]['late'])->toBeTrue();
    ($this->turn)(['staff']);
    $hook(['id' => '9', 'kind' => 'missed', 'from' => '+27721321097'])->assertOk();
    expect(($this->in)(fn (): int => PhoneCall::query()->count()))->toBe(1);
});

it('tests a secret for the phone service, and does not take a short one', function (): void {
    ($this->as)(W_OWNER)->put('/centre/settings/connections/phone', ['service' => 'call_hook', 'keys' => ['secret' => 'short']]);
    ($this->as)(W_OWNER)->post('/centre/settings/connections/phone/test');
    expect(($this->in)(fn (): ?bool => CentreConnection::query()->where('kind', 'phone')->first()?->test_ok))->toBeFalse();
});

/* ---------- Limits ---------- */

it('lets nobody change what happened with a call', function (string $sql): void {
    ($this->call)();
    expect(fn () => ($this->in)(fn () => DB::statement($sql)))->toThrow(QueryException::class);
})->with(['delete from phone_tries', "update phone_tries set what = 'x'"]);

it('is closed when it is off, and for another centre', function (): void {
    $call = ($this->call)();
    ($this->ask)(W_DOCTOR);
    $leave = ($this->leave)()->id;
    $other = openCentre('Other', '0821322050');
    at($this, '0821322050', $other)->get("/centre/calls/{$call}")->assertNotFound();
    at($this, '0821322050', $other)->post("/centre/work/leaves/{$leave}/answer", ['yes' => true])->assertNotFound();
    ($this->turn)([]);

    foreach (['/centre/work', '/centre/mine', '/centre/calls', '/centre/calls/new', "/centre/calls/{$call}"] as $path) {
        ($this->as)(W_OWNER)->get($path)->assertNotFound();
    }

    ($this->ask)(W_DOCTOR, ['first' => '2027-09-01', 'last' => '2027-09-02'])->assertNotFound();
    $home = ($this->props)(($this->as)(W_OWNER)->get('/centre'));
    expect($home['leaveAsks'])->toBeNull()->and($home['callsWait'])->toBeNull();
});

it('shows each role only its own', function (): void {
    ($this->as)(W_HR)->get('/centre/calls')->assertForbidden();
    ($this->as)(W_AGENT)->get('/centre/work')->assertForbidden();
    ($this->as)(W_NURSE)->get('/centre/calls/new')->assertForbidden();
    ($this->as)(W_AGENT)->get('/centre/mine')->assertOk();
    expect(LeaveDesk::UPDATE)->toBe('staff')->and(($this->in)(fn (): int => StaffWork::query()->count() + Patient::query()->count()))->toBe(2);
});
