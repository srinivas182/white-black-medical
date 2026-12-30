<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\GoingHome\HomeDesk;
use App\GoingHome\HomePaper;
use App\GoingHome\HomeSheet;
use App\GoingHome\HomeText;
use App\GoingHome\HomeTold;
use App\GoingHome\HomeWords;
use App\GoingHome\MyGoingHome;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\StayMedicines\MedicineList;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\Ward;
use App\Wards\WardAccessRule;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

const GOHOME_OWNER = '0821990001';
const GOHOME_NURSE = '0821990002';
const GOHOME_DOCTOR = '0821990003';
const GOHOME_SECOND = '0821990004';
const GOHOME_DESK = '0821990005';
const GOHOME_PATIENT = '0821990006';
const GOHOME_OTHER = '0821990007';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-20 08:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', GOHOME_OWNER, 'hospital');

    foreach (['wards', 'ward-round', 'ward-nurse', 'stay-medicines', HomeDesk::UPDATE] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[GOHOME_NURSE, 'Grace', ['ward-nurse']], [GOHOME_DOCTOR, 'Dr Zulu', ['ward-doctor']], [GOHOME_SECOND, 'Dr Khan', ['ward-doctor']], [GOHOME_DESK, 'Rita', ['receptionist']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $ward = $this->ward = Ward::create(['name' => 'Ward A'])->id;

        foreach ([['Nomvula', '1983-02-25', GOHOME_PATIENT], ['Sipho', '1980-02-20', null]] as $i => [$first, $born, $phone]) {
            $p = app(PatientBook::class)->register(new PatientDetails($first, 'Dube', $born, 'female', 'none', null, $phone === null ? null : (string) Phone::from($phone), 'cash', null, $phone === null ? null : 'yes'), [], 40, $owner)->id;
            $stay = Stay::create(['number' => $i + 1, 'patient_id' => $p, 'why' => 'A secret reason', 'state' => 'in', 'asked_by' => $owner->id, 'asked_at' => now()->subDay(), 'in_at' => now()->subDay(), 'key' => (string) str()->uuid()])->id;
            BedTime::create(['stay_id' => $stay, 'patient_id' => $p, 'bed_id' => Bed::create(['ward_id' => $ward, 'name' => (string) ($i + 1)])->id, 'from_at' => now()->subDay(), 'given_by' => $owner->id]);
            [$this->{$first}, $this->{"file{$first}"}] = [$stay, $p];
        }
    });
    $self = Account::forPhone(Phone::from(GOHOME_PATIENT))->people()->firstOrCreate(['relation' => 'self'], ['first_name' => 'Nomvula', 'last_name' => 'Dube', 'birth_date' => '1983-02-25']);
    $this->link = CareLink::create(['person_id' => $self->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $this->fileNomvula, 'checked_at' => now(), 'sees_all' => true])->id;
    $this->key = fn (): string => (string) str()->uuid();
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/going-home');
    $this->post = fn (string $path, array $said = [], string $by = GOHOME_NURSE) => ($this->as)($by)->post("/centre/going-home/{$path}", ['key' => ($this->key)(), ...$said]);
    $this->home = fn (string $of = GOHOME_PATIENT) => at($this, $of)->from('/me/stay/home');
    $this->rows = fn (string $of = GOHOME_PATIENT): array => ($this->home)($of)->get('/me/stay/home')->assertOk()->viewData('page')['props']['page']['rows'];
    $this->file = fn (?string $stay = null): array => ($this->as)(GOHOME_NURSE)->get('/centre/going-home/'.($stay ?? $this->Nomvula))->assertOk()->viewData('page')['props']['file'];
    $this->board = fn (): array => ($this->as)(GOHOME_NURSE)->get('/centre/going-home')->assertOk()->viewData('page')['props']['board'];
    $this->lines = [['kind' => 'home', 'words' => 'Walk a little each day.'], ['kind' => 'now', 'words' => 'You cannot get enough air.'], ['kind' => 'next', 'words' => 'We look at the wound.', 'day' => '2027-09-28', 'time' => '09:30'], ['kind' => 'contact', 'words' => 'Ward A, day and night', 'phone' => '011 555 0142']];
    $this->paper = fn (bool $signed = true): HomePaper => ($this->in)(fn () => HomePaper::query()->where('stay_id', $this->Nomvula)->whereNull('off_at')->whereNull('signed_at', not: $signed)->sole());
    $this->ready = function (array $said = []): HomePaper {
        ($this->post)($this->Nomvula, ['lines' => $this->lines, 'asksUntil' => '2027-10-04', ...$said])->assertSessionHas('message.kind', 'done');
        ($this->post)('pages/'.($this->paper)(false)->id.'/sign', ['read' => true], GOHOME_DOCTOR)->assertSessionHas('message.kind', 'done');

        return ($this->paper)();
    };
    $this->my = fn (string $step, array $said, ?string $paper = null, string $of = GOHOME_PATIENT) => ($this->home)($of)->post("/me/stay/{$this->link}/home/".($paper ?? ($this->paper)()->id)."/{$step}", ['key' => ($this->key)(), ...$said]);
});

