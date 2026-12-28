<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Inspections\Inspection;
use App\Inspections\InspectionFile;
use App\Inspections\InspectionFinding;
use App\Inspections\InspectionLook;
use App\Inspections\InspectionRules;
use App\Messages\CentreMessage;
use App\Notes\Note;
use App\Patients\Patient;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const IN_OWNER = '0821699001';
const IN_PATIENT = '0821699002';
const IN_QUALITY = '0821699003';
const IN_DESK = '0821699004';
const IN_MANAGER = '0821699005';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-08 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => IN_OWNER, '--letters' => IN_PATIENT, '--shelf' => true, '--inspectors' => true])->assertSuccessful();
    $this->centre = Centre::query()->sole();
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $this->owner = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner());

        foreach ([[IN_QUALITY, 'Quinn', 'quality-lead'], [IN_DESK, 'Eve', 'receptionist'], [IN_MANAGER, 'Mandla', 'practice-manager']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $this->owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->visit = Inspection::query()->where('state', 'open')->sole()->id;
        $this->file = InspectionFile::query()->sole()->id;
        $this->zanele = Patient::query()->get()->firstOrFail(fn (Patient $p): bool => $p->first_name === 'Zanele');
        $this->person = fn (string $name): string => StaffMember::query()->get()->firstWhere('name', $name)->id;
    });
    $this->as = fn (string $who) => at($this, $who, $this->centre)->from('/centre/inspections');
    $this->page = fn (string $who = IN_OWNER): array => ($this->as)($who)->get("/centre/inspections/{$this->visit}")->assertOk()->viewData('page')['props']['page'];
    $this->board = fn (string $who): array => ($this->as)($who)->get('/centre/inspections')->assertOk()->viewData('page')['props']['page'];
    $this->door = function (): array {
        ($this->as)(IN_OWNER)->post("/centre/inspections/{$this->visit}/door")->assertSessionHas('message.kind', 'done');

        return session('inspector_door');
    };
    $this->outside = function (array $made): void {
        auth()->forgetGuards();
        $this->flushSession();
        $this->get((string) parse_url($made['link'], PHP_URL_PATH))->assertRedirect('/inspector');
        $this->post('/inspector/open', ['code' => strtolower($made['code'])])->assertRedirect('/inspector');
    };
    $this->shown = fn (): ?array => $this->get('/inspector')->assertOk()->viewData('page')['props']['open'];
    $this->release = function (string $who = IN_OWNER, array $more = []) {
        $seen = ($this->as)(IN_OWNER)->get("/centre/inspections/files/{$this->file}")->viewData('page')['props']['file']['seen'] ?? '';

        return ($this->as)($who)->post("/centre/inspections/files/{$this->file}/release", ['seen' => $seen, 'looked' => true, 'needed' => false, ...$more]);
    };
    $this->new = ['office' => 'health', 'why' => 'Normal inspection', 'name' => 'Nandi Test', 'card' => 'C 1', 'letter' => 'L 1', 'letterOn' => '2027-09-01', 'called' => true, 'seen' => true, 'subjects' => ['licences'], 'recordsFrom' => '2026-09-08', 'recordsUntil' => '2027-09-08', 'from' => '2027-09-08', 'until' => '2027-09-10'];
});

it('lets somebody in only after the card was seen, and only by the owner or manager', function (): void {
    $make = fn (array $more = [], string $who = IN_MANAGER) => ($this->as)($who)->post('/centre/inspections', [...$this->new, ...$more]);
    $make(who: IN_QUALITY)->assertForbidden();
    $make(who: IN_DESK)->assertForbidden();
    $make(['seen' => false])->assertSessionHasErrors('seen');
    $make(['card' => ''])->assertSessionHasErrors('card');
    $make(['office' => 'other'])->assertSessionHasErrors(['officeName', 'law']);
    $make(['until' => '2027-12-01'])->assertSessionHas('message.kind', 'stopped');
    $make(['recordsFrom' => '2015-01-01'])->assertSessionHas('message.kind', 'stopped');
    $make(['subjects' => ['everything']])->assertSessionHasErrors('subjects.0');
    $make()->assertSessionHas('message.kind', 'done');
    $made = ($this->in)(fn (): Inspection => Inspection::query()->latest('number')->firstOrFail());
    expect($made->office)->toBe('health')->and(($this->in)(fn (): array => $made->about))->toMatchArray(['law' => 'National Health Act, section 82', 'name' => 'Nandi Test'])->and($made->code_print)->toBeNull();
});

