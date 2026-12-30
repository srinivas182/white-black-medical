<?php

declare(strict_types=1);

use App\AfterHome\AfterDesk;
use App\AfterHome\AfterLine;
use App\AfterHome\AfterRule;
use App\AfterHome\NextDoor;
use App\AfterHome\NextReport;
use App\Booking\CareLink;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\GoingHome\HomeDesk;
use App\GoingHome\HomePaper;
use App\GoingHome\MyGoingHome;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Stay;
use App\Wards\Ward;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const AFTER_OWNER = '0821980001';
const AFTER_NURSE = '0821980002';
const AFTER_DOCTOR = '0821980003';
const AFTER_SECOND = '0821980004';
const AFTER_DESK = '0821980005';
const AFTER_PATIENT = '0821980006';
const AFTER_OTHER = '0821980007';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-10-20 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', AFTER_OWNER, 'hospital');

    foreach (['wards', HomeDesk::UPDATE, AfterDesk::UPDATE, 'has-died'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[AFTER_NURSE, 'Grace', ['ward-nurse']], [AFTER_DOCTOR, 'Dr Zulu', ['ward-doctor']], [AFTER_SECOND, 'Dr Khan', ['ward-doctor']], [AFTER_DESK, 'Rita', ['receptionist']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $doctor = (string) StaffMember::query()->get()->firstWhere('name', 'Dr Zulu')?->id;
        Ward::create(['name' => 'Ward A']);

        foreach ([['Nomvula', '1983-02-25', AFTER_PATIENT], ['Sipho', '1980-02-20', '0821980099']] as $i => [$first, $born, $phone]) {
            $p = app(PatientBook::class)->register(new PatientDetails($first, 'Dube', $born, 'female', 'none', null, (string) Phone::from($phone), 'cash', null, 'yes'), [], 40, $owner)->id;
            $stay = Stay::create(['number' => $i + 1, 'patient_id' => $p, 'why' => 'A secret reason', 'state' => 'gone', 'way' => 'home', 'asked_by' => $owner->id, 'asked_at' => now()->subDays(6), 'in_at' => now()->subDays(6), 'ended_at' => now()->subDays(3), 'ended_by' => $owner->id, 'key' => (string) str()->uuid()])->id;
            $this->{"paper{$first}"} = HomePaper::create(['stay_id' => $stay, 'key' => (string) str()->uuid(), 'lines' => [['key' => 'a', 'kind' => 'why', 'words' => 'Your lung was ill.'], ['key' => 'b', 'kind' => 'contact', 'words' => 'Ward A', 'phone' => '011 555 0142']], 'made_by' => $doctor, 'signed_by' => $doctor, 'signed_at' => now()->subDays(3)])->id;
            [$this->{$first}, $this->{"file{$first}"}] = [$stay, $p];
        }
    });
    $self = Account::forPhone(Phone::from(AFTER_PATIENT))->people()->firstOrCreate(['relation' => 'self'], ['first_name' => 'Nomvula', 'last_name' => 'Dube', 'birth_date' => '1983-02-25']);
    $this->link = CareLink::create(['person_id' => $self->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $this->fileNomvula, 'checked_at' => now(), 'sees_all' => true])->id;
    $this->key = fn (): string => (string) str()->uuid();
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/after-home');
    $this->post = fn (string $path, array $said = [], string $by = AFTER_NURSE) => ($this->as)($by)->post("/centre/after-home/{$path}", ['key' => ($this->key)(), ...$said]);
    $this->questions = ['days' => '2', 'tries' => '2', 'readDays' => '3', 'questions' => [['words' => 'Do you feel worse?', 'look' => 'yes'], ['words' => 'Does somebody help you?', 'look' => '']]];
    $this->rule = function (): string {
        ($this->post)('rules', $this->questions)->assertSessionHas('message.kind', 'done');
        $id = ($this->in)(fn () => AfterRule::query()->whereNull('signed_at')->whereNull('off_at')->sole()->id);
        ($this->post)("rules/{$id}/sign", ['read' => true], AFTER_DOCTOR)->assertSessionHas('message.kind', 'done');

        return $id;
    };
    $this->board = fn (): array => collect(($this->as)(AFTER_NURSE)->get('/centre/after-home')->assertOk()->viewData('page')['props']['board']['rows'])->keyBy('id')->all();
    $this->file = fn (?string $stay = null, string $by = AFTER_NURSE): array => ($this->as)($by)->get('/centre/after-home/'.($stay ?? $this->Nomvula))->assertOk()->viewData('page')['props']['file'];
    $this->mine = fn (): array => at($this, AFTER_PATIENT)->get('/me/stay/home')->assertOk()->viewData('page')['props']['page']['rows'][0]['after'];
    $this->say = fn (string $step, array $said = [], string $of = AFTER_PATIENT) => at($this, $of)->from('/me/stay/home')->post("/me/stay/{$this->link}/home/{$this->paperNomvula}/{$step}", ['key' => ($this->key)(), ...$said]);
    $this->called = fn (array $answers = ['q1' => 'no', 'q2' => 'yes'], array $more = [], ?string $stay = null) => ($this->post)(($stay ?? $this->Nomvula).'/called', ['rule' => ($this->in)(fn () => AfterRule::now()?->id) ?? '', 'answers' => $answers, 'who' => 'Nomvula', 'words' => '', 'agreed' => '', ...$more]);
    $this->words = ['parts' => ['for' => 'An infection of the lung', 'done' => 'Medicine for four days', 'now' => 'Walks alone', 'changed' => '', 'open' => ''], 'asks' => [['words' => 'Listen to the lung', 'day' => '2027-10-28']], 'name' => 'Ward A', 'phone' => '011 555 0142'];
    $this->report = function (array $more = []): string {
        ($this->post)("{$this->Nomvula}/report", [...$this->words, ...$more], AFTER_DOCTOR)->assertSessionHas('message.kind', 'done');
        $id = ($this->in)(fn () => NextReport::query()->whereNull('signed_at')->whereNull('off_at')->sole()->id);
        ($this->post)("reports/{$id}/sign", ['read' => true], AFTER_DOCTOR)->assertSessionHas('message.kind', 'done');

        return $id;
    };
    $this->ask = function (string $report, string $name = 'Dr Botha'): string {
        ($this->post)("reports/{$report}/ask", ['name' => $name, 'practice' => 'Main Road', 'phone' => '011 555 0180'])->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn () => NextDoor::query()->get()->sole(fn (NextDoor $d): bool => $d->who['name'] === $name && $d->report_id === $report)->id);
    };
    $this->open = fn (string $door): array => ($this->post)("doors/{$door}/open")->assertSessionHas('message.kind', 'done')->baseResponse->getSession()->get('door');
    $this->outside = function (array $made): void {
        $this->flushSession();
        $this->get($made['link'])->assertRedirect('/next');
    };
});