it('is gone when it is off, for the ward and the patient', function (): void {
    ($this->ready)();
    Update::query()->where('key', HomeDesk::UPDATE)->delete();
    app()->forgetScopedInstances();
    ($this->as)(GOHOME_NURSE)->get('/centre/going-home')->assertNotFound();
    ($this->my)('ask', ['words' => 'May I drive?'])->assertNotFound();
    expect(($this->rows)())->toBe([])->and(($this->home)()->get('/me')->viewData('page')['props']['goingHome'])->toBeNull();
});

it('is for the people of the ward, and only a doctor signs', function (): void {
    ($this->as)(GOHOME_DESK)->get('/centre/going-home')->assertForbidden();
    ($this->as)(GOHOME_DESK)->get("/centre/going-home/{$this->Nomvula}")->assertForbidden();
    ($this->post)($this->Nomvula, ['lines' => $this->lines]);
    ($this->post)('pages/'.($this->paper)(false)->id.'/sign', ['read' => true])->assertForbidden();
    ($this->post)('pages/'.($this->paper)(false)->id.'/sign', [], GOHOME_DOCTOR)->assertSessionHasErrors('read');
    // Before the signature nobody at home sees it, and nobody prints it.
    expect(($this->rows)())->toBe([]);
    ($this->as)(GOHOME_NURSE)->get("/centre/going-home/{$this->Nomvula}/paper")->assertNotFound();
});