it('shows only the chosen lists, without the name of a patient, and writes each look down', function (): void {
    ($this->outside)(($this->door)());
    $open = ($this->shown)();
    expect(array_column($open['lists'], 'key'))->toBe(['licences', 'machines', 'incidents', 'training'])->and($open['files'])->toBe([])->and($open['about'])->not->toHaveKey('card');
    $this->get('/inspector/lists/licences')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Robots-Tag', 'noindex')->assertSee('DEMO F 12');
    $this->get('/inspector/lists/medicines')->assertNotFound();
    $this->get("/inspector/files/{$this->file}")->assertNotFound();
    $this->get("/centre/inspections/{$this->visit}")->assertRedirect();
    expect(($this->in)(fn (): array => InspectionLook::query()->orderBy('id')->pluck('what')->all()))->toBe(['opened', 'licences']);
    // The own look of the centre is not one of the inspector. The book has file numbers, no names.
    $sheet = ($this->as)(IN_QUALITY)->get("/centre/inspections/{$this->visit}/lists/medicines")->assertOk()->viewData('page')['props']['sheet'];
    $names = ($this->in)(fn (): array => Patient::query()->get()->map(fn (Patient $p): string => $p->last_name)->unique()->all());
    expect($sheet['rows'])->not->toBeEmpty()->and(array_column($sheet['rows'], 5))->each->toMatch('/^\d*$/');

    foreach (array_keys(app(InspectionRules::class)->subjects) as $subject) {
        $rows = json_encode(($this->as)(IN_OWNER)->get("/centre/inspections/{$this->visit}/lists/{$subject}")->assertOk()->viewData('page')['props']['sheet']['rows']);
        array_map(fn (string $n) => expect($rows)->not->toContain($n), array_diff($names, ['Khumalo', 'Botha', 'Mokoena', 'Naidoo']));
    }
});

it('shows a file only after somebody who may read notes has read exactly this', function (): void {
    ($this->release)(IN_MANAGER)->assertForbidden();
    ($this->release)(IN_QUALITY)->assertForbidden();
    ($this->release)(more: ['looked' => false])->assertSessionHasErrors('looked');
    ($this->release)(more: ['seen' => str_repeat('0', 64)])->assertSessionHas('message.kind', 'stopped');
    // A note with an extra lock is not shown, and the inspector hears that it is missing.
    ($this->in)(fn () => Note::create(['patient_id' => $this->zanele->id, 'written_by' => $this->owner->id, 'body' => ['think' => 'SECRET words'], 'closed' => true, 'about_day' => '2027-09-01', 'key' => (string) str()->uuid()]));
    ($this->release)()->assertSessionHas('message.kind', 'done');
    ($this->outside)(($this->door)());
    $file = $this->get("/inspector/files/{$this->file}")->assertOk()->viewData('page')['props']['file'];
    $text = (string) json_encode($file);
    expect($file['body']['who'])->toBe('Patient 1, woman, born in 1991')->and($file['body']['left'])->toBe(1)->and($text)->toContain('[name] feels well')->toContain('[number]')->not->toContain('Zanele')->not->toContain('Dube')->not->toContain('SECRET')->not->toContain('555 0100');
    // In the log of the file, and in the account of the patient.
    expect(($this->in)(fn (): int => Activity::query()->where(['action' => 'inspection.read', 'patient_id' => $this->zanele->id])->count()))->toBe(1);
    $mine = at($this, IN_PATIENT)->get('/me/systems')->assertOk()->viewData('page')['props']['page']['inspectors'];
    expect($mine)->toHaveCount(1)->and($mine[0])->toMatchArray(['office' => 'Office of Health Standards Compliance', 'named' => false])->and($mine[0]['looks'])->toBe(['2027-09-08 09:00']);
    // Taken away: gone at once.
    ($this->as)(IN_MANAGER)->post("/centre/inspections/files/{$this->file}/away")->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): string => InspectionFile::query()->sole()->state))->toBe('off');
});

