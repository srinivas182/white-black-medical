<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Connections\Catalogue;
use App\Connections\CentreConnection;
use App\Identity\Account;
use App\Identity\Phone;
use App\Imaging\ImageBook;
use App\Imaging\ImageFile;
use App\Imaging\ImageLine;
use App\Imaging\ImageOrder;
use App\Imaging\PictureReport;
use App\Messages\CentreMessage;
use App\NoteHelp\NoteHelp;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

const RD_OWNER = '0821502001';
const RD_DOCTOR = '0821502002';
const RD_READER = '0821502003';
const RD_SECOND = '0821502004';
const RD_MAKER = '0821502005';
const RD_NURSE = '0821502006';
const RD_OTHER = '0821502007';
const RD_DESK = '0821502008';
const RD_ME = '0821502009';

beforeEach(function (): void {
    Storage::fake('local');
    $this->travelTo(new DateTimeImmutable('2027-06-07 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', RD_OWNER, 'hospital');
    $this->turn = function (string $key, string $state = 'done'): void {
        Update::query()->updateOrCreate(['key' => $key], ['state' => $state, 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        app()->forgetScopedInstances();
    };
    array_map($this->turn, ['imaging', 'image-reports', 'follow-ups', 'ai-notes']);
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $this->ids = [];
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();
        $owner->update(['roles' => ['centre-owner']]);

        foreach ([[RD_DOCTOR, 'Dr Naledi Dube', 'doctor-and-solo-gp'], [RD_READER, 'Dr Lerato Moyo', 'radiologist'], [RD_SECOND, 'Dr Zola Nkosi', 'radiologist'], [RD_MAKER, 'Thandi Radebe', 'radiographer-or-sonographer'], [RD_NURSE, 'Zanele Moyo', 'nurse'], [RD_OTHER, 'Dr Anna Smit', 'doctor-and-solo-gp'], [RD_DESK, 'Peter Botha', 'receptionist']] as [$phone, $name, $role]) {
            $m = app(Team::class)->invite(Phone::from($phone), $name, [$role], $owner);
            $m->update(['status' => 'active']);
            $this->ids[$phone] = $m->id;
        }

        $make = fn (string $first, string $phone) => app(PatientBook::class)->register(new PatientDetails($first, 'Khumalo', '1980-04-15', 'female', 'none', null, $phone, 'cash', null, 'yes'), [], 41, $owner);
        $this->lerato = $make('Lerato', '+27721533199');
        $this->other = $make('Zinhle', '+27721533198');
        DB::table('image_machines')->insert(['id' => $this->room = (string) str()->uuid(), 'centre_id' => $this->centre->id, 'name' => 'Room 1', 'kind' => 'xray']);

        foreach (['knee' => 'xray', 'chest' => 'xray', 'belly' => 'sono'] as $name => $kind) {
            DB::table('image_exams')->insert(['id' => $this->{$name} = (string) str()->uuid(), 'centre_id' => $this->centre->id, 'name' => ucfirst($name), 'kind' => $kind, 'minutes' => 15, 'sided' => $name === 'knee', 'written_by' => $owner->id]);
        }
    });
    $this->as = fn (string $phone): object => at($this, $phone, $this->centre)->from('/centre/imaging/reading');
    $this->props = fn (string $path, string $phone): array => ($this->as)($phone)->get($path)->assertOk()->viewData('page')['props'];
    /** A picture that was made. */
    $this->picture = fn (array $more = []): ImageOrder => ($this->in)(fn (): ImageOrder => ImageOrder::create([
        'number' => (int) ImageOrder::query()->max('number') + 1, 'patient_id' => $this->lerato->id, 'exam_id' => $this->knee, 'kind' => 'xray', 'minutes' => 15, 'side' => 'left', 'ordered_by' => $this->ids[RD_DOCTOR], 'key' => (string) str()->uuid(), 'about' => ['exam' => 'Knee', 'reason' => 'Fell off a ladder', 'from' => '', 'fromNumber' => ''],
        'state' => 'done', 'machine_id' => $this->room, 'done_by' => $this->ids[RD_MAKER], 'done_at' => now(), 'exposures' => 2, 'repeats' => 0, 'dose' => ['dap' => 60], 'reading' => 'wait', ...$more,
    ]));
    $this->step = fn (ImageOrder $o, string $step, array $said = [], string $by = RD_READER): TestResponse => ($this->as)($by)->post("/centre/imaging/orders/{$o->id}/{$step}", $said);
    $this->sign = function (ImageOrder $o, array $more = [], string $by = RD_READER): TestResponse {
        ($this->step)($o, 'take', [], $by);

        return ($this->step)($o, 'report', ['seen' => 'The bones of the left knee stand as usual.', 'conclusion' => 'Nothing is broken.', 'urgent' => false, 'readOn' => 'station', 'registration' => 'mp 0123456', 'version' => 0, ...$more], $by);
    };
    $this->now = fn (ImageOrder $o): ImageOrder => ($this->in)(fn (): ImageOrder => ImageOrder::query()->findOrFail($o->id));
    $this->lines = fn (ImageOrder $o): string => ($this->in)(fn (): string => ImageLine::query()->where('order_id', $o->id)->orderBy('id')->get()->map(fn (ImageLine $l): string => $l->words)->implode(' | '));
    $this->sent = fn (string $template): int => ($this->in)(fn (): int => CentreMessage::query()->where('template', $template)->count());
    $this->holder = fn (ImageOrder $o): ?string => ($this->in)(fn (): ?string => StaffMember::query()->find(ImageOrder::query()->findOrFail($o->id)->holder_id)?->name);
});

it('shows what waits, urgent first, then who waits longest', function (): void {
    $late = ($this->picture)(['done_at' => now()->subHours(25)]);
    $new = ($this->picture)(['done_at' => now()->subMinutes(5)]);
    $urgent = ($this->picture)(['urgent' => true, 'done_at' => now()->subMinutes(70), 'exam_id' => $this->chest, 'side' => '']);
    ($this->picture)(['reading' => null, 'done_at' => now()->subDays(3)]);
    ($this->picture)(['reading' => null, 'done_at' => now()->subDays(40)]);
    $page = ($this->props)('/centre/imaging/reading', RD_READER)['page'];
    expect(array_column($page['rows'], 'id'))->toBe([$urgent->id, $late->id, $new->id])->and(array_column($page['rows'], 'late'))->toBe([true, true, false])
        ->and($page['numbers'])->toMatchArray(['waiting' => 3, 'urgent' => 1, 'late' => 2, 'middle' => null])->and($page['rows'][0]['older'])->toBe(3)->and($page['left'])->toBe(1);
    // What was made before the list was there comes on it with one tap, only the last days.
    ($this->as)(RD_READER)->post('/centre/imaging/reading/bring')->assertSessionHas('message.title', '1 put on the list');
    expect(($this->props)('/centre/imaging/reading', RD_READER)['page'])->toMatchArray(['left' => 0])->and(($this->props)('/centre', RD_READER)['imaging'])->toBe(4);
});

it('signs a report with name, number and time, and nobody can change it', function (): void {
    $o = ($this->picture)(['done_at' => now()->subHours(2)]);
    ($this->step)($o, 'report', ['seen' => 'x', 'conclusion' => '', 'version' => 0])->assertSessionHasErrors(['seen', 'conclusion', 'urgent', 'readOn', 'registration']);
    ($this->sign)($o)->assertRedirect('/centre/imaging/reading')->assertSessionHas('message.kind', 'done');
    $side = ($this->props)("/centre/imaging/orders/{$o->id}", RD_DOCTOR)['side'];
    expect($side['report'])->toMatchArray(['conclusion' => 'Nothing is broken.', 'version' => 1, 'by' => 'Dr Lerato Moyo', 'title' => 'Radiologist', 'registration' => 'MP 0123456', 'at' => '2027-06-07 10:00', 'readOn' => 'read at the screen of the archive or the machine', 'drafted' => false])
        ->and($side['seen'])->toBeNull()->and($side['letter'])->toBeNull();
    expect(($this->in)(fn (): string => (string) DB::table('image_reports')->value('body')))->not->toContain('broken');

    foreach (['update image_reports set version = 9', 'delete from image_reports', 'update image_hands set why = why', 'delete from image_letters'] as $sql) {
        expect(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::statement($sql))))->toThrow(QueryException::class);
    }

    // The register for the law gets its short word about what the picture showed.
    $file = ($this->as)(RD_MAKER)->get('/centre/imaging/register/table?month=2027-06')->assertOk();
    expect($file->getContent())->toContain('Nothing is broken.');
    expect(($this->props)('/centre/imaging/reading', RD_READER)['page']['numbers'])->toMatchArray(['waiting' => 0, 'middle' => 120]);
});

