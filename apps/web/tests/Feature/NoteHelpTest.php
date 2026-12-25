<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Connections\Catalogue;
use App\Connections\CentreConnection;
use App\Connections\DraftedNote;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\NoteHelp\DraftCheck;
use App\NoteHelp\HelpRules;
use App\NoteHelp\MakeDraft;
use App\NoteHelp\NoteHelp;
use App\NoteHelp\Unnamed;
use App\NoteHelp\WordChange;
use App\Notes\NoteRules;
use App\Patients\Patient;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

const SPEAKER = '0826262626';
const ASSOCIATE = '0827272727';
const SECOND_DOCTOR = '0828282828';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-02-10 10:00', new DateTimeZone('Africa/Johannesburg')));
    Storage::fake('local');
    $this->artisan('demo:centre', ['phone' => SPEAKER, 'name' => 'Sun Practice']);
    $this->centre = Centre::query()->sole();
    $this->inside = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    foreach (['ai-notes', 'note-tools'] as $key) {
        Update::query()->create(['key' => $key, 'state' => 'running', 'percent' => 0, 'first' => [$this->centre->id], 'started_at' => now(), 'step_at' => now()]);
    }
    ($this->inside)(fn () => CentreConnection::create(['kind' => 'notes', 'service' => 'test', 'keys' => ['word' => 'yes'], 'test_ok' => true, 'tested_at' => now()]));
    $this->sipho = ($this->inside)(fn (): string => Patient::query()->where('file_number', 1)->sole()->id);
    $this->as = fn (string $phone = SPEAKER) => at($this, $phone, $this->centre);
    ($this->as)()->withSession(['centre_is_new' => true])->get('/centre')->assertOk();
    $this->story = fn (string $phone = SPEAKER): array => ($this->as)($phone)->get("/centre/patients/{$this->sipho}/story")->assertOk()->viewData('page')['props'];
    $this->base = "/centre/patients/{$this->sipho}/note-help";
    $this->ask = fn (array $change = [], string $phone = SPEAKER) => ($this->as)($phone)->postJson($this->base, ['way' => 'typed', 'yes' => 'patient', 'key' => (string) str()->uuid(), 'words' => 'Cough for five days. Throat is red. Give Demozol syrup at night. Drink a lot.', ...$change]);
    // The draft comes after the answer, so the page asks again.
    $this->ready = function (array $change = []): array {
        $id = ($this->ask)($change)->assertCreated()->json('help.id');

        return ($this->as)()->getJson("{$this->base}/{$id}")->json('help');
    };
    $this->sound = function (?string $content = null): UploadedFile {
        $path = (string) tempnam(sys_get_temp_dir(), 'sound');
        file_put_contents($path, $content ?? "\x1A\x45\xDF\xA3\x01\x00\x00\x00\x00\x00\x00\x1F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm secret voice");

        // Not the fake of Laravel: that one believes the name of the file.
        return new UploadedFile($path, 'visit.webm', null, null, true);
    };
    $this->speak = fn (array $change = []) => ($this->as)()->post($this->base, ['way' => 'listen', 'yes' => 'patient', 'key' => (string) str()->uuid(), 'seconds' => 95, 'sound' => ($this->sound)(), ...$change], ['Accept' => 'application/json']);
    $this->sign = fn (array $body, array $more = [], string $phone = SPEAKER) => ($this->as)($phone)->from('/centre')->post("/centre/patients/{$this->sipho}/notes", ['body' => $body, ...$more]);
    $this->join = function (string $phone, string $role, string $name): string {
        ($this->as)()->post('/centre/team', ['name' => $name, 'phone' => $phone, 'roles' => [$role]])->assertSessionHas('message.kind', 'done');
        ($this->as)($phone)->withSession(['centre_is_new' => true])->get('/centre')->assertOk();

        return ($this->inside)(fn (): string => StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->name === $name)->id);
    };
});