it('is gone when it is off, and the page for home stays as it was', function (): void {
    ($this->rule)();
    Update::query()->where('key', AfterDesk::UPDATE)->delete();
    app()->forgetScopedInstances();
    ($this->as)(AFTER_NURSE)->get('/centre/after-home')->assertNotFound();
    expect(at($this, AFTER_PATIENT)->get('/me/stay/home')->viewData('page')['props']['page']['rows'][0]['after'])->toBeNull();
    $this->artisan('home:ask')->assertSuccessful();
    expect(($this->in)(fn () => CentreMessage::query()->whereNotNull('patient_id')->count()))->toBe(0);
});

it('is only for whoever cares for the patient', function (): void {
    ($this->as)(AFTER_DESK)->get('/centre/after-home')->assertForbidden();
    ($this->post)("{$this->Nomvula}/report", $this->words)->assertForbidden();
    ($this->say)('after', ['rule' => ($this->key)(), 'answers' => []], AFTER_OTHER)->assertNotFound();
});

it('asks nobody before a doctor who did not write it has signed the days and questions', function (): void {
    expect(($this->board)()[$this->Nomvula]['check'])->toBe('none');
    ($this->post)('rules', ['days' => '', 'tries' => '0', 'readDays' => '99', 'questions' => [['words' => '']]])->assertSessionHasErrors(['days', 'tries', 'readDays', 'questions.0.words']);
    ($this->post)('rules', $this->questions, AFTER_DOCTOR)->assertSessionHas('message.kind', 'done');
    $id = ($this->in)(fn () => AfterRule::query()->sole()->id);
    ($this->post)("rules/{$id}/sign", ['read' => true])->assertForbidden();
    ($this->post)("rules/{$id}/sign", ['read' => true], AFTER_DOCTOR)->assertSessionHas('message.kind', 'stopped');
    expect(($this->mine)()['questions'])->toBeNull();
    ($this->post)("rules/{$id}/sign", ['read' => true], AFTER_SECOND)->assertSessionHas('message.kind', 'done');
    expect(($this->mine)()['questions']['list'])->toHaveCount(2)->and(($this->board)()[$this->Nomvula]['check'])->toBe('call');
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::table('after_rules')->update(['body' => '{}']))))->toThrow(QueryException::class);
});