it('lets only the right people write a report', function (): void {
    $o = ($this->picture)();

    foreach ([RD_DOCTOR, RD_MAKER, RD_NURSE, RD_DESK, RD_OWNER] as $who) {
        ($this->step)($o, 'take', [], $who)->assertForbidden();
    }

    // A doctor who makes an ultrasound writes down what was seen in it, and only sees the own ones.
    $sono = ($this->picture)(['kind' => 'sono', 'exam_id' => $this->belly, 'side' => '', 'done_by' => $this->ids[RD_DOCTOR]]);
    expect(array_column(($this->props)('/centre/imaging/reading', RD_DOCTOR)['page']['rows'], 'id'))->toBe([$sono->id])->and(($this->props)('/centre/imaging/reading', RD_OTHER)['page']['rows'])->toBe([]);
    ($this->as)(RD_MAKER)->get('/centre/imaging/reading')->assertForbidden();
    ($this->sign)($sono, ['readOn' => 'live', 'seen' => 'Liver as usual.', 'conclusion' => 'As usual.', 'urgent' => true], RD_DOCTOR)->assertSessionHas('message.kind', 'done');
    // Asked and read by the same doctor: nobody has to be told.
    expect(($this->now)($sono))->call->toBe('done')->report_seen_by->toBe($this->ids[RD_DOCTOR])->and(($this->sent)('result_now'))->toBe(0);
    // Live is only for an ultrasound.
    ($this->sign)($o, ['readOn' => 'live'])->assertSessionHasErrors('readOn');
});