it('does not release very private words without a second thought', function (): void {
    ($this->in)(fn () => Note::create(['patient_id' => $this->zanele->id, 'written_by' => $this->owner->id, 'body' => ['think' => 'HIV, well treated'], 'closed' => false, 'about_day' => '2027-09-01', 'key' => (string) str()->uuid()]));
    ($this->release)()->assertSessionHas('message.kind', 'stopped');
    ($this->release)(more: ['needed' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): string => (string) DB::table('inspection_files')->value('body')))->not->toContain('HIV');
});

it('asks for the right file, one by one, and tells the patient later only with a reason', function (): void {
    $want = fn (array $more = []) => ($this->as)(IN_MANAGER)->post("/centre/inspections/{$this->visit}/files", ['number' => $this->zanele->file_number, 'born' => '1991-04-17', 'parts' => ['notes'], 'from' => '2027-08-01', 'until' => '2027-09-08', 'why' => 'Is it written down?', 'named' => true, 'quiet' => null, ...$more]);
    $want(['born' => '1991-04-18'])->assertSessionHas('message.kind', 'stopped');
    $want(['from' => '2020-01-01'])->assertSessionHas('message.kind', 'stopped');
    $want(['quiet' => '-'])->assertSessionHasErrors('quiet');
    $want(['quiet' => 'Letter of the office of 1 September'])->assertSessionHas('message.kind', 'done');
    $this->file = ($this->in)(fn (): string => InspectionFile::query()->whereNotNull('quiet')->sole()->id);
    ($this->release)()->assertSessionHas('message.kind', 'done');
    $mine = fn (): array => at($this, IN_PATIENT)->get('/me/systems')->viewData('page')['props']['page']['inspectors'];
    expect($mine())->toBe([]);
    $ask = ($this->page)()['asks'][0]['id'];
    ($this->as)(IN_MANAGER)->post("/centre/inspections/{$this->visit}/close")->assertSessionHas('message.kind', 'stopped');
    ($this->as)(IN_MANAGER)->post("/centre/inspections/asks/{$ask}", ['words' => 'It is ready.'])->assertSessionHas('message.kind', 'done');
    ($this->as)(IN_MANAGER)->post("/centre/inspections/{$this->visit}/close")->assertSessionHas('message.kind', 'done');
    expect($mine())->toHaveCount(1);
});