it('sends one message in the daytime, without a word about health, and calls whoever has no app', function (): void {
    ($this->rule)();
    $this->artisan('home:ask')->assertSuccessful();
    $this->artisan('home:ask')->assertSuccessful();
    ($this->in)(function (): void {
        $m = CentreMessage::query()->whereNotNull('patient_id')->sole();
        expect($m->template)->toBe('after_home')->and($m->patient_id)->toBe($this->fileNomvula);
    });
    expect(($this->board)()[$this->Nomvula]['check'])->toBe('asked')->and(($this->board)()[$this->Sipho]['check'])->toBe('call');
    $this->travel(1)->days();
    expect(($this->board)()[$this->Nomvula]['check'])->toBe('call');
});

it('asks nobody too early', function (): void {
    ($this->rule)();
    ($this->in)(fn () => Stay::query()->whereKey($this->Nomvula)->update(['ended_at' => now()->subDay()]));
    expect(($this->board)()[$this->Nomvula]['check'])->toBe('soon')->and(($this->mine)()['questions'])->toBeNull();
    $this->artisan('home:ask')->assertSuccessful();
    expect(($this->in)(fn () => CentreMessage::query()->whereNotNull('patient_id')->count()))->toBe(0);
});

it('says "call" to the patient at once when an answer worries, and waits for a doctor', function (): void {
    $rule = ($this->rule)();
    ($this->say)('after', ['rule' => $rule, 'answers' => ['q1' => 'no'], 'words' => ''])->assertSessionHasErrors('answers.q2');
    ($this->say)('after', ['rule' => $rule, 'answers' => ['q1' => 'unknown', 'q2' => 'yes'], 'words' => 'I am hot'])->assertSessionHasNoErrors()->assertSessionMissing('message');
    expect(($this->mine)()['said'])->toMatchArray(['look' => true, 'seen' => null, 'words' => 'I am hot'])->and(($this->board)()[$this->Nomvula]['check'])->toBe('look');
    $line = ($this->in)(fn () => AfterLine::query()->where('kind', 'said')->sole()->id);
    ($this->post)("{$this->Nomvula}/seen/{$line}", ['words' => 'Comes in today'])->assertForbidden();
    ($this->post)("{$this->Sipho}/seen/{$line}", ['words' => 'Comes in today'], AFTER_DOCTOR)->assertNotFound();
    // A call does not make the worry go away. A doctor does.
    ($this->called)()->assertSessionHas('message.kind', 'done');
    expect(($this->board)()[$this->Nomvula]['check'])->toBe('look');
    ($this->post)("{$this->Nomvula}/seen/{$line}", ['words' => 'Comes in today'], AFTER_DOCTOR)->assertSessionHas('message.kind', 'done');
    ($this->post)("{$this->Nomvula}/seen/{$line}", ['words' => 'Again'], AFTER_SECOND)->assertSessionHas('message.kind', 'stopped');
    expect(($this->board)()[$this->Nomvula]['check'])->toBe('done');
    ($this->say)('after', ['rule' => $rule, 'answers' => ['q1' => 'no', 'q2' => 'yes'], 'words' => ''])->assertSessionHas('message.kind', 'stopped');
});