it('gives one picture to one reader, and keeps words that are not signed', function (): void {
    $o = ($this->picture)();
    ($this->step)($o, 'take')->assertRedirect("/centre/imaging/orders/{$o->id}/read");
    ($this->step)($o, 'keep', ['seen' => 'Half of it', 'conclusion' => null])->assertSessionHas('message.kind', 'done');
    expect(($this->props)("/centre/imaging/orders/{$o->id}/read", RD_READER)['desk']['draft'])->toMatchArray(['seen' => 'Half of it', 'conclusion' => '']);
    ($this->step)($o, 'take', [], RD_SECOND)->assertSessionHas('message.kind', 'stopped');
    ($this->as)(RD_SECOND)->get("/centre/imaging/orders/{$o->id}/read")->assertRedirect("/centre/imaging/orders/{$o->id}");
    expect(($this->props)('/centre/imaging/reading', RD_SECOND)['page']['rows'][0]['reader'])->toBe('Dr Lerato Moyo')
        ->and(json_encode(($this->props)("/centre/imaging/orders/{$o->id}", RD_DOCTOR)))->not->toContain('Half of it');
    // After a while somebody else can take it, and does not see the words of the first one.
    $this->travel(91)->minutes();
    ($this->step)($o, 'take', [], RD_SECOND)->assertRedirect("/centre/imaging/orders/{$o->id}/read");
    expect(($this->props)("/centre/imaging/orders/{$o->id}/read", RD_SECOND)['desk']['draft'])->toBeNull();
    ($this->step)($o, 'report', ['seen' => 'The left knee as usual.', 'conclusion' => 'Nothing broken.', 'urgent' => false, 'readOn' => 'film', 'registration' => 'MP 0123456', 'version' => 0])->assertSessionHas('message.kind', 'stopped');
    ($this->step)($o, 'leave', [], RD_SECOND)->assertSessionHas('message.kind', 'done');
    expect(($this->now)($o))->reader_id->toBeNull()->read_draft->toBeNull()->report_id->toBeNull();
});