describe('the draft', function (): void {
    it('turns short words into parts, and only ticked lines go into the note', function (): void {
        $help = ($this->ready)();
        expect($help['state'])->toBe('ready')->and(array_column($help['draft']['lines'], 'part'))->toBe(['reason', 'found', 'plan', 'advice']);
        $body = ($this->as)()->postJson("{$this->base}/{$help['id']}/take", ['lines' => [0, 2]])->assertOk()->json('body');
        expect($body)->toBe(['reason' => 'Cough for five days.', 'plan' => 'Give Demozol syrup at night.']);
        ($this->as)()->postJson("{$this->base}/{$help['id']}/take", ['lines' => []])->assertStatus(409);
        // Nothing is signed by itself.
        expect(array_filter(($this->story)()['entries'], fn (array $e): bool => $e['kind'] === 'note'))->toBe([]);
    });

    it('needs the yes of the patient, and writes down who said it', function (): void {
        ($this->ask)(['yes' => ''])->assertJsonValidationErrors('yes');
        ($this->ask)(['yes' => 'carer'])->assertCreated();
        $log = ($this->inside)(fn (): array => Activity::query()->where('action', 'note.help')->sole()->details);
        expect($log['yes'])->toBe('the carer')->and(json_encode($log))->not->toContain('Cough');
    });

    it('keeps no sound, and no words after signing', function (): void {
        Queue::fake([MakeDraft::class]);
        $id = ($this->speak)()->assertCreated()->assertJsonPath('help.state', 'waits')->json('help.id');
        $file = Storage::disk('local')->allFiles('sounds');
        expect($file)->toHaveCount(1)->and((string) Storage::disk('local')->get($file[0]))->not->toContain('secret voice');
        app()->call([new MakeDraft($this->centre->id, $id), 'handle']);
        expect(Storage::disk('local')->allFiles('sounds'))->toBe([]);
        $help = ($this->as)()->getJson("{$this->base}/{$id}")->assertJsonPath('help.state', 'ready')->json('help');
        $body = ($this->as)()->postJson("{$this->base}/{$id}/take", ['lines' => [0, 5]])->json('body');
        ($this->sign)([...$body, 'think' => 'Common cold, no sign of anything worse'], ['help' => $id])->assertSessionHas('message.title', 'Signed');
        $row = ($this->inside)(fn () => DB::table('note_helps')->sole());
        expect($row->state)->toBe('used')->and($row->draft)->toBeNull()->and($row->taken)->toBeNull()->and($row->words)->toBeNull()->and($row->seconds)->toBe(95)->and($row->changed)->toBeGreaterThan(20)->and($help['practice'])->toBeTrue();
        $note = array_values(array_filter(($this->story)()['entries'], fn (array $e): bool => $e['kind'] === 'note'))[0];
        expect($note['helped'])->toBeTrue()->and(($this->story)()['help']['mine'])->toBeNull();
    });

    it('takes the sound away also when the service fails, and typing always works', function (): void {
        ($this->inside)(fn () => CentreConnection::query()->where('kind', 'notes')->sole()->update(['keys' => ['word' => 'wrong']]));
        $id = ($this->speak)()->assertCreated()->json('help.id');
        ($this->as)()->getJson("{$this->base}/{$id}")->assertJsonPath('help.state', 'failed')->assertJsonPath('help.problem', 'The service does not accept the keys. Check them.');
        expect(Storage::disk('local')->allFiles('sounds'))->toBe([]);
        ($this->sign)(['reason' => 'Cough'])->assertSessionHas('message.title', 'Signed');
    });

    it('shows no mark when no line of the draft was used', function (): void {
        $id = ($this->ask)()->json('help.id');
        ($this->sign)(['reason' => 'Own words'], ['help' => $id])->assertSessionHas('message.title', 'Signed');
        $row = ($this->inside)(fn () => DB::table('note_helps')->sole());
        expect($row->changed)->toBeNull()->and($row->draft)->toBeNull();
        expect(array_values(array_filter(($this->story)()['entries'], fn (array $e): bool => $e['kind'] === 'note'))[0]['helped'])->toBeFalse();
    });

    it('throws away on request and after a day', function (): void {
        $id = ($this->ask)()->json('help.id');
        ($this->as)()->deleteJson("{$this->base}/{$id}")->assertOk();
        expect(($this->inside)(fn () => DB::table('note_helps')->sole()->draft))->toBeNull();
        ($this->ask)();
        $this->travel(25)->hours();
        $this->artisan('notes:clean')->assertSuccessful();
        expect(($this->inside)(fn (): int => DB::table('note_helps')->whereNotNull('draft')->count()))->toBe(0);
    });

    it('cleans up after a worker that died', function (): void {
        Queue::fake([MakeDraft::class]);
        ($this->speak)();
        $this->travel(61)->minutes();
        $this->artisan('notes:clean');
        expect(Storage::disk('local')->allFiles('sounds'))->toBe([])->and(($this->inside)(fn (): string => NoteHelp::query()->sole()->state))->toBe('failed');
    });

    it('belongs to the person who asked', function (): void {
        $id = ($this->ask)()->json('help.id');
        ($this->join)(SECOND_DOCTOR, 'doctor-and-solo-gp', 'Dr Second');
        ($this->as)(SECOND_DOCTOR)->getJson("{$this->base}/{$id}")->assertNotFound();
        ($this->as)(SECOND_DOCTOR)->postJson("{$this->base}/{$id}/take", ['lines' => [0]])->assertNotFound();
        $desk = ($this->inside)(fn (): string => StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => in_array('receptionist', $m->roles, true))->phone);
        ($this->as)($desk)->withSession(['centre_is_new' => true])->get('/centre');
        ($this->ask)([], $desk)->assertForbidden();
    });

    it('takes a second tap once, and only a file with sound', function (): void {
        $key = (string) str()->uuid();
        expect(($this->ask)(['key' => $key])->json('help.id'))->toBe(($this->ask)(['key' => $key])->json('help.id'));
        ($this->speak)(['sound' => ($this->sound)('<?php echo 1;')])->assertUnprocessable();
        ($this->speak)(['sound' => null])->assertUnprocessable();
    });

    it('is not there when the update is off or no service has passed its test', function (): void {
        ($this->inside)(fn () => CentreConnection::query()->where('kind', 'notes')->update(['test_ok' => false]));
        expect(($this->story)()['help'])->toBeNull();
        ($this->ask)()->assertStatus(409);
        ($this->inside)(fn () => CentreConnection::query()->where('kind', 'notes')->update(['test_ok' => true]));
        Update::query()->where('key', 'ai-notes')->update(['state' => 'back']);
        expect(($this->story)()['help'])->toBeNull();
        ($this->ask)()->assertNotFound();
        ($this->as)()->get('/centre/note-help')->assertNotFound();
        ($this->sign)(['reason' => 'Cough'])->assertSessionHas('message.title', 'Signed');
    });

    it('has no real service to connect: the owner decides first', function (): void {
        $catalogue = new Catalogue(base_path('../../packages/domain/connections.json'), false);
        expect(array_column($catalogue->kinds(false), 'kind'))->not->toContain('notes');
    });

    it('waits for the written decisions', function (): void {
        Update::query()->delete();
        hqMember('hq-super-admin', '0820000008');
        $start = fn (bool $law) => at($this, '0820000008')->post('/hq/updates/ai-notes/start', ['centres' => [$this->centre->id], 'law' => $law]);
        $start(false)->assertSessionHas('message.kind', 'stopped');
        $start(true)->assertSessionHas('message.kind', 'done');
    });

    it('counts how much people change, without names', function (): void {
        foreach ([['Cough for five days.', 0], ['Something quite different was written here.', 100]] as [$words]) {
            $id = ($this->ask)()->json('help.id');
            ($this->as)()->postJson("{$this->base}/{$id}/take", ['lines' => [0]]);
            ($this->sign)(['reason' => $words], ['help' => $id]);
        }
        $page = ($this->as)()->get('/centre/note-help')->assertOk()->viewData('page')['props'];
        expect($page['numbers'])->toMatchArray(['signed' => 2, 'light' => 5.0, 'enough' => false, 'goal' => 8])->and(array_sum($page['weeks']['light']))->toBe(1)->and(json_encode($page))->not->toContain('Sipho');
    });
});