it('lets a nurse read words that do not worry', function (): void {
    ($this->say)('after', ['rule' => ($this->rule)(), 'answers' => ['q1' => 'no', 'q2' => 'yes'], 'words' => 'Thank you all'])->assertSessionHas('message.title', 'Thank you');
    expect(($this->board)()[$this->Nomvula]['check'])->toBe('read');
    ($this->post)("{$this->Nomvula}/seen/".($this->in)(fn () => AfterLine::query()->where('kind', 'said')->sole()->id), ['words' => 'Read'])->assertSessionHas('message.kind', 'done');
    expect(($this->board)()[$this->Nomvula]['check'])->toBe('done');
});

it('writes a call down, a missed one too, and says when it was often enough', function (): void {
    ($this->rule)();
    ($this->called)(['q1' => 'no'], ['who' => ''])->assertSessionHasErrors(['who', 'answers.q2']);
    ($this->post)("{$this->Nomvula}/missed")->assertSessionHas('message.kind', 'done');
    expect(($this->board)()[$this->Nomvula])->toMatchArray(['check' => 'call', 'tries' => 1]);
    ($this->post)("{$this->Nomvula}/missed");
    expect(($this->board)()[$this->Nomvula]['check'])->toBe('lost');
    ($this->called)(['q1' => 'yes', 'q2' => 'no'], ['agreed' => 'Comes on Monday'])->assertSessionHas('message.title', 'Written down. A doctor has to look now');
    expect(($this->mine)()['said'])->toMatchArray(['phone' => true, 'agreed' => 'Comes on Monday'])->and(($this->board)()[$this->Nomvula]['check'])->toBe('look');
    ($this->post)("{$this->Sipho}/stop", ['words' => 'Does not want it'])->assertSessionHas('message.kind', 'done');
    expect(($this->board)()[$this->Sipho]['check'])->toBe('stop');
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::table('after_lines')->delete())))->toThrow(QueryException::class);
});

it('keeps things for the home until they are there, and until they went back', function (): void {
    ($this->post)("{$this->Nomvula}/things", ['name' => ''])->assertSessionHasErrors('name');
    ($this->post)("{$this->Nomvula}/things", ['name' => 'Walking frame', 'from' => 'Lending shop', 'phone' => '011 555 0170', 'needed' => '2027-10-19', 'back' => '2027-11-20'])->assertSessionHas('message.text', 'Nothing was ordered. Somebody still has to arrange it.');
    expect(($this->board)()[$this->Nomvula])->toMatchArray(['things' => 1, 'thingsLate' => 1])->and(($this->mine)()['things'][0])->toMatchArray(['name' => 'Walking frame', 'state' => 'wanted']);
    $thing = ($this->file)()['things'][0]['id'];
    ($this->post)("{$this->Sipho}/things/{$thing}", ['state' => 'there'])->assertNotFound();
    ($this->post)("{$this->Nomvula}/things/{$thing}", ['state' => 'there'])->assertSessionHas('message.kind', 'done');
    expect(($this->board)()[$this->Nomvula])->toMatchArray(['things' => 0, 'thingsLate' => 0]);
    $this->travel(35)->days();
    expect(($this->file)()['things'][0])->toMatchArray(['state' => 'there', 'late' => true]);
    ($this->post)("{$this->Nomvula}/things/{$thing}", ['state' => 'back']);
    expect(($this->file)()['things'][0])->toMatchArray(['state' => 'back', 'late' => false]);
});