it('closes at once: by the centre, a new link, the last day, wrong codes, an hour and the switch', function (string $how): void {
    ($this->outside)(($this->door)());
    expect(($this->shown)())->not->toBeNull();
    $session = session()->all();

    match ($how) {
        'centre' => ($this->as)(IN_MANAGER)->post("/centre/inspections/{$this->visit}/stop")->assertSessionHas('message.kind', 'done'),
        'new link' => ($this->door)(), 'last day' => $this->travel(4)->days(), 'an hour' => $this->travel(61)->minutes(),
        'codes' => array_map(fn (int $i) => $this->post('/inspector/open', ['code' => "WRONG{$i}"]), range(1, 5)),
        default => Update::query()->where('key', 'inspectors')->delete(),
    };
    auth()->forgetGuards();
    app()->forgetScopedInstances();
    $this->flushSession();
    $this->withSession(['inspector' => $session['inspector']]);
    expect(($this->shown)())->toBeNull();
    $this->get('/inspector/lists/licences')->assertRedirect('/inspector');
    $this->withSession(['inspector' => $session['inspector']])->post('/inspector/find', ['subject' => 'other', 'weight' => 'tip', 'words' => 'Something here', 'due' => '2027-12-01', 'key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'stopped');
})->with(['centre', 'new link', 'last day', 'an hour', 'codes', 'switch']);

it('goes from a finding of the inspector to a repair that somebody else has looked at', function (): void {
    ($this->outside)(($this->door)());
    $key = (string) str()->uuid();
    $said = ['subject' => 'machines', 'weight' => 'now', 'words' => 'The cable is broken.', 'due' => '2027-09-09', 'key' => $key];
    $this->post('/inspector/find', [...$said, 'due' => '2027-09-01'])->assertSessionHas('message.kind', 'stopped');
    $this->post('/inspector/find', $said)->assertSessionHas('message.kind', 'done');
    $this->post('/inspector/find', $said);
    $session = session()->all();
    $f = ($this->in)(fn (): InspectionFinding => InspectionFinding::query()->where('key', $key)->sole());
    expect($f->by_inspector)->toBeTrue()->and($f->for_id)->toBeNull();
    $eve = ($this->in)(fn (): string => ($this->person)('Eve'));
    ($this->as)(IN_DESK)->get('/centre/inspections')->assertForbidden();
    ($this->as)(IN_MANAGER)->post("/centre/inspections/findings/{$f->id}/hand", ['for' => $eve, 'due' => '2027-10-09'])->assertSessionHas('message.text', 'The inspector has set this day. Ask on the page for a later one.');
    ($this->as)(IN_MANAGER)->post("/centre/inspections/findings/{$f->id}/hand", ['for' => $eve, 'due' => '2027-09-09'])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): int => CentreMessage::query()->where('template', 'finding_given')->count()))->toBe(1);
    // Eve sees only this one, and nothing of the visit.
    $board = ($this->board)(IN_DESK);
    expect($board['findings'])->toHaveCount(1)->and($board['visits'])->toBe([])->and($board['may'])->toBe(['keep' => false, 'see' => false]);
    ($this->as)(IN_DESK)->get("/centre/inspections/{$this->visit}")->assertForbidden();
    ($this->as)(IN_QUALITY)->post("/centre/inspections/findings/{$f->id}/done", ['words' => 'Not mine to do'])->assertForbidden();
    ($this->as)(IN_DESK)->post("/centre/inspections/findings/{$f->id}/done", ['words' => 'New cable, photo in the office'])->assertRedirect('/centre/inspections')->assertSessionHas('message.kind', 'done');
    // The inspector looks at it on the page.
    auth()->forgetGuards();
    $this->withSession(['inspector' => $session['inspector']])->post("/inspector/findings/{$f->id}", ['fine' => false, 'words' => 'I want to see the plug too'])->assertSessionHas('message.kind', 'done');
    ($this->as)(IN_MANAGER)->post("/centre/inspections/findings/{$f->id}/done", ['words' => 'Plug changed too'])->assertSessionHas('message.kind', 'done');
    ($this->as)(IN_MANAGER)->post("/centre/inspections/findings/{$f->id}/judge", ['fine' => true, 'words' => 'Letter of 10 September'])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(IN_OWNER)->post("/centre/inspections/findings/{$f->id}/judge", ['fine' => true, 'words' => 'Letter of 10 September'])->assertSessionHas('message.kind', 'done');
    $end = ($this->in)(fn (): InspectionFinding => InspectionFinding::query()->findOrFail($f->id));
    expect([$end->state, $end->closed_by_inspector, ($this->in)(fn () => $end->words)])->toBe(['closed', false, 'The cable is broken.']);
    // A finding of another visit cannot be judged from this page.
    $other = ($this->in)(fn (): string => InspectionFinding::query()->where('inspection_id', '<>', $this->visit)->firstOrFail()->id);
    auth()->forgetGuards();
    $this->withSession(['inspector' => $session['inspector']])->post("/inspector/findings/{$other}", ['fine' => true])->assertNotFound();
});