describe('the look at a draft', function (): void {
    beforeEach(function (): void {
        $this->look = fn (array $said, array $lines): array => (new DraftCheck(app(NoteRules::class)))->look(new DraftedNote(array_map(fn (array $s): array => ['who' => $s[0], 'text' => $s[1]], $said), array_map(fn (array $l): array => ['part' => $l[0], 'text' => $l[1], 'from' => $l[2]], $lines)));
    });

    it('finds what the computer made up, turned round or left out', function (): void {
        $id = ($this->speak)()->json('help.id');
        $draft = ($this->as)()->getJson("{$this->base}/{$id}")->json('help.draft');
        $flags = array_column($draft['lines'], 'flags', 'text');
        expect($flags['Has a fever.'])->toBe(['not'])->and($flags['Temperature 38.2.'])->toBe(['new'])->and($flags['Demozol syrup, 5 ml at night.'])->toBe(['changed'])->and($flags['Cough for 5 days'])->toBe([])->and($flags['Common cold.'])->toBe([]);
        // What a neighbour thinks is no opinion of the doctor. An allergy that is missing is said loudly.
        expect(array_keys($flags))->not->toContain('Flu.')->and($draft['left'])->toBe([['at' => 4, 'why' => 'important'], ['at' => 6, 'why' => 'opinion']]);
    });

    it('checks each number', function (string $said, string $line, array $flags): void {
        expect(($this->look)([['care', $said]], [['plan', $line, [0]]])['lines'][0]['flags'])->toBe($flags);
    })->with([
        ['Take 5 ml', 'Take 5 ml', []], ['Take 5 ml', 'Take 50 ml', ['number']], ['Take two tablets', '2 tablets', []], ['Half: 2,5 mg', '2.5 mg', []], ['Take it', 'Take 1', ['number']], ['No fever', 'Fever', ['not']], ['She has not eaten', 'Has not eaten', []],
    ]);

    it('takes nothing for granted from a service', function (): void {
        $got = ($this->look)([['care', 'Hello']], [['diagnosis', 'x', [0]], ['plan', ' ', [0]], ['plan', 'Rest', [7]], ['think', 'Flu', []]]);
        expect($got['lines'])->toHaveCount(1)->and($got['lines'][0])->toMatchArray(['text' => 'Rest', 'from' => [], 'flags' => ['new']]);
    });
});

