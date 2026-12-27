<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Demo\DemoBench;
use App\Http\Middleware\KnowThePerson;
use App\Identity\Account;
use App\Identity\Phone;
use App\Lab\LabBench;
use App\Lab\LabSetup;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Plain\MyResults;
use App\Plain\PlainDesk;
use App\Plain\PlainTest;
use App\Plain\ResultLetter;
use App\Plain\ResultTalk;
use App\Privacy\MyData;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

const PW_OWNER = '0821533001';
const PW_DOCTOR = '0821533002';
const PW_TECH = '0821533003';
const PW_NURSE = '0821533004';
const PW_ME = '0721533008';
const PW_OTHER = '0721533009';

beforeEach(function (): void {
    Storage::fake('local');
    // A Monday.
    $this->travelTo(new DateTimeImmutable('2027-09-06 08:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', PW_OWNER, 'hospital');
    $this->turn = function (array $keys = ['laboratory', 'lab-results', 'plain-results']): void {
        Update::query()->delete();
        array_map(fn (string $k) => Update::query()->create(['key' => $k, 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]), $keys);
        app()->forgetScopedInstances();
    };
    ($this->turn)();
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $this->owner = StaffMember::query()->oldest()->firstOrFail();

        foreach ([[PW_DOCTOR, 'doctor-and-solo-gp'], [PW_TECH, 'lab-technologist'], [PW_NURSE, 'nurse']] as [$phone, $role]) {
            app(Team::class)->invite(Phone::from($phone), "P {$phone}", [$role], $this->owner);
        }

        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
        $this->lerato = app(PatientBook::class)->register(new PatientDetails('Lerato', 'Khumalo', '1980-04-15', 'female', 'none', null, '+27721533099', 'cash', null, 'yes'), [], 1, $this->owner);
        $za = Country::of('ZA');
        $setup = app(LabSetup::class);
        $lab = $setup->place(null, 'Ours', true, '', true, $this->owner);

        // Invented numbers, only for this test.
        foreach (['Potassium' => false, 'HIV test' => true] as $name => $careful) {
            $test = $setup->test(null, ['lab_id' => $lab->id, 'name' => $name, 'tube' => 'gold', 'keep' => 'room', 'hours' => null, 'prepare' => '', 'alone' => false, 'active' => true, 'careful' => $careful], $za, $this->owner);
            $setup->parts($test, [['name' => $name, 'unit' => 'mmol/l', 'kind' => 'number', 'least' => '', 'most' => '', 'ranges' => [['sex' => 'any', 'from' => 0, 'to' => null, 'low' => '3.5', 'high' => '5.1', 'callLow' => '2.5', 'callHigh' => '6.5']]]], null, null, $za, $this->owner);
        }
    });
    $this->person = Account::forPhone(Phone::from(PW_ME))->people()->create(['first_name' => 'Lerato', 'last_name' => 'Khumalo', 'birth_date' => '1980-04-15', 'relation' => 'self']);
    $this->link = ($this->in)(fn (): string => CareLink::create(['person_id' => $this->person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $this->lerato->id, 'checked_at' => now(), 'sees_all' => true])->id);
    $this->as = fn (string $phone): object => at($this, $phone, $this->centre);
    $this->props = fn (TestResponse $r): array => $r->assertOk()->viewData('page')['props'];
    /** Typed by one person and released by another. */
    $this->result = fn (string $value = '4.2', string $test = 'Potassium'): string => ($this->in)(function () use ($value, $test): string {
        $tech = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->roles === ['lab-technologist']);
        $t = LabTest::query()->where('name', $test)->sole();
        $work = app(DemoBench::class)->tube($this->lerato, $t, 30, false, $this->centre, $this->owner);
        app(LabBench::class)->type($work, [$t->parts[0]['key'] => $value], '', '', false, 0, $tech);
        app(LabBench::class)->release($work->refresh(), [], 1, $this->centre, $this->owner);

        return $work->id;
    });
    $this->show = fn (string $id, array $more = [], string $who = PW_DOCTOR): TestResponse => ($this->as)($who)->post("/centre/tests/letters/{$id}/show", ['seen' => ($this->in)(fn (): int => LabWork::query()->findOrFail($id)->version), 'head' => 'well', 'next' => 'none', 'lang' => 'en', 'advice' => 'All is well', 'tell' => true, ...$more]);
    $this->letter = fn (string $id): ?ResultLetter => ($this->in)(fn (): ?ResultLetter => ResultLetter::query()->where('work_id', $id)->whereNull('gone_at')->latest()->first());
    $this->mine = fn (string $id, string $who = PW_ME): array => ($this->props)(at($this, $who)->get("/me/results/{$this->link}/{$id}"))['page']['result'];
    $this->ask = fn (string $id, string $words = 'May I eat bananas?', ?string $key = null, string $who = PW_ME): TestResponse => at($this, $who)->post("/me/results/{$this->link}/{$id}/ask", ['words' => $words, 'key' => $key ?? (string) str()->uuid()]);
    $this->sent = fn (string $template): int => ($this->in)(fn (): int => CentreMessage::query()->where('template', $template)->count());
});