it('looks twice at the wrong side and at an older picture that nobody compared', function (): void {
    $old = ($this->picture)(['done_at' => now()->subYear(), 'reading' => 'out']);
    $theirs = ($this->picture)(['patient_id' => $this->other->id, 'done_at' => now()->subYear()]);
    $o = ($this->picture)();
    ($this->sign)($o, ['seen' => 'The right knee is swollen.'])->assertSessionHas('message.kind', 'stopped')->assertSessionHas('doubts', ['The order says left, your words only say right.', 'There is an older picture of the same part: Knee, left, 7 Jun 2026. You have not compared it.']);
    expect(($this->now)($o)->report_id)->toBeNull();
    ($this->sign)($o, ['compared' => [$theirs->id]])->assertSessionHas('message.kind', 'stopped');
    ($this->sign)($o, ['compared' => [$old->id]])->assertSessionHas('message.kind', 'done');
    expect(($this->props)("/centre/imaging/orders/{$o->id}", RD_DOCTOR)['side']['report']['compared'][0]['words'])->toBe('Knee, left, 7 Jun 2026');
    $chest = ($this->picture)(['exam_id' => $this->chest, 'side' => '', 'about' => ['exam' => 'Chest', 'reason' => 'Cough', 'from' => '', 'fromNumber' => '']]);
    ($this->sign)($chest, ['seen' => 'A shadow on the left.', 'conclusion' => 'Shadow on the right.'])->assertSessionHas('doubts', ['Above you write left, in the conclusion right.']);
    ($this->sign)($chest, ['seen' => 'A shadow on the left.', 'conclusion' => 'Shadow on the right.', 'sure' => true])->assertSessionHas('message.kind', 'done');
});

it('gives a finding that cannot wait to one person by name, and goes on until somebody confirms it', function (): void {
    $o = ($this->picture)();
    ($this->sign)($o, ['urgent' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->holder)($o))->toBe('Dr Naledi Dube')->and(($this->sent)('result_now'))->toBe(1);
    $this->artisan('results:watch')->assertSuccessful();
    expect(($this->holder)($o))->toBe('Dr Naledi Dube');
    $this->travel(16)->minutes();
    $this->artisan('results:watch')->assertSuccessful();
    expect(($this->holder)($o))->toBe('Dr Anna Smit')->and(($this->sent)('result_now'))->toBe(2);
    // The radiologist sees that nobody has confirmed it.
    expect(($this->props)('/centre/imaging/reading', RD_READER)['page']['unheard'][0])->toMatchArray(['id' => $o->id, 'holder' => 'Dr Anna Smit', 'since' => 16]);
    // It stands on the list of both doctors, and in the menu of who has it now.
    $rows = ($this->props)('/centre/follow-ups', RD_OTHER)['page']['reports'];
    expect($rows[0])->toMatchArray(['id' => $o->id, 'call' => true, 'mine' => true])->and($rows[0]['hands'])->toHaveCount(2)->and(($this->props)('/centre', RD_OTHER)['follow'])->toBe(1);
    ($this->step)($o, 'seen', ['words' => '', 'version' => 1], RD_OTHER)->assertSessionHasErrors('words');
    ($this->step)($o, 'seen', ['words' => 'Comes in today', 'version' => 1], RD_READER)->assertForbidden();
    ($this->step)($o, 'seen', ['words' => 'Comes in today', 'version' => 1], RD_OTHER)->assertSessionHas('message.kind', 'done');
    $this->travel(16)->minutes();
    $this->artisan('results:watch')->assertSuccessful();
    expect(($this->sent)('result_now'))->toBe(2)->and(($this->now)($o)->call)->toBe('done')->and(($this->lines)($o))->toContain('Report read by the care team. Comes in today')->and(($this->props)('/centre/follow-ups', RD_DOCTOR)['page']['reports'])->toBe([]);
});