it('measures change in words', function (string $a, string $b, int $percent): void {
    expect(WordChange::percent($a, $b))->toBe($percent);
})->with([['Cough for 5 days', 'cough, for 5 days.', 0], ['one two three four', 'one two three five', 25], ['', '', 0], ['', 'x', 100], ['a b', 'c d', 100], ['a b', 'a b c d', 50]]);

it('takes out names and numbers before words leave', function (): void {
    $text = ($this->inside)(fn (): string => Unnamed::text('Sipho Khumalo, ID 750330 5000 081, phone 072 555 0100, has a cough. SIPHO is tired since 10 days.', Patient::query()->findOrFail($this->sipho)));
    expect($text)->toBe('the patient, ID (number), phone (number), has a cough. the patient is tired since 10 days.');
});

it('has templates without any finding in them', function (): void {
    $parts = array_keys(app(NoteRules::class)->titles);
    foreach (app(HelpRules::class)->templates as $t) {
        expect(array_diff(array_keys($t['prompts']), $parts))->toBe([])->and($t['for'])->not->toBeEmpty()->and(json_encode($t['prompts']))->not->toMatch('/normal|clear|no pain/i');
    }
    expect(array_column(($this->story)()['templates'], 'key'))->toContain('general', 'child')->not->toContain('teeth');
});