it('shows the patient a head, the words and the next step, and tells only that something is new', function (): void {
    $id = ($this->result)();
    expect(($this->props)(at($this, PW_ME)->get('/me/results'))['mine']['rows'])->toBe([])->and(($this->props)(at($this, PW_ME)->get('/me'))['results'])->toBeNull();
    at($this, PW_ME)->get("/me/results/{$this->link}/{$id}")->assertNotFound();
    ($this->show)($id, ['advice' => ''])->assertSessionHasErrors('advice');
    ($this->show)($id, ['head' => 'fine'])->assertSessionHasErrors('head');
    ($this->show)($id, ['next' => 'again'])->assertSessionHasErrors('next_on');
    ($this->show)($id, ['next' => 'again', 'next_on' => '2027-09-05'])->assertSessionHasErrors('next_on');
    expect(($this->letter)($id))->toBeNull();
    ($this->show)($id, ['next' => 'again', 'next_on' => '2027-12-06'])->assertSessionHas('message.kind', 'done');
    expect(($this->props)(at($this, PW_ME)->get('/me'))['results'])->toBe(1);
    $row = ($this->props)(at($this, PW_ME)->get('/me/results'))['mine']['rows'][0];
    expect($row)->toMatchArray(['head' => 'well', 'next' => 'again', 'nextOn' => '2027-12-06', 'fresh' => true, 'again' => false])->and(($this->letter)($id)->opened_at)->toBeNull();
    expect(($this->mine)($id))->toMatchArray(['advice' => 'All is well', 'mayAsk' => true, 'voice' => null])->and(($this->letter)($id)->opened_at)->not->toBeNull()->and(($this->props)(at($this, PW_ME)->get('/me'))['results'])->toBe(0);
    // Neither the words nor the address say what it is about.
    $said = ($this->in)(fn (): string => (string) json_encode(CentreMessage::query()->where('template', 'result_here')->sole()->values, JSON_UNESCAPED_SLASHES));
    expect(strtolower($said))->not->toContain('result')->not->toContain('potassium')->not->toContain('lerato');
});

it('does not say "as it should be" beside a value that is not', function (): void {
    $id = ($this->result)('5.6');
    ($this->show)($id)->assertSessionHasErrors('head');
    ($this->show)($id, ['head' => 'small'])->assertSessionHas('message.kind', 'done');
    // What cannot wait is told by a person first.
    $call = ($this->result)('7.1');
    ($this->show)($call, ['head' => 'talk'])->assertSessionHasErrors('told');
    ($this->show)($call, ['head' => 'talk', 'told' => true])->assertSessionHas('message.kind', 'done');
    $careful = ($this->result)('4.0', 'HIV test');
    ($this->show)($careful)->assertSessionHasErrors('told');
});

