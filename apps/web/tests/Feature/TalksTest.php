<?php

declare(strict_types=1);

use App\Booking\VisitForm;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Diary\Visit;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Talks\Nameless;
use App\Talks\Talk;
use App\Talks\TalkGuest;
use App\Talks\TalkLine;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

const TALK_OWNER = '0821234711';
const TALK_NURSE = '0821234712';
const TALK_DOCTOR = '0821234713';
const TALK_DESK = '0821234714';
const TALK_FAR = '0831234715';

beforeEach(function (): void {
    Storage::fake('local');
    $this->travelTo(new DateTimeImmutable('2027-01-05 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => TALK_OWNER]);
    $this->centre = Centre::query()->sole();
    $this->inside = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->inside)(function (): void {
        foreach ([[TALK_NURSE, 'Anna Botha', 'nurse'], [TALK_DOCTOR, 'Dr Sam Naidoo', 'doctor-and-solo-gp'], [TALK_DESK, 'Zodwa Sithole', 'receptionist']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], StaffMember::query()->firstOrFail());
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->sipho = Patient::query()->orderBy('file_number')->firstOrFail();
        $this->staff = StaffMember::query()->get()->pluck('id', 'name')->all();
        VisitForm::create(['visit_id' => Visit::query()->where('patient_id', $this->sipho->id)->firstOrFail()->id, 'health' => ['medicines' => 'Metformin', 'allergies' => 'Penicillin', 'more' => '']]);
    });
    $this->turn = fn (string $state) => Update::query()->updateOrCreate(['key' => 'talks'], ['state' => $state, 'percent' => 0, 'first' => [$this->centre->id], 'started_at' => now(), 'step_at' => now()]);
    ($this->turn)('running');
    $this->go = fn (string $method, string $path, array $data = [], string $phone = TALK_OWNER) => at($this, $phone, $this->centre)->from('/centre')->{$method}("/centre{$path}", $data);
    $this->question = 'Red spot on the arm for three weeks, grows slowly. Would you cut it out here?';
    $this->ask = fn (array $said, string $phone = TALK_OWNER) => ($this->go)('post', "/patients/{$this->sipho->id}/ask", ['key' => (string) str()->uuid(), 'question' => $this->question, ...$said], $phone);
    $this->team = ['kind' => 'team', 'person' => $this->staff['Dr Sam Naidoo']];
    $this->far = ['name' => 'Dr Zola Khoza', 'field' => 'Skin', 'number' => 'mp 012 3456', 'phone' => TALK_FAR, 'known' => 'register'];
    $this->yes = ['yesBy' => 'patient', 'yesName' => 'Sipho Khumalo', 'yesHow' => 'said'];
    $this->talk = fn (): object => ($this->inside)(function (): object {
        $t = Talk::query()->with('guests')->latest()->orderByDesc('id')->firstOrFail();

        // Read now: outside the centre nothing can be opened.
        return (object) ['id' => $t->id, 'yes' => $t->yes, 'shown' => $t->shown, 'guests' => $t->guests];
    });
    $this->link = fn (): string => (string) preg_replace('#.*(/advice/[0-9a-f]{40}).*#s', '$1', ($this->inside)(fn (): string => (string) (CentreMessage::query()->where('template', 'talk_outside')->latest()->orderByDesc('id')->firstOrFail()->values['link'] ?? '')));
    /** The other doctor, on another computer. */
    $this->enter = function (string $number = 'MP 0123456'): void {
        $this->flushSession();
        app('auth')->forgetGuards();
        $this->get(($this->link)())->assertRedirect('/advice');
        $this->post('/advice/number', ['number' => $number])->assertRedirect('/advice');
        $code = $this->app['session']->get('talk_test');
        $this->post('/advice/code', ['code' => $code])->assertRedirect('/advice');
    };
    $this->page = fn () => $this->get('/advice')->assertOk()->viewData('page')['props'];
});

it('asks a colleague, and the signed advice stands in the story', function (): void {
    ($this->ask)($this->team)->assertSessionHas('message.kind', 'done');
    $id = ($this->talk)()->id;
    expect(($this->inside)(fn () => CentreMessage::query()->where('template', 'talk_team')->count()))->toBe(0)
        ->and(($this->go)('get', '/talks', phone: TALK_DOCTOR)->viewData('page')['props'])->talks->toBe(1)->board->toMatchArray([])
        ->and(($this->go)('get', '/talks', phone: TALK_NURSE)->viewData('page')['props']['talks'])->toBe(0);
    ($this->go)('post', "/talks/{$id}/advice", ['key' => (string) str()->uuid(), 'words' => 'Do not cut. Send it to a skin doctor.'], TALK_NURSE)->assertSessionHas('message.text', 'Only somebody who was asked can give advice here.');
    ($this->go)('post', "/talks/{$id}/finish", ['end' => 'yes'])->assertSessionHas('message.kind', 'stopped');
    ($this->go)('post', "/talks/{$id}/advice", ['key' => (string) str()->uuid(), 'words' => 'Do not cut. Send it to a skin doctor.'], TALK_DOCTOR)->assertSessionHas('message.kind', 'done');
    expect(($this->go)('get', '/talks')->viewData('page')['props']['talks'])->toBe(1);
    ($this->go)('post', "/talks/{$id}/finish", ['end' => 'other', 'words' => ''])->assertSessionHasErrors('words');
    ($this->go)('post', "/talks/{$id}/finish", ['end' => 'yes'], TALK_DOCTOR)->assertSessionHas('message.kind', 'stopped');
    ($this->go)('post', "/talks/{$id}/finish", ['end' => 'yes'])->assertSessionHas('message.kind', 'done');
    $entry = collect(($this->go)('get', "/patients/{$this->sipho->id}/story", phone: TALK_NURSE)->viewData('page')['props']['entries'])->firstWhere('kind', 'advice');
    expect(array_column($entry['parts'], 'text'))->toBe([$this->question, 'Do not cut. Send it to a skin doctor.', 'Dr Naledi Mokoena decided this.'])->and($entry['parts'][1]['title'])->toBe('Advice of Dr Sam Naidoo');
    // Finished is finished, and nobody changes a line.
    ($this->go)('post', "/talks/{$id}/lines", ['key' => (string) str()->uuid(), 'words' => 'One more'])->assertSessionHas('message.text', 'This talk is finished. Ask a new question.');
    ($this->inside)(fn () => expect(fn () => DB::transaction(fn () => TalkLine::query()->toBase()->update(['kind' => 'words'])))->toThrow(QueryException::class));
});

it('sends a message to a colleague only when it cannot wait', function (): void {
    ($this->ask)([...$this->team, 'urgent' => true]);
    expect(($this->inside)(fn (): string => (string) json_encode(CentreMessage::query()->where('template', 'talk_team')->sole()->values, JSON_UNESCAPED_SLASHES)))->not->toContain('Sipho');
    $this->travel(61)->minutes();
    expect(($this->go)('get', '/talks')->viewData('page')['props']['board']['mine'][0])->late->toBeTrue()->state->toBe('waits');
});

it('asks a doctor elsewhere only with a yes, and keeps it', function (): void {
    ($this->ask)(['kind' => 'named', ...$this->far])->assertSessionHasErrors(['yesBy', 'yesName', 'yesHow']);
    ($this->ask)(['kind' => 'named', ...$this->far, ...$this->yes, 'number' => '12'])->assertSessionHasErrors('number');
    ($this->ask)(['kind' => 'named', ...$this->far, ...$this->yes, 'yesHow' => 'signed', 'lines' => '[[[1,1]]]'])->assertSessionHasErrors('lines');
    ($this->ask)(['kind' => 'named', ...$this->far, ...$this->yes, 'shows' => ['allergies', 'vitals']])->assertSessionHas('message.kind', 'done');
    $talk = ($this->talk)();
    expect($talk->yes)->toMatchArray(['by' => 'patient', 'how' => 'said'])
        // Only what was ticked, with the name because there is a yes.
        ->and($talk->shown)->toHaveKeys(['name', 'allergies', 'vitals'])->not->toHaveKey('medicines');
    ($this->inside)(fn () => $this->sipho->update(['birth_date' => '2020-01-01']));
    ($this->ask)(['kind' => 'named', ...$this->far, ...$this->yes])->assertSessionHasErrors('yesBy');
});

it('opens for the other doctor with link, number and code, and closes at the end', function (): void {
    ($this->ask)(['kind' => 'named', ...$this->far, ...$this->yes, 'shows' => ['allergies']]);
    $message = ($this->inside)(fn (): string => (string) json_encode(CentreMessage::query()->where('template', 'talk_outside')->sole()->values, JSON_UNESCAPED_SLASHES));
    expect($message)->not->toContain('Sipho')->and($message)->toContain('/advice/');
    $id = ($this->talk)()->id;
    $link = ($this->link)();

    // The link alone opens nothing.
    $this->flushSession();
    $this->get($link);
    expect(($this->page)())->step->toBe('number')->page->toBeNull();
    $this->post('/advice/number', ['number' => 'MP 0999999'])->assertSessionHas('message.kind', 'stopped');
    $this->post('/advice/say', ['words' => 'x', 'key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'stopped');

    ($this->enter)();
    $page = ($this->page)();
    expect($page['step'])->toBe('open')->and($page['page'])->question->toBe($this->question)->shown->toHaveKey('allergies')->me->toBe('Dr Zola Khoza')
        ->and(json_encode($page))->not->toContain('Metformin');
    $this->post('/advice/say', ['words' => 'Does it itch?', 'key' => (string) str()->uuid()])->assertRedirect('/advice');
    $this->post('/advice/advise', ['words' => 'Take a small piece first.', 'key' => (string) str()->uuid()])->assertSessionHasErrors('read');
    $this->post('/advice/advise', ['words' => 'Take a small piece first.', 'read' => true, 'key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'done');
    $far = session()->all();

    $file = ($this->go)('get', "/talks/{$id}")->viewData('page')['props']['talk'];
    expect($file['state'])->toBe('advised')->and(array_column($file['lines'], 'by'))->toBe(['Dr Zola Khoza (MP0123456)', 'Dr Zola Khoza (MP0123456)'])
        ->and(($this->inside)(fn () => DB::table('activities')->where('action', 'talk.opened')->count()))->toBe(1);
    ($this->go)('post', "/talks/{$id}/finish", ['end' => 'yes']);

    // The open page of the other doctor is closed at once, and the link too.
    $this->flushSession();
    app('auth')->forgetGuards();
    $this->withSession($far);
    expect(($this->page)())->page->toBeNull();
    $this->flushSession();
    $this->get($link);
    expect(($this->page)()['step'])->toBe('none');
});

it('stops one doctor at once, ends after some days, and a new link ends the old one', function (): void {
    ($this->ask)(['kind' => 'named', ...$this->far, ...$this->yes]);
    $talk = ($this->talk)();
    $guest = $talk->guests[0]->id;
    $old = ($this->link)();
    ($this->go)('post', "/talks/{$talk->id}/doctors/{$guest}/again")->assertSessionHas('message.kind', 'stopped');
    $this->travel(3)->minutes();
    ($this->go)('post', "/talks/{$talk->id}/doctors/{$guest}/again")->assertSessionHas('message.kind', 'done');
    $this->flushSession();
    $this->get($old);
    expect(($this->page)()['step'])->toBe('none');
    ($this->enter)();
    expect(($this->page)()['page'])->not->toBeNull();
    // Half an hour without a step, and the door is shut.
    $this->travel(31)->minutes();
    expect(($this->page)())->step->toBe('number')->page->toBeNull();
    $this->travel(8)->days();
    $this->flushSession();
    $this->get(($this->link)());
    expect(($this->page)()['step'])->toBe('none');
    $this->travelBack();
    $this->travelTo(new DateTimeImmutable('2027-01-05 10:30', new DateTimeZone('Africa/Johannesburg')));
    ($this->enter)();
    $far = session()->all();
    ($this->go)('post', "/talks/{$talk->id}/doctors/{$guest}/stop")->assertSessionHas('message.kind', 'done');
    $this->flushSession();
    $this->withSession($far);
    expect(($this->page)()['page'])->toBeNull();
    // Somebody else can be asked now, also the same one again.
    ($this->go)('post', "/talks/{$talk->id}/doctors", $this->far)->assertSessionHasErrors('agreed');
    ($this->go)('post', "/talks/{$talk->id}/doctors", [...$this->far, 'agreed' => true])->assertSessionHas('message.kind', 'done');
});

it('asks without the name, and finds what tells the name', function (): void {
    $ask = fn (string $question, array $more = []) => ($this->ask)(['kind' => 'nameless', ...$this->far, 'question' => $question, ...$more]);
    $ask('Mr Khumalo has a red spot on the arm.')->assertSessionHasErrors(['question' => 'Take this out: the name "Khumalo".']);
    $ask('Red spot. Call 082 123 4567 for more.')->assertSessionHasErrors('question');
    // Also when somebody ticks that it is fine.
    $ask('Born 1975-03-30, red spot on the arm.', ['sure' => true])->assertSessionHasErrors('question');
    $ask('Teacher at the only school here, red spot since 3 May.')->assertSessionHasErrors(['question', 'sure']);
    $ask('Teacher with a red spot on the arm for three weeks.', ['sure' => true, 'shows' => ['vitals', 'allergies']])->assertSessionHas('message.kind', 'done');
    $talk = ($this->talk)();
    expect($talk->shown)->not->toHaveKey('name')->and($talk->shown['age'])->toBe('51 years')->and($talk->shown['vitals']['at'])->toBeNull()->and($talk->yes)->toBeNull();
    // The same check for each line, and no photos.
    ($this->go)('post', "/talks/{$talk->id}/lines", ['key' => (string) str()->uuid(), 'words' => 'Sipho says it itches'])->assertSessionHasErrors('words');
    $file = tempnam(sys_get_temp_dir(), 'talk').'.png';
    imagepng(imagecreatetruecolor(300, 200), $file);
    ($this->go)('post', "/talks/{$talk->id}/lines", ['key' => (string) str()->uuid(), 'picture' => new UploadedFile($file, 'x.png', 'image/png', null, true)])->assertSessionHas('message.kind', 'stopped');
    ($this->enter)();
    expect(json_encode(($this->page)()))->not->toContain('Sipho')->not->toContain('Khumalo')->not->toContain('1975');
});

it('puts very old people into one group, and babies in months', function (): void {
    $patient = new Patient;
    ($this->inside)(function () use ($patient): void {
        $today = now()->startOfDay();
        $patient->birth_date = '1930-01-01';
        expect(Nameless::age($patient, $today, 90))->toBe('90 years or older');
        $patient->birth_date = '2026-08-01';
        expect(Nameless::age($patient, $today, 90))->toBe('5 months');
    });
});

it('shows a photo to the other doctor only while it is open', function (): void {
    ($this->ask)(['kind' => 'named', ...$this->far, ...$this->yes]);
    $talk = ($this->talk)();
    $file = tempnam(sys_get_temp_dir(), 'talk').'.png';
    imagepng(imagecreatetruecolor(300, 200), $file);
    ($this->go)('post', "/talks/{$talk->id}/lines", ['key' => (string) str()->uuid(), 'words' => 'The arm', 'picture' => new UploadedFile($file, 'x.png', 'image/png', null, true)])->assertSessionMissing('errors');
    $line = ($this->inside)(fn () => TalkLine::query()->where('kind', 'photo')->sole());
    expect(Storage::disk('local')->get($line->path()))->not->toContain('JFIF');
    ($this->enter)();
    $this->get("/advice/photos/{$line->id}")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->post('/advice/close');
    $this->get("/advice/photos/{$line->id}")->assertRedirect();
});

it('is only for people who read notes, and says when nobody can help', function (): void {
    ($this->go)('get', '/talks', phone: TALK_DESK)->assertForbidden();
    ($this->ask)($this->team, TALK_DESK)->assertForbidden();
    ($this->ask)([...$this->team, 'person' => $this->staff['Zodwa Sithole']])->assertSessionHasErrors('person');
    ($this->ask)($this->team);
    $id = ($this->talk)()->id;
    ($this->go)('post', "/talks/{$id}/decline", phone: TALK_DOCTOR)->assertSessionHas('message.kind', 'done');
    expect(($this->go)('get', '/talks')->viewData('page')['props']['board']['mine'][0]['state'])->toBe('nobody');
    ($this->go)('post', "/talks/{$id}/doctors", ['person' => $this->staff['Anna Botha']])->assertSessionHas('message.kind', 'done');
    ($this->go)('post', "/talks/{$id}/finish", ['end' => 'none', 'words' => 'I called the hospital'])->assertSessionHas('message.kind', 'done');
});

it('counts one tap once, also from outside', function (): void {
    $key = (string) str()->uuid();
    ($this->ask)([...$this->team, 'key' => $key]);
    ($this->ask)([...$this->team, 'key' => $key]);
    expect(($this->inside)(fn () => [Talk::query()->count(), TalkGuest::query()->count()]))->toBe([1, 1]);
});

it('works the same in the care app', function (): void {
    app()->forgetScopedInstances();
    $token = function (string $phone): string {
        $t = Account::forPhone(Phone::from($phone))->createToken('phone');
        $t->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();

        return $t->plainTextToken;
    };
    [$owner, $doctor] = [$token(TALK_OWNER), $token(TALK_DOCTOR)];
    $base = "/api/v1/centres/{$this->centre->id}";
    $as = function (string $t) {
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();

        return $this->withToken($t);
    };
    $as($owner)->getJson("{$base}/patients/{$this->sipho->id}/ask")->assertOk()->assertJsonPath('form.has.allergies', 'Penicillin');
    $id = $as($owner)->postJson("{$base}/patients/{$this->sipho->id}/ask", ['key' => (string) str()->uuid(), 'question' => $this->question, ...$this->team])->assertCreated()->json('talk');
    $as($doctor)->getJson("{$base}/talks")->assertOk()->assertJsonPath('board.numbers.toMe', 1);
    $as($doctor)->postJson("{$base}/talks/{$id}/lines", ['key' => (string) str()->uuid(), 'words' => 'How big?'])->assertOk()->assertJsonPath('talk.lines.0.mine', true);
    $as($doctor)->postJson("{$base}/talks/{$id}/advice", ['key' => (string) str()->uuid(), 'words' => 'Cut it out.'])->assertOk()->assertJsonPath('talk.state', 'advised');
    $as($owner)->postJson("{$base}/talks/{$id}/finish", ['end' => 'part', 'words' => 'I wait for the result first'])->assertOk()->assertJsonPath('talk.end.kind', 'part');
});

it('is closed without the update, and what was advised stays in the file', function (): void {
    ($this->ask)(['kind' => 'named', ...$this->far, ...$this->yes]);
    ($this->enter)();
    $this->post('/advice/advise', ['words' => 'Take a small piece first.', 'read' => true, 'key' => (string) str()->uuid()]);
    $id = ($this->talk)()->id;
    $far = session()->all();
    ($this->turn)('back');
    ($this->go)('get', '/talks')->assertNotFound();
    ($this->ask)($this->team)->assertNotFound();
    ($this->go)('get', "/talks/{$id}")->assertNotFound();
    expect(collect(($this->go)('get', "/patients/{$this->sipho->id}/story")->viewData('page')['props']['entries'])->where('kind', 'advice'))->toHaveCount(1);
    $this->flushSession();
    $this->withSession($far);
    expect(($this->page)()['page'])->toBeNull();
});

it('forgets the phone number of the other doctor after 90 days, and keeps who it was', function (): void {
    ($this->ask)(['kind' => 'named', ...$this->yes, ...$this->far])->assertSessionHasNoErrors();
    $this->travel(98)->days();
    $this->artisan('talks:forget')->assertSuccessful();
    $guest = ($this->talk)()->guests[0];
    ($this->inside)(fn () => expect($guest->details)->phone->toBe('')->name->toBe('Dr Zola Khoza')->number->toBe('MP0123456'));
    expect(DB::table('talk_links')->count())->toBe(0);
    ($this->go)('post', "/talks/{$guest->talk_id}/doctors/{$guest->id}/again")->assertSessionHas('message.text', 'This is long ago, and the phone number is deleted. Ask again as a new doctor.');
});