it('sends a report only after the yes of the patient, to one named doctor', function (): void {
    $door = ($this->ask)($report = ($this->report)());
    expect(($this->in)(fn () => CentreMessage::query()->whereNotNull('patient_id')->sole()->template))->toBe('next_doctor');
    ($this->post)("doors/{$door}/open")->assertSessionHas('message.kind', 'stopped');
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::table('next_doors')->update(['state' => 'open']))))->toThrow(QueryException::class);
    // The patient reads exactly what goes out.
    expect(($this->mine)()['report'])->toMatchArray(['id' => $report])->and(($this->mine)()['report']['doors'][0]['state'])->toBe('asked');
    ($this->say)("doctors/{$door}/yes", [], AFTER_OTHER)->assertNotFound();
    ($this->say)("doctors/{$door}/yes")->assertSessionHas('message.title', 'You said yes');
    expect(($this->board)()[$this->Nomvula]['report'])->toBe('yes');
    $made = ($this->open)($door);
    expect(($this->board)()[$this->Nomvula]['report'])->toBe('sent');

    ($this->outside)($made);
    expect($this->get('/next')->assertOk()->viewData('page')['props']['open'])->toBeNull();
    $this->from('/next')->post('/next/open', ['code' => $made['code']])->assertRedirect('/next');
    $page = $this->get('/next')->assertHeader('X-Robots-Tag', 'noindex')->viewData('page')['props']['open'];
    expect($page['patient']['name'])->toBe('Nomvula Dube')->and($page['report']['asks'][0]['words'])->toBe('Listen to the lung')->and(json_encode($page))->not->toContain('A secret reason');
    $this->post('/next/took', ['by' => 'Dr Botha', 'key' => ($this->key)()])->assertSessionHas('message.kind', 'done');
    $this->post('/next/ask', ['words' => 'Until when the medicine?', 'key' => ($this->key)()])->assertSessionHas('message.kind', 'done');
    expect(($this->board)()[$this->Nomvula])->toMatchArray(['report' => 'read', 'questions' => 1]);
    $f = ($this->file)()['doors'][0];
    expect($f['took']['by'])->toBe('Dr Botha');
    ($this->post)("doors/{$door}/reply/{$f['talk'][0]['id']}", ['words' => 'Until the box is empty'], AFTER_DOCTOR)->assertSessionHas('message.kind', 'done');
    expect(($this->board)()[$this->Nomvula]['questions'])->toBe(0);
});

it('closes the door when the patient stops it, after five wrong codes, and with a new report', function (): void {
    $report = ($this->report)();
    $door = ($this->ask)($report);
    ($this->say)("doctors/{$door}/yes");
    $made = ($this->open)($door);
    ($this->outside)($made);
    $this->post('/next/open', ['code' => $made['code']]);
    ($this->say)("doctors/{$door}/stop")->assertSessionHas('message.title', 'Stopped');
    ($this->outside)($made);
    $this->from('/next')->post('/next/open', ['code' => $made['code']])->assertSessionHas('message.kind', 'stopped');

    $second = ($this->ask)($report, 'Dr Pillay');
    ($this->post)("doors/{$second}/answer", ['yes' => true, 'by' => 'Nomvula'])->assertSessionHasErrors('told');
    ($this->post)("doors/{$second}/answer", ['yes' => true, 'by' => 'Nomvula', 'told' => true])->assertSessionHas('message.kind', 'done');
    $made = ($this->open)($second);
    ($this->outside)($made);

    foreach (range(1, 5) as $i) {
        $this->from('/next')->post('/next/open', ['code' => 'WRONG-WRONG'])->assertSessionHas('message.kind', 'stopped');
    }

    $this->from('/next')->post('/next/open', ['code' => $made['code']])->assertSessionHas('message.kind', 'stopped');
    expect(collect(($this->file)()['doors'])->firstWhere('id', $second))->toMatchArray(['state' => 'stopped', 'why' => 'codes']);

    $third = ($this->ask)($report, 'Dr Naidoo');
    ($this->say)("doctors/{$third}/yes");
    ($this->report)(['parts' => [...$this->words['parts'], 'now' => 'Needs help with the stairs']]);
    ($this->post)("doors/{$third}/open")->assertSessionHas('message.kind', 'stopped');
    ($this->post)("reports/{$report}/ask", ['name' => 'Dr X', 'practice' => 'Main Road', 'phone' => '011 555 0180'])->assertSessionHas('message.kind', 'stopped');
});