it('lets the only person in charge close the own repair, and nobody else gets stuck', function (): void {
    $id = ($this->in)(fn (): string => InspectionFinding::query()->where('state', 'open')->where('by_inspector', true)->sole()->id);
    ($this->in)(fn () => StaffMember::query()->whereKey(($this->person)('Mandla'))->update(['status' => 'left']));
    ($this->as)(IN_OWNER)->post("/centre/inspections/findings/{$id}/hand", ['for' => $this->owner->id, 'due' => '2027-09-20'])->assertSessionHas('message.kind', 'done');
    ($this->as)(IN_OWNER)->post("/centre/inspections/findings/{$id}/done", ['words' => 'New certificate asked for'])->assertSessionHas('message.kind', 'done');
    expect(($this->page)()['may']['alone'])->toBeTrue();
    ($this->as)(IN_OWNER)->post("/centre/inspections/findings/{$id}/judge", ['fine' => true, 'words' => 'Letter of today'])->assertSessionHas('message.kind', 'done');
});

it('counts working days for the answer, and what was repaired in time', function (): void {
    $rules = app(InspectionRules::class);
    // Twenty working days. Friday 24 September is Heritage Day.
    expect($rules->answerUntil('health', '2027-09-08', 'ZA'))->toBe('2027-10-07')->and($rules->answerUntil('labour', '2027-09-08', 'ZA'))->toBeNull()->and($rules->answerUntil('health', null, 'ZA'))->toBeNull();
    $n = ($this->board)(IN_QUALITY)['numbers'];
    expect($n)->toBe(['visits' => 3, 'open' => 2, 'late' => 1, 'look' => 0, 'repaired' => 4, 'inTime' => 3]);
    ($this->as)(IN_MANAGER)->post("/centre/inspections/{$this->visit}/answered", ['on' => '2027-09-08'])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(IN_MANAGER)->post("/centre/inspections/{$this->visit}/report", ['on' => '2027-09-08'])->assertSessionHas('message.kind', 'done');
    expect(($this->page)()['answerUntil'])->toBe('2027-10-07');
    $paper = ($this->as)(IN_QUALITY)->get("/centre/inspections/{$this->visit}/answer")->assertOk()->viewData('page')['props']['paper'];
    expect($paper['findings'])->toHaveCount(1)->and($paper['about'])->not->toHaveKey('card');
});

it('keeps no code, no name in the open, and lines that nobody changes', function (): void {
    $made = ($this->door)();
    $rows = json_encode([($this->in)(fn () => [DB::table('inspections')->get(), DB::table('inspection_lines')->get(), DB::table('inspection_findings')->get()]), DB::table('inspection_links')->get()]);
    expect($rows)->not->toContain('Nandi')->not->toContain('fire certificate')->not->toContain(str_replace('-', '', $made['code']))->and(DB::table('inspections')->count())->toBe(0);
    ($this->in)(fn () => DB::table('inspection_lines')->delete());
})->throws(QueryException::class, 'permission denied');

it('is not there without the switch', function (): void {
    Update::query()->where('key', 'inspectors')->delete();
    app()->forgetScopedInstances();
    ($this->as)(IN_OWNER)->get('/centre/inspections')->assertNotFound();
    ($this->as)(IN_OWNER)->post('/centre/inspections', $this->new)->assertNotFound();
    expect(($this->as)(IN_OWNER)->get('/centre/safety')->assertOk()->viewData('page')['props']['inspections'])->toBeNull();
    expect(at($this, IN_PATIENT)->get('/me/systems')->assertOk()->viewData('page')['props']['page']['inspectors'])->toBe([]);
});