it('writes for nobody of a ward where this person does not work now', function (): void {
    $paper = ($this->ready)();
    Update::query()->create(['key' => 'ward-access', 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    ($this->in)(fn () => WardAccessRule::create(['on' => true, 'always' => ['ward-manager'], 'before_minutes' => 30, 'after_minutes' => 30, 'open_minutes' => 60, 'words' => 'x', 'made_by' => StaffMember::query()->firstOrFail()->id]));
    ($this->as)(GOHOME_NURSE)->get("/centre/going-home/{$this->Nomvula}")->assertInertia(fn (AssertableInertia $p) => $p->component('centre/WardDoor'));
    ($this->post)("pages/{$paper->id}/given", ['who' => 'Her', 'lang' => 'en'])->assertNotFound();
    ($this->post)($this->Nomvula, ['lines' => $this->lines])->assertSessionHas('message.title', 'Another ward');
    expect(($this->board)()['rows'])->toBe([])->and(($this->in)(fn () => HomePaper::query()->count()))->toBe(1);
});

it('needs something to do, a sign, and a phone number that somebody answers', function (): void {
    ($this->post)($this->Nomvula, ['lines' => []])->assertSessionHasErrors(['home', 'now', 'contact']);
    ($this->post)($this->Nomvula, ['lines' => [...$this->lines, ['kind' => 'contact', 'words' => 'Somebody', 'phone' => 'ask at the door']]])->assertSessionHasErrors('lines.4.phone');
    ($this->post)($this->Nomvula, ['lines' => [...$this->lines, ['kind' => 'next', 'words' => 'A visit', 'day' => '2027-09-01']]])->assertSessionHasErrors('lines.4.day');
    ($this->post)($this->Nomvula, ['lines' => [['kind' => 'rocket', 'words' => 'Up']]])->assertSessionHasErrors('lines.0.kind');
    ($this->post)($this->Nomvula, ['lines' => $this->lines, 'asksUntil' => '2027-09-19'])->assertSessionHasErrors('asksUntil');
    // Without a number for the same day it still has the ambulance: one kind of sign is enough.
    ($this->post)($this->Nomvula, ['lines' => array_values(array_filter($this->lines, fn (array $l): bool => $l['kind'] !== 'now'))])->assertSessionHasErrors('now');
});

it('shows the signed page at home, with the numbers of the country, and a message that says nothing about health', function (): void {
    ($this->ready)();
    $r = ($this->rows)()[0];
    expect($r)->toMatchArray(['who' => 'Nomvula', 'inside' => true, 'read' => null, 'mayAsk' => true, 'medicines' => null])
        ->and(array_column($r['emergency'], 'number'))->toBe(['10177', '112'])
        ->and($r['texts']['en'])->toMatchArray(['title.now' => 'Call an ambulance at once if', 'p2' => 'You cannot get enough air.'])
        ->and($r['signed']['by'])->toBe('Dr Zulu')
        ->and(($this->home)()->get('/me')->viewData('page')['props']['goingHome'])->toBe(1);
    ($this->in)(function (): void {
        $m = CentreMessage::query()->where('template', 'home_paper')->sole();
        expect($m->values)->toHaveKeys(['centre', 'link'])->toHaveCount(2)->and($m->values['link'])->toEndWith('/me/stay/home');
    });
    ($this->my)('read', ['lang' => 'zu'])->assertNotFound();
    ($this->my)('read', ['lang' => 'en'])->assertSessionHas('message.kind', 'done');
    expect(($this->rows)()[0]['read'])->toBe('English')->and(($this->home)()->get('/me')->viewData('page')['props']['goingHome'])->toBe(0);
    // It stays after going home, also when nobody asks any more.
    ($this->in)(fn () => Stay::query()->whereKey($this->Nomvula)->update(['state' => 'gone', 'way' => 'home', 'ended_at' => now()]));
    $this->travel(200)->days();
    expect(($this->rows)()[0])->toMatchArray(['inside' => false, 'gone' => '2027-09-20', 'mayAsk' => false]);
});

it('shows it to nobody else', function (): void {
    $paper = ($this->ready)();
    Account::forPhone(Phone::from(GOHOME_OTHER))->people()->create(['relation' => 'self', 'first_name' => 'Zola', 'last_name' => 'Ndlovu', 'birth_date' => '1990-01-01']);
    expect(($this->rows)(GOHOME_OTHER))->toBe([]);
    ($this->my)('ask', ['words' => 'What is it?'], $paper->id, GOHOME_OTHER)->assertNotFound();
    // A page of somebody else in the same hospital.
    ($this->post)($this->Sipho, ['lines' => $this->lines]);
    $his = ($this->in)(fn () => HomePaper::query()->where('stay_id', $this->Sipho)->sole()->id);
    ($this->post)("pages/{$his}/sign", ['read' => true], GOHOME_DOCTOR);
    ($this->my)('read', ['lang' => 'en'], $his)->assertNotFound();
});

it('is said back in own words, explained once more, and never keeps anybody', function (): void {
    $paper = ($this->ready)();
    ($this->my)('said', ['topic' => 'signs', 'words' => 'x'])->assertSessionHasErrors('words');
    ($this->my)('said', ['topic' => 'points', 'words' => 'Ten of ten'])->assertSessionHasErrors('topic');
    ($this->my)('said', ['topic' => 'signs', 'words' => 'I wait until Monday'])->assertSessionHas('message.kind', 'done');
    expect(($this->file)()['state'])->toMatchArray(['waits' => 1, 'right' => 0])->and(($this->rows)()[0]['said']->signs['right'])->toBeNull();
    ($this->post)("pages/{$paper->id}/heard", ['topic' => 'signs', 'words' => 'I wait until Monday', 'who' => 'Nomvula'])->assertSessionHasErrors('right');
    ($this->post)("pages/{$paper->id}/heard", ['topic' => 'signs', 'words' => 'I wait until Monday', 'who' => 'Nomvula', 'right' => false]);
    expect(($this->file)()['state'])->toMatchArray(['waits' => 0, 'again' => 1]);
    $key = ($this->key)();

    foreach ([1, 2] as $twice) {
        ($this->post)("pages/{$paper->id}/heard", ['topic' => 'signs', 'words' => 'I call the ambulance at once', 'who' => 'Nomvula', 'right' => true, 'key' => $key])->assertSessionHas('message.kind', 'done');
    }

    expect(($this->file)()['state'])->toMatchArray(['again' => 0, 'right' => 1])->and(($this->rows)()[0]['said']->signs)->toMatchArray(['right' => true, 'heard' => 'Grace'])
        ->and(($this->in)(fn () => HomeTold::query()->where('kind', 'heard')->count()))->toBe(2);
    // Two topics are open, no paper was given, and the stay still ends.
    ($this->as)(GOHOME_NURSE)->post("/centre/stays/{$this->Nomvula}/end", ['way' => 'home', 'words' => 'She wants to go'])->assertSessionHas('message.kind', 'done');
});

it('takes questions until the day that the hospital has written, and a person answers', function (): void {
    ($this->ready)();
    ($this->in)(fn () => Stay::query()->whereKey($this->Nomvula)->update(['state' => 'gone', 'way' => 'home', 'ended_at' => now()]));
    $key = ($this->key)();
    ($this->my)('ask', ['words' => 'May I carry my boy?', 'key' => $key])->assertSessionHas('message.kind', 'done');
    ($this->my)('ask', ['words' => 'May I carry my boy?', 'key' => $key]);
    $board = ($this->board)();
    expect($board['rows'][0])->toMatchArray(['asks' => 1, 'inside' => false])->and(($this->as)(GOHOME_NURSE)->get('/centre')->viewData('page')['props']['goingHome'])->toBe(1);
    // A new page does not make the question disappear.
    ($this->ready)();
    $f = ($this->file)();
    expect($f['asks'])->toHaveCount(1)->and($f['state']['asks'])->toBe(1);
    ($this->post)("{$this->Sipho}/reply/{$f['asks'][0]['id']}", ['words' => 'Yes'])->assertNotFound();
    ($this->post)("{$this->Nomvula}/reply/{$f['asks'][0]['id']}", ['words' => ''])->assertSessionHasErrors('words');
    ($this->post)("{$this->Nomvula}/reply/{$f['asks'][0]['id']}", ['words' => 'Not before the visit.'])->assertSessionHas('message.text', 'The patient got a message and can read it now.');
    ($this->post)("{$this->Nomvula}/reply/{$f['asks'][0]['id']}", ['words' => 'Yes'], GOHOME_DOCTOR)->assertSessionHas('message.kind', 'stopped');
    expect(($this->rows)()[0]['asks'][0]['reply'])->toMatchArray(['words' => 'Not before the visit.', 'by' => 'Grace']);
    $this->travel(15)->days();
    ($this->my)('ask', ['words' => 'And now?'])->assertSessionHas('message.kind', 'stopped');
});

it('has no box for questions when the hospital reads none', function (): void {
    ($this->ready)(['asksUntil' => null]);
    expect(($this->rows)()[0]['mayAsk'])->toBeFalse();
    ($this->my)('ask', ['words' => 'Hello?'])->assertSessionHas('message.kind', 'stopped');
});

it('makes a new version, and what was said about the old one does not count any more', function (): void {
    $old = ($this->ready)();
    ($this->post)("pages/{$old->id}/heard", ['topic' => 'home', 'words' => 'I walk', 'who' => 'Nomvula', 'right' => true]);
    ($this->post)($this->Nomvula, ['lines' => [...$this->lines, ['kind' => 'home', 'words' => 'Keep the wound dry.']]]);
    // Until the signature the old one counts.
    expect(($this->rows)()[0]['id'])->toBe($old->id);
    ($this->post)('pages/'.($this->paper)(false)->id.'/sign', ['read' => true], GOHOME_DOCTOR);
    expect(($this->rows)())->toHaveCount(1)->and(($this->rows)()[0]['id'])->not->toBe($old->id)->and(($this->file)()['state']['right'])->toBe(0);
    ($this->my)('said', ['topic' => 'home', 'words' => 'I walk'], $old->id)->assertSessionHas('message.text', 'There is a new page. Read it first.');
});

it('shows another language only as a whole, and only after a second person', function (): void {
    ($this->post)('sheets', ['name' => 'After an operation', 'lines' => [['kind' => 'home', 'words' => 'Walk a little each day.'], ['kind' => 'now', 'words' => 'You cannot get enough air.']]])->assertSessionHas('message.kind', 'done');
    $sheet = ($this->in)(fn () => HomeSheet::query()->sole());
    ($this->post)("sheets/{$sheet->id}/sign", ['read' => true], GOHOME_DOCTOR)->assertSessionHas('message.kind', 'done');
    ($this->post)("sheets/{$sheet->id}/words", ['lang' => 'zu', 'words' => ['s1' => 'a']])->assertSessionHasErrors(['words.title_home', 'words.s2']);
    ($this->post)("sheets/{$sheet->id}/words", ['lang' => 'zu', 'words' => ['title_home' => 'A', 'title_now' => 'B', 's1' => 'C', 's2' => 'D']])->assertSessionHas('message.kind', 'done');
    $words = ($this->in)(fn () => HomeWords::query()->sole()->id);
    ($this->post)("words/{$words}/check", ['speaks' => true, 'read' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->post)("words/{$words}/check", ['speaks' => true, 'read' => true], GOHOME_SECOND)->assertSessionHas('message.kind', 'done');

    $lines = [['key' => 's1', ...$this->lines[0]], ['key' => 's2', ...$this->lines[1]], $this->lines[3]];
    $paper = ($this->ready)(['sheet' => $sheet->id, 'lines' => $lines]);
    // The phone number of the ward is not in this language yet.
    expect(array_keys(($this->rows)()[0]['texts']))->toBe(['en'])->and(($this->file)()['paper']['missing']['zu'])->toBe(['title.contact', 'p1']);
    ($this->post)("pages/{$paper->id}/words", ['lang' => 'zu', 'words' => ['title_contact' => 'E', 'p1' => 'F']]);
    expect(array_keys(($this->rows)()[0]['texts']))->toBe(['en']);
    $own = ($this->in)(fn () => HomeWords::query()->whereNotNull('paper_id')->sole()->id);
    ($this->post)("words/{$own}/check", ['speaks' => true, 'read' => true], GOHOME_SECOND)->assertRedirect("/centre/going-home/{$this->Nomvula}");
    expect(($this->rows)()[0]['texts']['zu'])->toEqual(['title.home' => 'A', 's1' => 'C', 'title.now' => 'B', 's2' => 'D', 'title.contact' => 'E', 'p1' => 'F']);

    // One word changed in English: the old words in the other language do not fit any more.
    $lines[1]['words'] = 'You cannot get enough air when you walk.';
    ($this->ready)(['sheet' => $sheet->id, 'lines' => $lines]);
    expect(array_keys(($this->rows)()[0]['texts']))->toBe(['en']);
});

it('covers a line only when the English is the same to the letter', function (): void {
    $en = HomeText::english([['key' => 'a', 'kind' => 'home', 'words' => 'Walk']], ['home' => 'At home', 'now' => 'At once']);
    expect($en)->toBe(['title.home' => 'At home', 'a' => 'Walk'])
        ->and(HomeText::cover($en, [['en' => ['a' => 'Walk'], 'words' => ['a' => '1']], ['en' => ['a' => 'Walk'], 'words' => ['a' => '2']], ['en' => ['a' => 'walk'], 'words' => ['a' => '3']]]))->toBe(['a' => '2']);
});

it('has a second person for sheets, and signed words never change in the database', function (): void {
    ($this->post)('sheets', ['name' => 'By the doctor', 'lines' => [['kind' => 'call', 'words' => 'The fever comes back.']]], GOHOME_DOCTOR);
    $sheet = ($this->in)(fn () => HomeSheet::query()->sole()->id);
    ($this->post)("sheets/{$sheet}/sign", ['read' => true], GOHOME_DOCTOR)->assertSessionHas('message.kind', 'stopped');
    ($this->post)("sheets/{$sheet}/sign", ['read' => true], GOHOME_SECOND)->assertSessionHas('message.kind', 'done');
    ($this->post)('sheets', ['name' => 'Next', 'lines' => [['kind' => 'contact', 'words' => 'x', 'phone' => '1']]])->assertSessionHasErrors('lines.0.kind');
    ($this->ready)();
    expect(fn () => ($this->in)(fn () => DB::table('home_papers')->update(['lines' => 'x'])))->toThrow(QueryException::class)
        ->and(fn () => ($this->in)(fn () => DB::table('home_papers')->whereNotNull('signed_at')->update(['signed_at' => now()->addDay()])))->toThrow(QueryException::class)
        ->and(fn () => ($this->in)(fn () => DB::table('home_lines')->delete()))->toThrow(QueryException::class)
        // Nobody reads the words of a patient in the database.
        ->and(($this->in)(fn () => (string) DB::table('home_papers')->value('lines')))->not->toContain('air');
});

it('takes the medicines from the list for home, and never shows a list for the ward', function (): void {
    ($this->ready)();
    $list = fn (string $kind) => ($this->in)(function () use ($kind): void {
        MedicineList::query()->update(['off_at' => now()]);
        MedicineList::create(['stay_id' => $this->Nomvula, 'patient_id' => $this->fileNomvula, 'made_by' => StaffMember::query()->firstOrFail()->id, 'key' => ($this->key)(), 'kind' => $kind, 'lines' => [['state' => 'new', 'name' => 'Exampillin', 'how' => 'Once', 'for' => 'The lung']]]);
    });
    $list('here');
    expect(($this->rows)()[0]['medicines'])->toBeNull()->and(($this->file)()['state']['medicines'])->toBeFalse();
    $list('home');
    expect(($this->rows)()[0]['medicines']['lines'][0]['name'])->toBe('Exampillin')->and(($this->board)()['rows'][0]['medicines'])->toBeTrue();
    ($this->as)(GOHOME_NURSE)->get("/centre/going-home/{$this->Nomvula}/paper")->assertOk()->assertSee('Exampillin');
});

it('is not for somebody who has died, and the page goes', function (): void {
    ($this->ready)();
    ($this->in)(fn () => Stay::query()->whereKey($this->Nomvula)->update(['state' => 'gone', 'way' => 'died', 'ended_at' => now()]));
    expect(($this->rows)())->toBe([])->and(array_column(($this->board)()['rows'], 'id'))->not->toContain($this->Nomvula);
    ($this->as)(GOHOME_NURSE)->get("/centre/going-home/{$this->Nomvula}")->assertNotFound();
    ($this->post)($this->Nomvula, ['lines' => $this->lines])->assertSessionHas('message.kind', 'stopped');
});

it('counts who went home without a page, and gives the same page to the app and the download', function (): void {
    ($this->ready)();
    ($this->in)(fn () => Stay::query()->update(['state' => 'gone', 'way' => 'home', 'ended_at' => now()]));
    $b = ($this->board)();
    expect(array_sum($b['chart']['paper']))->toBe(1)->and(array_sum($b['chart']['without']))->toBe(1)->and(array_sum($b['chart']['back']))->toBe(0)
        ->and(array_column($b['rows'], 'id'))->toBe([$this->Sipho]);
    expect(app(MyGoingHome::class)->export(Account::forPhone(Phone::from(GOHOME_PATIENT)))[0]['page'][1])->toBe(['part' => 'Call an ambulance at once if', 'words' => 'You cannot get enough air.']);
});