it('goes past the desk, and ends when the radiologist has called the doctor outside', function (): void {
    // The desk copied a letter: a receptionist cannot act on a finding.
    $o = ($this->picture)(['ordered_by' => $this->ids[RD_DESK], 'about' => ['exam' => 'Knee', 'reason' => 'Letter', 'from' => 'Dr Outside', 'fromNumber' => 'PR 123456']]);
    ($this->sign)($o, ['urgent' => true]);
    expect(($this->holder)($o))->toBe('Dr Anna Smit');
    ($this->step)($o, 'phoned', ['who' => 'Dr Outside', 'reached' => false, 'version' => 1])->assertSessionHas('message.kind', 'done');
    expect(($this->now)($o)->call)->toBe('open');
    ($this->step)($o, 'phoned', ['who' => 'Dr Outside', 'reached' => true, 'version' => 1], RD_DOCTOR)->assertForbidden();
    ($this->step)($o, 'phoned', ['who' => 'Dr Outside', 'reached' => true, 'version' => 1])->assertSessionHas('message.kind', 'done');
    expect(($this->now)($o)->call)->toBe('done')->and(($this->lines)($o))->toContain('Not reached: Dr Outside')->toContain('Told Dr Outside on the phone');
    // Every doctor still sees that nobody here has read it.
    expect(($this->props)('/centre/follow-ups', RD_DOCTOR)['page']['reports'])->toHaveCount(1);
});

it('corrects a report only as a new version, and tells the doctor', function (): void {
    $o = ($this->picture)();
    ($this->sign)($o);
    ($this->step)($o, 'seen', ['words' => '', 'version' => 1], RD_DOCTOR)->assertSessionHas('message.kind', 'done');
    ($this->step)($o, 'letter', ['head' => 'well', 'words' => 'Nothing is broken.', 'next' => 'none', 'lang' => 'en', 'version' => 1], RD_DOCTOR)->assertSessionHas('message.kind', 'done');
    ($this->step)($o, 'take', [], RD_SECOND);
    $story = ($this->props)("/centre/patients/{$this->lerato->id}/story", RD_DOCTOR);
    expect(json_encode($story))->toContain('The radiologist looks at it again. Do not decide on it');
    ($this->sign)($o, ['version' => 1, 'conclusion' => 'A small break.'], RD_SECOND)->assertSessionHasErrors('why');
    ($this->sign)($o, ['version' => 0, 'conclusion' => 'A small break.', 'why' => 'Looked again'], RD_SECOND)->assertSessionHas('message.kind', 'stopped');
    ($this->sign)($o, ['version' => 1, 'conclusion' => 'A small break.', 'why' => 'Looked again'], RD_SECOND)->assertSessionHas('message.kind', 'done');
    $side = ($this->props)("/centre/imaging/orders/{$o->id}", RD_DOCTOR)['side'];
    expect($side['report'])->toMatchArray(['version' => 2, 'conclusion' => 'A small break.', 'why' => 'Looked again', 'by' => 'Dr Zola Nkosi'])->and($side['report']['old'][0])->toMatchArray(['version' => 1, 'conclusion' => 'Nothing is broken.', 'by' => 'Dr Lerato Moyo'])
        // The doctor has to read it again, and the patient does not see the old words any more.
        ->and($side['seen'])->toBeNull()->and($side['letter'])->toBeNull()->and(($this->sent)('result_now'))->toBe(1);
    // Whoever still has the old page open confirms nothing.
    ($this->step)($o, 'seen', ['words' => '', 'version' => 1], RD_DOCTOR)->assertSessionHas('message.kind', 'stopped');
});