it('says when a report tells something very private, and takes no for an answer', function (): void {
    $door = ($this->ask)(($this->report)(['parts' => [...$this->words['parts'], 'done' => 'Tested for HIV']]));
    expect(($this->mine)()['report']['private'])->toBeTrue();
    ($this->say)("doctors/{$door}/no")->assertSessionHas('message.text', 'Nothing goes out. Your care stays the same.');
    ($this->say)("doctors/{$door}/yes")->assertSessionHas('message.kind', 'stopped');
    expect(($this->board)()[$this->Nomvula]['report'])->toBe('no');
});

it('sends nothing by a link for somebody from 12 to 17', function (): void {
    ($this->in)(fn () => Patient::query()->findOrFail($this->fileNomvula)->update(['birth_date' => '2013-02-25']));
    $door = ($this->ask)(($this->report)());
    ($this->post)("doors/{$door}/answer", ['yes' => true, 'by' => 'The mother', 'told' => true]);
    ($this->post)("doors/{$door}/open")->assertSessionHas('message.kind', 'stopped');
});

it('is quiet when somebody has died: no message, no call, no open door', function (): void {
    ($this->rule)();
    $door = ($this->ask)(($this->report)());
    ($this->say)("doctors/{$door}/yes");
    $made = ($this->open)($door);
    $tell = fn (array $said, string $by = AFTER_DESK) => ($this->as)($by)->post("/centre/patients/{$this->fileNomvula}/died", $said);
    $tell(['told' => '', 'day' => '2027-10-25'])->assertSessionHasErrors(['told', 'day', 'sure']);
    $tell(['told' => 'Her daughter', 'sure' => true], AFTER_NURSE)->assertForbidden();
    ($this->in)(fn () => CentreMessage::query()->whereNotNull('patient_id')->update(['state' => 'waiting']));
    $tell(['told' => 'Her daughter', 'day' => '2027-10-19', 'sure' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn () => CentreMessage::query()->whereNotNull('patient_id')->where('state', 'waiting')->count()))->toBe(0)->and(($this->board)())->not->toHaveKey($this->Nomvula);
    $this->artisan('home:ask')->assertSuccessful();
    ($this->outside)($made);
    $this->from('/next')->post('/next/open', ['code' => $made['code']])->assertSessionHas('message.kind', 'stopped');
    expect(($this->file)()['died'])->toBeTrue();
    ($this->called)()->assertSessionHas('message.kind', 'stopped');
    expect(($this->as)(AFTER_DESK)->get("/centre/patients/{$this->fileNomvula}")->viewData('page')['props']['died'])->toMatchArray(['day' => '2027-10-19', 'mayUndo' => true]);

    // A mistake is taken back with a reason, and stays readable for us.
    ($this->as)(AFTER_DESK)->post("/centre/patients/{$this->fileNomvula}/died/mistake", ['why' => 'Another person with this name'])->assertSessionHas('message.kind', 'done');
    expect(($this->board)())->toHaveKey($this->Nomvula);
    ($this->in)(fn () => expect(DB::table('patient_deaths')->count())->toBe(1));
});

it('knows it too when a stay ended with it', function (): void {
    ($this->rule)();
    ($this->in)(fn () => Stay::query()->whereKey($this->Sipho)->update(['way' => 'died']));
    expect(($this->board)())->not->toHaveKey($this->Sipho);
    ($this->as)(AFTER_DESK)->post("/centre/patients/{$this->fileSipho}/died/mistake", ['why' => 'Not so'])->assertSessionHas('message.kind', 'stopped');
});

it('gives the same to the app, and everything with "download my data"', function (): void {
    ($this->say)('after', ['rule' => ($this->rule)(), 'answers' => ['q1' => 'no', 'q2' => 'yes'], 'words' => 'All good']);
    $all = ($this->in)(fn () => app(MyGoingHome::class)->export(Account::forPhone(Phone::from(AFTER_PATIENT))));
    expect(json_encode($all))->toContain('All good');
});