describe('the second signature', function (): void {
    beforeEach(function (): void {
        $this->associate = ($this->join)(ASSOCIATE, 'clinical-associate', 'Lebo Nkosi');
        $this->doctor = ($this->inside)(fn (): string => StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner())->id);
        $this->waits = fn (string $phone): array => ($this->as)($phone)->get('/centre')->viewData('page')['props']['checks'];
        $this->ofAssociate = fn (array $more = []) => ($this->sign)(['reason' => 'Fever', 'plan' => 'Blood test'], ['doctor' => $this->doctor, 'question' => 'Is the test right?', ...$more], ASSOCIATE);
        $this->note = fn (): array => array_values(array_filter(($this->story)()['entries'], fn (array $e): bool => $e['kind'] === 'note'))[0];
        $this->answer = fn (array $data, string $phone = SPEAKER) => ($this->as)($phone)->from('/centre')->post("/centre/patients/{$this->sipho}/notes/{$this->current}/check", $data);
    });

    it('is asked for, given, and stands next to the note', function (): void {
        ($this->sign)(['reason' => 'Fever'], [], ASSOCIATE)->assertSessionHasErrors('doctor');
        ($this->ofAssociate)(['closed' => true])->assertSessionHasErrors('closed');
        ($this->ofAssociate)(['doctor' => $this->associate])->assertSessionHas('message.kind', 'stopped');
        ($this->ofAssociate)()->assertSessionHas('message.title', 'Signed');
        expect(($this->waits)(SPEAKER))->toHaveCount(1)->and(($this->waits)(SPEAKER)[0])->toMatchArray(['kind' => 'sign', 'who' => 'Lebo Nkosi', 'words' => 'Is the test right?', 'mine' => true])->and(($this->waits)(ASSOCIATE))->toBe([]);
        $this->current = ($this->note)()['id'];
        expect(($this->note)()['note']['check'])->toMatchArray(['state' => 'waits', 'mayAnswer' => true]);
        ($this->answer)(['agree' => true], ASSOCIATE)->assertSessionHas('message.kind', 'stopped');
        ($this->answer)(['agree' => true, 'words' => 'Yes'])->assertSessionHas('message.title', 'Signed by you too');
        ($this->answer)(['agree' => true])->assertSessionHas('message.kind', 'stopped');
        expect(($this->note)()['note']['check'])->toMatchArray(['state' => 'agreed', 'doctor' => 'Dr Naledi Mokoena', 'answer' => 'Yes'])->and(($this->waits)(SPEAKER))->toBe([]);
        expect(json_encode(($this->inside)(fn (): array => Activity::query()->where('action', 'like', 'note.%')->get()->map(fn (Activity $a): array => $a->details)->all())))->not->toContain('test right');
    });

    it('goes back for a change, and the new version waits again', function (): void {
        ($this->ofAssociate)();
        $this->current = $old = ($this->note)()['id'];
        ($this->answer)(['agree' => false])->assertSessionHasErrors('words');
        ($this->answer)(['agree' => false, 'words' => 'Add the allergy'])->assertSessionHas('message.title', 'Sent back');
        expect(($this->waits)(ASSOCIATE)[0])->toMatchArray(['kind' => 'change', 'words' => 'Add the allergy']);
        ($this->as)(ASSOCIATE)->from('/centre')->post("/centre/patients/{$this->sipho}/notes/{$old}/correct", ['body' => ['reason' => 'Fever', 'story' => 'Allergic to Testacillin'], 'why' => 'The doctor asked'])->assertSessionHas('message.kind', 'done');
        expect(($this->waits)(ASSOCIATE))->toBe([])->and(($this->waits)(SPEAKER))->toHaveCount(1)->and(($this->note)()['note']['check']['state'])->toBe('waits');
    });

    it('sends a message only when it cannot wait', function (): void {
        ($this->ofAssociate)();
        expect(($this->inside)(fn (): int => CentreMessage::query()->where('template', 'note_asked')->count()))->toBe(0);
        ($this->ofAssociate)(['urgent' => true]);
        expect(($this->inside)(fn (): int => CentreMessage::query()->where('template', 'note_asked')->count()))->toBe(1)->and(($this->waits)(SPEAKER)[0]['urgent'])->toBeTrue();
    });

    it('can be given by another doctor, with the own name', function (): void {
        ($this->ofAssociate)();
        ($this->join)(SECOND_DOCTOR, 'doctor-and-solo-gp', 'Dr Second');
        $this->current = ($this->note)()['id'];
        ($this->answer)(['agree' => true], SECOND_DOCTOR)->assertSessionHas('message.kind', 'done');
        expect(($this->note)()['note']['check']['doctor'])->toBe('Dr Second');
    });

    it('is as before when the update is off, but what waits can still be signed', function (): void {
        ($this->ofAssociate)();
        Update::query()->where('key', 'note-tools')->update(['state' => 'back']);
        ($this->sign)(['reason' => 'Fever'], [], ASSOCIATE)->assertSessionHas('message.title', 'Signed');
        expect(($this->story)(ASSOCIATE))->toMatchArray(['second' => null, 'templates' => []])->and(($this->waits)(SPEAKER))->toHaveCount(1);
        ($this->join)(SECOND_DOCTOR, 'nurse', 'Sister Zama');
        $this->current = ($this->inside)(fn (): string => (string) DB::table('note_checks')->value('note_id'));
        ($this->answer)(['agree' => true], SECOND_DOCTOR)->assertSessionHas('message.kind', 'stopped');
        ($this->answer)(['agree' => true])->assertSessionHas('message.kind', 'done');
    });
});

it('works in the care app', function (): void {
    $t = Account::forPhone(Phone::from(SPEAKER))->createToken('phone');
    $t->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
    $base = "/api/v1/centres/{$this->centre->id}/patients/{$this->sipho}/note-help";
    $id = $this->withToken($t->plainTextToken)->postJson($base, ['way' => 'typed', 'yes' => 'patient', 'key' => (string) str()->uuid(), 'words' => 'Cough since Monday.'])->assertCreated()->json('help.id');
    app()->forgetScopedInstances();
    $this->postJson("{$base}/{$id}/take", ['lines' => [0]])->assertOk()->assertJsonPath('body.reason', 'Cough since Monday.');
});