it('shows a patient only what a doctor has written, and the report only when the doctor wants it', function (): void {
    $person = Account::forPhone(Phone::from(RD_ME))->people()->create(['first_name' => 'Lerato', 'last_name' => 'Khumalo', 'birth_date' => '1980-04-15', 'relation' => 'self']);
    $link = ($this->in)(fn (): string => CareLink::create(['person_id' => $person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $this->lerato->id, 'checked_at' => now(), 'sees_all' => true])->id);
    $mine = fn (string $path = '/me/results'): TestResponse => at($this, RD_ME)->get($path);
    $o = ($this->picture)();
    ($this->sign)($o, ['urgent' => true]);
    expect($mine()->viewData('page')['props']['mine']['pictures'])->toBe([]);
    $mine("/me/pictures/{$link}/{$o->id}")->assertNotFound();
    $letter = ['head' => 'talk', 'words' => 'We look at your knee together.', 'next' => 'come', 'nextOn' => '2027-06-08', 'lang' => 'en', 'version' => 1, 'tell' => true];
    ($this->step)($o, 'letter', $letter, RD_READER)->assertForbidden();
    ($this->step)($o, 'letter', $letter, RD_DOCTOR)->assertSessionHas('message.kind', 'stopped');
    ($this->step)($o, 'seen', ['words' => 'Comes tomorrow', 'version' => 1], RD_DOCTOR);
    ($this->step)($o, 'letter', $letter, RD_DOCTOR)->assertSessionHasErrors('told');
    ($this->step)($o, 'letter', [...$letter, 'told' => true, 'head' => 'well'], RD_DOCTOR)->assertSessionHasErrors('head');
    ($this->step)($o, 'letter', [...$letter, 'told' => true, 'nextOn' => '2027-06-01'], RD_DOCTOR)->assertSessionHasErrors('nextOn');
    ($this->step)($o, 'letter', [...$letter, 'told' => true], RD_DOCTOR)->assertSessionHas('message.kind', 'done');
    expect(($this->sent)('result_here'))->toBe(1);
    $row = $mine()->viewData('page')['props']['mine']['pictures'][0];
    expect($row)->toMatchArray(['title' => 'Knee', 'side' => 'left', 'head' => 'talk', 'advice' => 'We look at your knee together.', 'fresh' => true, 'report' => null]);
    $mine("/me/pictures/{$link}/{$o->id}")->assertOk();
    expect($mine()->viewData('page')['props']['mine']['pictures'][0]['fresh'])->toBeFalse()->and(($this->props)("/centre/imaging/orders/{$o->id}", RD_DOCTOR)['side']['letter']['opened'])->toBe('2027-06-07 10:00');
    ($this->step)($o, 'letter', [...$letter, 'told' => true, 'whole' => true, 'tell' => false], RD_DOCTOR);
    expect($mine("/me/pictures/{$link}/{$o->id}")->viewData('page')['props']['page']['picture']['report']['conclusion'])->toBe('Nothing is broken.');
    // While the radiologist looks at it again, the patient sees only that.
    ($this->step)($o, 'take');
    expect($mine("/me/pictures/{$link}/{$o->id}")->viewData('page')['props']['page']['picture'])->toMatchArray(['again' => true, 'advice' => '', 'head' => null, 'report' => null]);
    ($this->step)($o, 'leave');
    ($this->step)($o, 'hide', [], RD_DOCTOR)->assertSessionHas('message.kind', 'done');
    $mine("/me/pictures/{$link}/{$o->id}")->assertNotFound();
});