it('takes a question once, tells the doctor once, and brings the answer back', function (): void {
    $id = ($this->result)();
    ($this->show)($id);
    ($this->ask)($id, '')->assertSessionHasErrors('words');
    $key = (string) str()->uuid();
    ($this->ask)($id, 'May I eat bananas?', $key);
    ($this->ask)($id, 'May I eat bananas?', $key);
    ($this->ask)($id, 'And nuts?');
    expect(array_column(($this->mine)($id)['lines'], 'words'))->toBe(['May I eat bananas?', 'And nuts?'])->and(($this->sent)('result_asked'))->toBe(1);
    ($this->ask)($id, 'Three');
    ($this->ask)($id, 'Four')->assertSessionHas('message.kind', 'stopped');
    $page = ($this->props)(($this->as)(PW_DOCTOR)->get('/centre/tests/letters'))['page'];
    expect($page['numbers']['questions'])->toBe(1)->and($page['questions'][0])->toMatchArray(['patient' => 'Lerato Khumalo', 'words' => 'Three', 'mine' => true]);
    $this->travel(90)->minutes();
    ($this->as)(PW_DOCTOR)->post("/centre/tests/letters/{$id}/answer", ['words' => 'Yes, one a day.', 'way' => 'app', 'key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'done');
    expect(($this->letter)($id))->asked_at->toBeNull()->answered_at->not->toBeNull()
        ->and(($this->in)(fn (): ?int => ResultTalk::query()->where('side', 'centre')->sole()->waited))->toBe(90)->and(($this->sent)('result_here'))->toBe(2);
    expect(last(($this->mine)($id)['lines']))->toMatchArray(['words' => 'Yes, one a day.', 'mine' => false])->and(($this->letter)($id)->answered_at)->toBeNull();
    // Now there is room for a new question.
    ($this->ask)($id, 'Thank you, and milk?')->assertSessionHas('message.kind', 'done');
    // Nobody changes what was said.
    expect(fn () => ($this->in)(fn () => ResultTalk::query()->update(['way' => 'phone'])))->toThrow(QueryException::class);
});

it('puts an old question on the list of every doctor, and of nobody else', function (): void {
    $id = ($this->result)();
    ($this->show)($id);
    ($this->ask)($id);
    $badge = fn (string $who): ?int => ($this->props)(($this->as)($who)->get('/centre'))['lab'];
    [$doctor, $owner] = [$badge(PW_DOCTOR), $badge(PW_OWNER)];
    ($this->in)(fn () => StaffMember::query()->whereKey($this->owner->id)->sole()->update(['roles' => ['centre-owner', 'doctor-and-solo-gp']]));
    $before = $badge(PW_OWNER);
    $this->travel(25)->hours();
    expect($doctor)->toBe(1)->and($badge(PW_OWNER))->toBe($before + 1);
    ($this->as)(PW_NURSE)->get('/centre/tests/letters')->assertForbidden();
    ($this->as)(PW_NURSE)->post("/centre/tests/letters/{$id}/answer", ['words' => 'Hello', 'way' => 'app', 'key' => (string) str()->uuid()])->assertForbidden();
    ($this->show)($id, [], PW_TECH)->assertForbidden();
});

it('lists what a patient has not opened, sooner when something has to be done', function (): void {
    $fine = ($this->result)();
    $talk = ($this->result)('5.9');
    ($this->show)($fine);
    ($this->show)($talk, ['head' => 'talk', 'next' => 'call']);
    $list = fn (): array => array_column(($this->props)(($this->as)(PW_DOCTOR)->get('/centre/tests/letters'))['page']['unopened'], 'id');
    expect($list())->toBe([]);
    $this->travel(3)->days();
    expect($list())->toBe([$talk]);
    $this->travel(3)->days();
    expect($list())->toBe([$talk, $fine]);
    ($this->as)(PW_DOCTOR)->post("/centre/tests/letters/{$talk}/called", ['words' => ''])->assertSessionHasErrors('words');
    ($this->as)(PW_DOCTOR)->post("/centre/tests/letters/{$talk}/called", ['words' => 'Comes on Friday'])->assertSessionHas('message.kind', 'done');
    ($this->mine)($fine);
    expect($list())->toBe([]);
});

it('lists results that nobody has told the patient, and lets them go with a reason', function (): void {
    $usual = ($this->result)();
    $odd = ($this->result)('5.6');
    $seen = ($this->result)();
    ($this->show)($seen);
    $list = fn (): array => array_column(($this->props)(($this->as)(PW_DOCTOR)->get('/centre/tests/letters'))['page']['untold'], 'id');
    $this->travel(6)->days();
    expect($list())->toBe([]);
    $this->travel(2)->days();
    expect($list())->toBe([$odd, $usual]);
    ($this->as)(PW_DOCTOR)->post("/centre/tests/letters/{$odd}/told", ['words' => ''])->assertSessionHasErrors('words');
    ($this->as)(PW_DOCTOR)->post("/centre/tests/letters/{$odd}/told", ['words' => 'In the room today'])->assertSessionHas('message.kind', 'done');
    ($this->as)(PW_DOCTOR)->post("/centre/tests/letters/{$odd}/told", ['words' => 'Twice'])->assertSessionHas('message.kind', 'stopped');
    ($this->show)($usual);
    expect($list())->toBe([]);
});

it('keeps the voice of the doctor locked, and plays it only to this patient', function (): void {
    $id = ($this->result)();
    $file = fn (string $bytes): UploadedFile => UploadedFile::fake()->createWithContent('voice.webm', $bytes);
    ($this->show)($id, ['voice' => $file('<html>not a sound</html>'), 'seconds' => 4])->assertSessionHasErrors('voice');
    expect(($this->letter)($id))->toBeNull();
    $sound = "\x1A\x45\xDF\xA3".str_repeat('sound', 50);
    ($this->show)($id, ['voice' => $file($sound), 'seconds' => 4, 'lang' => 'zu'])->assertSessionHas('message.kind', 'done');
    expect(($this->mine)($id))->toMatchArray(['voice' => 4, 'lang' => 'zu']);
    $path = ($this->letter)($id)->voicePath();
    expect(Storage::disk('local')->get($path))->not->toContain('sound');
    $r = at($this, PW_ME)->get("/me/results/{$this->link}/{$id}/voice")->assertOk()->assertHeader('Content-Type', 'audio/webm');
    expect($r->getContent())->toBe($sound)->and((string) $r->headers->get('Cache-Control'))->toContain('no-store');
    ($this->as)(PW_DOCTOR)->get("/centre/tests/letters/{$id}/voice")->assertOk();
    Account::forPhone(Phone::from(PW_OTHER))->people()->create(['first_name' => 'Sipho', 'last_name' => 'X', 'birth_date' => '1980-04-15', 'relation' => 'self']);
    at($this, PW_OTHER)->get("/me/results/{$this->link}/{$id}/voice")->assertNotFound();
    at($this, PW_OTHER)->get("/me/results/{$this->link}/{$id}")->assertNotFound();
    ($this->ask)($id, 'Hello', null, PW_OTHER)->assertNotFound();
    ($this->as)(PW_DOCTOR)->post("/centre/tests/letters/{$id}/hide")->assertSessionHas('message.kind', 'done');
    at($this, PW_ME)->get("/me/results/{$this->link}/{$id}/voice")->assertNotFound();
});

it('takes everything away while a result is corrected, and carries a question along', function (): void {
    $id = ($this->result)();
    ($this->show)($id);
    ($this->ask)($id);
    ($this->in)(function () use ($id): void {
        $tech = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->roles === ['lab-technologist']);
        $work = LabWork::query()->findOrFail($id);
        app(LabBench::class)->type($work, [LabTest::query()->where('name', 'Potassium')->sole()->parts[0]['key'] => '4.9'], '', 'Wrong line', false, 1, $tech);
    });
    expect(($this->mine)($id))->toMatchArray(['again' => true, 'values' => [], 'advice' => '', 'head' => null, 'mayAsk' => false]);
    ($this->ask)($id)->assertSessionHas('message.kind', 'stopped');
    ($this->as)(PW_DOCTOR)->post("/centre/tests/letters/{$id}/answer", ['words' => 'Wait', 'way' => 'app', 'key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'stopped');
    ($this->in)(fn () => app(LabBench::class)->release(LabWork::query()->findOrFail($id), [], 2, $this->centre, $this->owner));
    ($this->show)($id, ['advice' => 'Corrected, still fine'])->assertSessionHas('message.kind', 'done');
    expect(($this->letter)($id))->asked_at->not->toBeNull()->opened_at->toBeNull()->and(($this->in)(fn (): int => ResultLetter::query()->whereNotNull('asked_at')->count()))->toBe(1)
        ->and(($this->mine)($id)['values'][0]['value'])->toBe('4.9');
});

it('shows words about a test only after a doctor has read exactly these words', function (): void {
    $id = ($this->result)();
    ($this->show)($id);
    $test = ($this->in)(fn (): LabTest => LabTest::query()->where('name', 'Potassium')->sole());
    $key = $test->parts[0]['key'];
    $write = fn (string $words, string $who): TestResponse => ($this->as)($who)->post("/centre/tests/letters/words/{$test->id}", ['about' => $words, 'values' => [$key => 'A salt in the blood', 'unknown' => 'x']]);
    $write('It looks at a salt.', PW_NURSE)->assertForbidden();
    $write('It looks at a salt.', PW_TECH)->assertSessionHas('message.kind', 'done');
    expect(($this->mine)($id)['about'])->toBe('');
    $mark = ($this->props)(($this->as)(PW_DOCTOR)->get('/centre/tests/letters/words'))['page']['tests'];
    $mark = collect($mark)->firstWhere('id', $test->id)['mark'];
    ($this->as)(PW_TECH)->post("/centre/tests/letters/words/{$test->id}/check", ['mark' => $mark])->assertForbidden();
    $write('It looks at two salts.', PW_TECH);
    ($this->as)(PW_DOCTOR)->post("/centre/tests/letters/words/{$test->id}/check", ['mark' => $mark])->assertSessionHas('message.kind', 'stopped');
    $mark = ($this->in)(fn (): string => PlainDesk::mark(PlainTest::query()->sole()));
    ($this->as)(PW_DOCTOR)->post("/centre/tests/letters/words/{$test->id}/check", ['mark' => $mark])->assertSessionHas('message.kind', 'done');
    expect(($this->mine)($id))->about->toBe('It looks at two salts.')->and(($this->mine)($id)['values'][0]['about'])->toBe('A salt in the blood')->and(($this->in)(fn (): array => PlainTest::query()->sole()->parts))->toHaveKeys([$key])->not->toHaveKey('unknown');
});

it('opens the microphone only for the page of a doctor, and never the camera', function (): void {
    $id = ($this->result)();
    ($this->as)(PW_DOCTOR)->get("/centre/tests/results/{$id}")->assertRedirect("/centre/tests/results/{$id}?listen=1");
    expect(($this->as)(PW_DOCTOR)->get("/centre/tests/results/{$id}?listen=1")->assertOk()->headers->get('Permissions-Policy'))->toContain('microphone=(self)')->toContain('camera=()')
        ->and(at($this, PW_ME)->get('/me/results')->headers->get('Permissions-Policy'))->toContain('microphone=()');
});

it('draws only results that this patient was shown before', function (): void {
    foreach (['3.9', '4.4', '<3.6'] as $i => $value) {
        $this->travel(1)->days();
        $id = ($this->result)($value);
        $i === 1 || ($this->show)($id)->assertSessionHasNoErrors();
        $ids[] = $id;
    }

    $this->travel(1)->days();
    ($this->show)($last = ($this->result)('4.6'));
    // The second one was never shown, and "less than" is no point.
    expect(array_column(($this->mine)($last)['values'][0]['past'], 'value'))->toEqual([3.9, 4.6]);
    // The next step of an old one is settled by the new one.
    expect(($this->mine)($last)['next'])->toBe('none')->and(($this->mine)($ids[0])['next'])->toBeNull();
});

it('gives a parent nothing of a child from 12 years on', function (): void {
    $id = ($this->result)();
    ($this->show)($id);
    $this->person->update(['relation' => 'child', 'birth_date' => '2015-01-01']);
    at($this, PW_ME)->get("/me/results/{$this->link}/{$id}")->assertNotFound();
    expect(($this->props)(at($this, PW_ME)->get('/me/results'))['mine']['rows'])->toBe([]);
    $side = ($this->props)(($this->as)(PW_DOCTOR)->get("/centre/tests/results/{$id}?listen=1"))['plain'];
    expect($side['sees'])->toBeFalse();
});

it('is in the download of all data without counting as opened', function (): void {
    $id = ($this->result)();
    ($this->show)($id);
    $data = app(MyData::class);
    $export = app(MyResults::class)->export(Account::forPhone(Phone::from(PW_ME)));
    expect($export[0])->toMatchArray(['test' => 'Potassium', 'advice' => 'All is well'])->and(($this->letter)($id)->opened_at)->toBeNull()->and($data)->toBeInstanceOf(MyData::class);
});

it('works in the app as on the website', function (): void {
    $id = ($this->result)();
    ($this->show)($id);
    $api = fn (string $way, string $path, array $data = []): TestResponse => $this->withoutMiddleware(KnowThePerson::class)->actingAs(Account::forPhone(Phone::from(PW_ME)), 'sanctum')->json($way, "/api/v1/me/results{$path}", $data);
    $api('GET', '')->assertOk()->assertJsonPath('mine.rows.0.head', 'well');
    $api('GET', "/{$this->link}/{$id}")->assertOk()->assertJsonPath('page.result.advice', 'All is well')->assertHeader('Cache-Control', 'no-store, private');
    $api('POST', "/{$this->link}/{$id}/clear")->assertOk()->assertJsonPath('page.result.clear', true);
    $api('POST', "/{$this->link}/{$id}/ask", ['words' => 'And tea?', 'key' => (string) str()->uuid()])->assertOk()->assertJsonPath('page.result.lines.0.words', 'And tea?')->assertJsonPath('page.result.clear', false);
});

it('goes back to the old way when the switch is off', function (): void {
    $id = ($this->result)();
    ($this->show)($id, ['advice' => 'Kept words']);
    $old = fn (): array => ($this->props)(at($this, PW_ME)->get('/me/treatment'))['mine']['results'][0];
    expect($old()['plain'])->toBeTrue();
    ($this->turn)(['laboratory', 'lab-results']);
    ($this->as)(PW_DOCTOR)->get('/centre/tests/letters')->assertNotFound();
    ($this->show)($id)->assertNotFound();
    at($this, PW_ME)->get("/me/results/{$this->link}/{$id}")->assertNotFound();
    expect($old())->toMatchArray(['plain' => false, 'advice' => 'Kept words'])->and(($this->props)(at($this, PW_ME)->get('/me/results'))['mine']['rows'])->toBe([])->and(($this->props)(($this->as)(PW_DOCTOR)->get("/centre/tests/results/{$id}"))['plain'])->toBeNull();
    ($this->as)(PW_DOCTOR)->post("/centre/tests/results/{$id}/hide")->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): int => Patient::query()->count()))->toBe(1);
});