it('writes a draft from spoken words, and the person who signs has looked at each line', function (): void {
    config(['platform.demo' => true]);
    $o = ($this->picture)();
    ($this->step)($o, 'take');
    $path = "/centre/imaging/orders/{$o->id}/note-help";
    $key = (string) str()->uuid();
    ($this->as)(RD_READER)->postJson($path, ['way' => 'typed', 'words' => 'x', 'key' => $key])->assertStatus(409);
    ($this->in)(fn () => CentreConnection::create(['kind' => 'notes', 'service' => 'test', 'keys' => ['word' => 'yes'], 'test_ok' => true, 'tested_at' => now()]));
    ($this->as)(RD_SECOND)->postJson($path, ['way' => 'typed', 'words' => 'x', 'key' => $key])->assertStatus(409);
    $help = ($this->as)(RD_READER)->postJson($path, ['way' => 'typed', 'words' => 'The left knee is swollen. There is no break. In conclusion, fluid in the joint.', 'key' => $key])->assertCreated()->json('help');
    $help = ($this->as)(RD_READER)->getJson("{$path}/{$help['id']}")->assertOk()->json('help');
    expect($help['state'])->toBe('ready')->and(array_column($help['draft']['lines'], 'part'))->toBe(['found', 'found', 'think']);
    ($this->as)(RD_SECOND)->getJson("{$path}/{$help['id']}")->assertStatus(409);
    ($this->as)(RD_READER)->postJson("{$path}/{$help['id']}/take", ['lines' => [0, 2]])->assertOk()->assertJsonPath('body.think', 'In conclusion, fluid in the joint.');
    ($this->step)($o, 'report', ['seen' => 'The left knee is swollen.', 'conclusion' => 'Fluid in the joint.', 'urgent' => false, 'readOn' => 'viewer', 'registration' => 'MP 0123456', 'version' => 0, 'help' => $help['id']])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): bool => PictureReport::query()->sole()->drafted))->toBeTrue()->and(($this->in)(fn (): NoteHelp => NoteHelp::query()->sole()))->state->toBe('used')->draft->toBeNull()->words->toBeNull()
        // A draft for a report is not counted with the notes.
        ->and(($this->props)('/centre/note-help', RD_DOCTOR)['numbers']['signed'])->toBe(0);
});

it('opens a licensed viewer without a name, only a test one, and never on the live system', function (): void {
    config(['platform.demo' => true]);
    $o = ($this->picture)();
    ($this->as)(RD_READER)->get("/centre/imaging/orders/{$o->id}/viewer")->assertSessionHas('message.kind', 'stopped');
    ($this->in)(fn () => CentreConnection::create(['kind' => 'viewer', 'service' => 'test', 'keys' => ['word' => 'yes'], 'test_ok' => true, 'tested_at' => now()]));
    $to = ($this->as)(RD_READER)->get("/centre/imaging/orders/{$o->id}/viewer")->assertRedirect()->headers->get('Location');
    expect($to)->toEndWith("/centre/imaging/orders/{$o->id}/practice")->not->toContain('Khumalo');
    ($this->as)(RD_READER)->get((string) $to)->assertOk();
    ($this->as)(RD_DOCTOR)->get("/centre/imaging/orders/{$o->id}/viewer")->assertForbidden();
    config(['platform.demo' => false]);
    app()->forgetInstance(Catalogue::class);
    app()->forgetScopedInstances();
    expect(fn () => app(Catalogue::class)->viewers('test'))->toThrow(Refusal::class)->and(array_column(app(Catalogue::class)->kinds(false), 'kind'))->not->toContain('viewer');
    ($this->as)(RD_READER)->get("/centre/imaging/orders/{$o->id}/practice")->assertNotFound();
});

it('takes a picture off the list when somebody outside reads it, and puts it back', function (): void {
    $o = ($this->picture)();
    ($this->step)($o, 'elsewhere', ['words' => 'Practice in the city'], RD_DOCTOR)->assertForbidden();
    ($this->step)($o, 'elsewhere', ['words' => 'Practice in the city'], RD_MAKER)->assertSessionHas('message.kind', 'done');
    expect(($this->props)('/centre/imaging/reading', RD_READER)['page']['rows'])->toBe([]);
    ($this->step)($o, 'take')->assertSessionHas('message.kind', 'stopped');
    ($this->step)($o, 'back')->assertSessionHas('message.kind', 'done');
    expect(($this->props)('/centre/imaging/reading', RD_READER)['page']['rows'])->toHaveCount(1);
});

it('works in the care app, also for what cannot wait', function (): void {
    $o = ($this->picture)();
    ($this->sign)($o, ['urgent' => true]);
    $made = Account::forPhone(Phone::from(RD_DOCTOR))->createToken('a phone');
    $made->accessToken->forceFill(['second_step_at' => now()])->save();
    $token = $made->plainTextToken;
    $api = function (string $way, string $path, array $said = []) use ($token): TestResponse {
        app()->forgetScopedInstances();
        app('auth')->forgetGuards();

        return $this->withToken($token)->json($way, "/api/v1/centres/{$this->centre->id}{$path}", $said);
    };
    $page = $api('GET', '/follow-ups')->assertOk()->json('page');
    expect($page['reports'][0])->toMatchArray(['id' => $o->id, 'conclusion' => 'Nothing is broken.', 'call' => true, 'mine' => true])->and($page['urgent'])->toBe([]);
    $api('POST', "/imaging/orders/{$o->id}/seen", ['words' => 'On the way', 'version' => 1])->assertOk()->assertJson(['seen' => true]);
    expect(($this->now)($o)->call)->toBe('done');
});

it('closes the list with the switch, but what cannot wait still finds a doctor', function (): void {
    $o = ($this->picture)();
    ($this->sign)($o, ['urgent' => true]);
    $second = ($this->picture)();
    ($this->turn)('image-reports', 'back');
    ($this->as)(RD_READER)->get('/centre/imaging/reading')->assertNotFound();
    ($this->step)($second, 'take')->assertNotFound();
    expect(($this->props)('/centre/imaging', RD_READER)['reading'])->toBeFalse()->and(($this->props)("/centre/imaging/orders/{$second->id}", RD_READER)['side'])->toMatchArray(['on' => false, 'report' => null]);
    $this->travel(16)->minutes();
    $this->artisan('results:watch')->assertSuccessful();
    expect(($this->holder)($o))->toBe('Dr Anna Smit');
    ($this->step)($o, 'seen', ['words' => 'Comes in', 'version' => 1], RD_OTHER)->assertSessionHas('message.kind', 'done');
});

it('makes a list to try, and asks the database not too often', function (): void {
    config(['platform.demo' => true]);
    $this->artisan('demo:centre', ['phone' => '0821502099', 'name' => 'Reading demo', '--reading' => '0821502098'])->assertSuccessful();
    $centre = Centre::query()->where('name', 'Reading demo')->sole();
    app()->forgetScopedInstances();
    DB::enableQueryLog();
    $page = at($this, '0821502098', $centre)->get('/centre/imaging/reading')->assertOk()->viewData('page')['props']['page'];
    expect(count(DB::getQueryLog()))->toBeLessThan(110)->and($page['rows'])->toHaveCount(3)->and($page['rows'][0]['urgent'])->toBeTrue()->and($page['unheard'])->toHaveCount(1)->and(array_sum($page['weeks']['reports']))->toBeGreaterThan(30);
});

it('does not lose the answer to a tap when a picture of the page loads in between', function (): void {
    $o = ($this->picture)();
    ($this->sign)($o);
    $file = ($this->in)(function () use ($o): string {
        app(ImageBook::class)->addFile($o, (string) file_get_contents(resource_path('demo/sunrise.png')), true, StaffMember::query()->findOrFail($this->ids[RD_MAKER]));

        return ImageFile::query()->sole()->id;
    });
    ($this->step)($o, 'seen', ['words' => '', 'version' => 1], RD_DOCTOR)->assertSessionHas('message.kind', 'done');
    // The next request comes from the picture, not from the page. What is stored has to stay as it was.
    $id = session()->getId();
    $stored = fn (): string => (string) session()->getHandler()->read($id);
    $before = $stored();
    expect($before)->not->toBe('');
    app()->forgetScopedInstances();
    $this->withCookie(config()->string('session.cookie'), $id)->get("/centre/imaging/orders/{$o->id}/files/{$file}")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect($stored())->toBe($before);
});
