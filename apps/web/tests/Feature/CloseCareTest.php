<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\HourChart\CareSheet;
use App\HourChart\HourChart;
use App\HourChart\HourDesk;
use App\HourChart\HourLine;
use App\Identity\Account;
use App\Identity\Phone;
use App\LastDays\MyWords;
use App\LastDays\WordDesk;
use App\Messages\CentreMessage;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Stay;
use App\Wards\StayDesk;
use App\Wards\Ward;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const CLOSE_OWNER = '0821970001';
const CLOSE_NURSE = '0821970002';
const CLOSE_DOCTOR = '0821970003';
const CLOSE_SECOND = '0821970004';
const CLOSE_DESK = '0821970005';
const CLOSE_PATIENT = '0821970006';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-11-20 10:20', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', CLOSE_OWNER, 'hospital');

    foreach (['wards', 'ward-round', 'ward-nurse', HourDesk::UPDATE, WordDesk::UPDATE] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[CLOSE_NURSE, 'Grace', ['ward-nurse']], [CLOSE_DOCTOR, 'Dr Zulu', ['ward-doctor']], [CLOSE_SECOND, 'Dr Khan', ['ward-doctor']], [CLOSE_DESK, 'Rita', ['receptionist']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->staff = StaffMember::query()->get()->pluck('id', 'name')->all();
        Ward::create(['name' => 'Ward A']);
        $p = $this->file = app(PatientBook::class)->register(new PatientDetails('Nomvula', 'Dube', '1953-02-25', 'female', 'none', null, (string) Phone::from(CLOSE_PATIENT), 'cash', null, 'yes'), [], 40, $owner)->id;
        $this->stay = Stay::create(['number' => 1, 'patient_id' => $p, 'why' => 'A secret reason', 'state' => 'in', 'asked_by' => $owner->id, 'asked_at' => now()->subDays(2), 'in_at' => now()->subDays(2), 'ready_at' => now(), 'ready_by' => $owner->id, 'key' => (string) str()->uuid()])->id;
    });
    $this->key = fn (): string => (string) str()->uuid();
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from("/centre/stays/{$this->stay}");
    $this->post = fn (string $path, array $said = [], string $by = CLOSE_NURSE) => ($this->as)($by)->post("/centre/{$path}", ['key' => ($this->key)(), ...$said]);
    $this->on = fn (string $path, array $said = [], string $by = CLOSE_NURSE) => ($this->post)("stays/{$this->stay}/{$path}", $said, $by);
    $this->page = fn (string $path, string $prop = 'page', string $by = CLOSE_NURSE): array => ($this->as)($by)->get("/centre/{$path}")->assertOk()->viewData('page')['props'][$prop];
    $this->sheet = function (int $every = 60): string {
        ($this->post)('beds/hours/sheets', ['name' => 'Every hour', 'every' => (string) $every, 'lines' => [['title' => 'Drip', 'kind' => 'in', 'unit' => 'ml'], ['title' => 'Urine', 'kind' => 'out', 'unit' => 'ml'], ['title' => 'Pressure', 'kind' => 'number', 'unit' => ''], ['title' => 'Lies on', 'kind' => 'words']]], CLOSE_DOCTOR)->assertSessionHas('message.kind', 'done');
        $id = ($this->in)(fn () => CareSheet::query()->where('kind', 'hours')->whereNull('signed_at')->whereNull('off_at')->sole()->id);
        ($this->post)("beds/care-sheets/{$id}/sign", ['read' => true], CLOSE_SECOND)->assertSessionHas('message.kind', 'done');

        return $id;
    };
    $this->begin = function (): void {
        ($this->on)('hours/begin', ['sheet' => ($this->sheet)()])->assertSessionHas('message.kind', 'done');
    };
    $this->steps = function (array $words = ['Talk with the family', 'Fill in the paper']): string {
        ($this->post)('beds/last/sheets', ['steps' => array_map(fn (string $w): array => ['words' => $w, 'who' => 'Nurse', 'paper' => false], $words)], CLOSE_DOCTOR)->assertSessionHas('message.quiet', true);
        $id = ($this->in)(fn () => CareSheet::query()->where('kind', 'last')->whereNull('signed_at')->whereNull('off_at')->sole()->id);
        ($this->post)("beds/care-sheets/{$id}/sign", ['read' => true], CLOSE_SECOND)->assertSessionHas('message.kind', 'done');

        return $id;
    };
    $this->dies = fn () => ($this->in)(fn () => app(StayDesk::class)->end($this->stay, 'died', '', StaffMember::query()->findOrFail($this->staff['Grace'])));
    $this->decide = function (string $until = '2027-11-22'): int {
        ($this->on)('words/decisions', ['words' => 'We stay on this ward. All care goes on.', 'talked' => 'With her and her daughter', 'until' => $until], CLOSE_DOCTOR)->assertSessionHas('message.kind', 'done');

        return ($this->page)("stays/{$this->stay}/words")['decisions'][0]['id'];
    };
});

it('is gone when it is off, and only for whoever cares at the bed', function (): void {
    foreach (["stays/{$this->stay}/hours", "stays/{$this->stay}/words", 'beds/hours', 'beds/last', 'beds/hours/sheets', 'beds/last/sheets'] as $path) {
        ($this->as)(CLOSE_NURSE)->get("/centre/{$path}")->assertOk();
        ($this->as)(CLOSE_DESK)->get("/centre/{$path}")->assertForbidden();
    }

    ($this->as)(CLOSE_NURSE)->get("/centre/stays/{$this->stay}/last")->assertNotFound();
    Update::query()->whereIn('key', [HourDesk::UPDATE, WordDesk::UPDATE])->delete();
    app()->forgetScopedInstances();

    foreach (["stays/{$this->stay}/hours", "stays/{$this->stay}/words", 'beds/hours', 'beds/last'] as $path) {
        ($this->as)(CLOSE_NURSE)->get("/centre/{$path}")->assertNotFound();
    }

    ($this->as)(CLOSE_NURSE)->get("/centre/stays/{$this->stay}/chart")->assertOk();
});

it('uses a sheet only when another doctor has signed it', function (): void {
    ($this->post)('beds/hours/sheets', ['name' => '', 'every' => '7', 'lines' => [['title' => '', 'kind' => 'x']]], CLOSE_DOCTOR)->assertSessionHasErrors(['name', 'every', 'lines.0.title', 'lines.0.kind']);
    ($this->post)('beds/hours/sheets', ['name' => 'Every hour', 'every' => '60', 'lines' => [['title' => 'Drip', 'kind' => 'in', 'unit' => 'ml']]], CLOSE_DOCTOR);
    $id = ($this->in)(fn () => CareSheet::query()->sole()->id);
    ($this->post)("beds/care-sheets/{$id}/sign", ['read' => true], CLOSE_DOCTOR)->assertSessionHas('message.kind', 'stopped');
    ($this->post)("beds/care-sheets/{$id}/sign", ['read' => true])->assertForbidden();
    ($this->on)('hours/begin', ['sheet' => $id])->assertNotFound();
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::table('care_sheets')->update(['body' => '{}']))))->toThrow(QueryException::class);
    ($this->post)("beds/care-sheets/{$id}/sign", ['read' => true], CLOSE_SECOND);
    ($this->on)('hours/begin', ['sheet' => $id])->assertSessionHas('message.kind', 'done');
    ($this->on)('hours/begin', ['sheet' => $id])->assertSessionHas('message.kind', 'stopped');
});

it('writes one time after the other, never invents one, and says which one is missing', function (): void {
    ($this->begin)();
    ($this->on)('hours', ['hour' => '2027-11-20 10:00', 'values' => ['l1' => '-5', 'l3' => 'abc'], 'note' => ''])->assertSessionHasErrors(['values.l1', 'values.l3']);
    ($this->on)('hours', ['hour' => '2027-11-20 10:00', 'values' => [], 'note' => ''])->assertSessionHasErrors('values');
    ($this->on)('hours', ['hour' => '2027-11-20 11:00', 'values' => ['l1' => '80']])->assertSessionHasErrors('hour');
    ($this->on)('hours', ['hour' => '2027-11-20 09:00', 'values' => ['l1' => '80']])->assertSessionHasErrors('hour');
    ($this->on)('hours', ['hour' => '2027-11-20 10:00', 'values' => ['l1' => '80,5', 'l4' => 'the left side']])->assertSessionHas('message.kind', 'done');
    ($this->on)('hours', ['hour' => '2027-11-20 10:00', 'values' => ['l1' => '90']])->assertSessionHas('message.kind', 'stopped');
    $this->travel(2)->hours();
    ($this->on)('hours', ['hour' => '2027-11-20 12:00', 'values' => ['l2' => '45']]);
    $c = ($this->page)("stays/{$this->stay}/hours")['chart'];
    expect(array_column($c['slots'], 'at'))->toBe(['2027-11-20 12:00', '2027-11-20 11:00', '2027-11-20 10:00'])->and($c['slots'][1]['line'])->toBeNull()->and((array) $c['slots'][2]['line']['values'])->toBe(['l1' => '80.5', 'l4' => 'the left side']);
    expect(($this->page)('beds/hours', 'board')['rows'][0])->toMatchArray(['missing' => 1, 'due' => false, 'every' => 60]);
});

it('keeps a wrong line readable beside the right one', function (): void {
    ($this->begin)();
    ($this->on)('hours', ['hour' => '2027-11-20 10:00', 'values' => ['l1' => '800']]);
    $line = ($this->page)("stays/{$this->stay}/hours")['chart']['slots'][0]['line']['id'];
    ($this->on)("hours/{$line}", ['values' => ['l1' => '80'], 'why' => ''])->assertSessionHasErrors('why');
    ($this->on)("hours/{$line}", ['values' => ['l1' => '80'], 'why' => 'One zero too many'])->assertSessionHas('message.kind', 'done');
    ($this->on)("hours/{$line}", ['values' => ['l1' => '81'], 'why' => 'Again'])->assertSessionHas('message.kind', 'stopped');
    $s = ($this->page)("stays/{$this->stay}/hours")['chart']['slots'][0];
    expect((array) $s['line']['values'])->toBe(['l1' => '80'])->and($s['before'][0]['why'])->toBe('One zero too many');
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::table('hour_lines')->delete())))->toThrow(QueryException::class);
});

it('shows what was measured in between, and does not ask for it twice', function (): void {
    ($this->begin)();
    ($this->on)('vitals', ['pulse' => '88', 'time' => '10:10']);
    $has = ($this->in)(fn () => DB::table('vital_signs')->count());
    expect(count(($this->page)("stays/{$this->stay}/hours")['chart']['slots'][0]['measured']))->toBe($has)->and($has)->toBe(1);
});

it('ends with the stay, and goes on with its own sheet when the hospital has a new one', function (): void {
    ($this->begin)();
    $old = ($this->in)(fn () => HourChart::query()->sole()->sheet_id);
    ($this->post)('beds/hours/sheets', ['replaces' => $old, 'name' => 'Every hour', 'every' => '30', 'lines' => [['title' => 'Other', 'kind' => 'words']]], CLOSE_DOCTOR);
    $new = ($this->in)(fn () => CareSheet::query()->whereNull('signed_at')->sole()->id);
    ($this->post)("beds/care-sheets/{$new}/sign", ['read' => true], CLOSE_SECOND);
    expect(($this->page)("stays/{$this->stay}/hours")['chart'])->toMatchArray(['every' => 60, 'ended' => null]);
    ($this->dies)();
    expect(($this->in)(fn () => HourChart::query()->sole()->ended_at))->not->toBeNull();
    ($this->on)('hours', ['hour' => '2027-11-20 10:00', 'values' => ['l1' => '80']])->assertSessionHas('message.kind', 'stopped');
    expect(($this->in)(fn () => HourLine::query()->count()))->toBe(0);
});

it('keeps wishes in the words of the patient, and what was said before', function (): void {
    ($this->on)('words', ['topic' => 'x', 'words' => '', 'by' => ''])->assertSessionHasErrors(['topic', 'words', 'by']);
    ($this->on)('words', ['topic' => 'with', 'words' => 'My daughter', 'by' => 'The patient'])->assertSessionHas('message.quiet', true);
    ($this->on)('words', ['topic' => 'with', 'words' => 'My daughter and my son', 'by' => 'The patient']);
    $w = ($this->page)("stays/{$this->stay}/words")['wishes'];
    expect(array_column(((array) $w)['with'], 'words'))->toBe(['My daughter and my son', 'My daughter']);
    expect(($this->in)(fn () => DB::table('care_words')->value('body')))->not->toContain('daughter');
});

it('counts a decision only when a second doctor agrees, and lets everybody take it away at once', function (): void {
    ($this->on)('words/decisions', ['words' => 'We stay here', 'talked' => 'With her', 'until' => '2027-11-22'])->assertForbidden();
    ($this->on)('words/decisions', ['words' => '', 'talked' => '', 'until' => '2027-11-01'], CLOSE_DOCTOR)->assertSessionHasErrors(['words', 'talked', 'until']);
    $id = ($this->decide)();
    $state = fn (): ?string => ($this->page)("stays/{$this->stay}/chart", 'decision')['state'] ?? null;
    expect($state())->toBe('waits');
    ($this->on)("words/decisions/{$id}/agree", ['read' => true], CLOSE_DOCTOR)->assertSessionHas('message.kind', 'stopped');
    ($this->on)("words/decisions/{$id}/agree", ['read' => true])->assertForbidden();
    ($this->on)("words/decisions/{$id}/agree", ['read' => true], CLOSE_SECOND)->assertSessionHas('message.title', 'It counts');
    expect($state())->toBe('counts');
    // The day is over: somebody has to look again.
    $this->travel(3)->days();
    expect($state())->toBe('over');
    ($this->on)("words/decisions/{$id}/off", ['words' => 'She has changed her mind'])->assertSessionHas('message.kind', 'done');
    expect(($this->as)(CLOSE_NURSE)->get("/centre/stays/{$this->stay}/chart")->viewData('page')['props']['decision'])->toBeNull();
    ($this->on)("words/decisions/{$id}/agree", ['read' => true], CLOSE_SECOND)->assertSessionHas('message.kind', 'stopped');
    expect(($this->page)("stays/{$this->stay}/words")['decisions'][0])->toMatchArray(['state' => 'off']);
});

it('leads through the steps of the hospital, sends nothing, and needs two people at the end', function (): void {
    ($this->steps)();
    ($this->on)('words', ['topic' => 'customs', 'words' => 'Please call our pastor', 'by' => 'Her daughter']);
    ($this->on)('last/time', ['at' => '2027-11-20 10:00', 'doctor' => 'Dr Zulu'])->assertSessionHas('message.kind', 'stopped');
    ($this->dies)();
    expect(($this->page)('beds/last', 'board')['rows'][0])->toMatchArray(['time' => false, 'next' => 'Talk with the family', 'open' => 2, 'ready' => false]);
    ($this->on)('last/time', ['at' => '2027-11-20 23:00', 'doctor' => ''])->assertSessionHasErrors('doctor');
    ($this->on)('last/time', ['at' => '2027-11-20 23:00', 'doctor' => 'Dr Zulu'])->assertSessionHasErrors('at');
    ($this->on)('last/time', ['at' => '2027-11-20 10:05', 'doctor' => 'Dr Zulu'])->assertSessionHas('message.quiet', true);
    ($this->on)('last/steps/1/done');
    ($this->on)('last/steps/1/done')->assertSessionHas('message.kind', 'stopped');
    ($this->on)('last/steps/1/undo', ['words' => 'It was another person']);
    ($this->on)('last/steps/1/done');
    ($this->on)('last/steps/2/skip')->assertSessionHasErrors('words');
    ($this->on)('last/steps/2/skip', ['words' => 'The office has it']);
    ($this->on)('last/steps/9/done')->assertNotFound();
    // The hospital signs a new sheet. What runs stays as it began.
    ($this->steps)(['Something new']);
    $p = ($this->page)("stays/{$this->stay}/last");
    expect(array_column($p['steps'], 'state'))->toBe(['done', 'skip'])->and((array) $p['wishes'])->toBe(['customs' => 'Please call our pastor'])->and($p['time']['at'])->toBe('2027-11-20 10:05');
    $hand = ['to' => 'Mr Dlamini', 'company' => 'Undertaker', 'words' => ''];
    ($this->on)('last/hand', [...$hand, 'second' => $this->staff['Dr Zulu']])->assertSessionHasErrors('checked');
    ($this->on)('last/hand', [...$hand, 'second' => $this->staff['Grace'], 'checked' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->on)('last/hand', [...$hand, 'second' => $this->staff['Dr Zulu'], 'checked' => true])->assertSessionHas('message.kind', 'done');
    ($this->on)('last/hand', [...$hand, 'second' => $this->staff['Dr Zulu'], 'checked' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->on)('last/notes', ['words' => 'The ring is with her son']);
    expect(($this->page)('beds/last', 'board')['rows'][0])->toMatchArray(['ready' => true, 'hand' => true])->and(($this->in)(fn () => CentreMessage::query()->whereNotNull('patient_id')->count()))->toBe(0);
});

it('works without steps of the hospital, and gives the patient the own words', function (): void {
    ($this->on)('words', ['topic' => 'matters', 'words' => 'My garden', 'by' => 'The patient']);
    ($this->decide)();
    $self = Account::forPhone(Phone::from(CLOSE_PATIENT))->people()->firstOrCreate(['relation' => 'self'], ['first_name' => 'Nomvula', 'last_name' => 'Dube', 'birth_date' => '1953-02-25']);
    CareLink::create(['person_id' => $self->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $this->file, 'checked_at' => now(), 'sees_all' => true]);
    app()->forgetScopedInstances();
    expect(json_encode(app(MyWords::class)->export(Account::forPhone(Phone::from(CLOSE_PATIENT)))))->toContain('My garden')->toContain('We stay on this ward');
    ($this->dies)();
    expect(($this->page)("stays/{$this->stay}/last")['steps'])->toBe([]);
    ($this->on)('last/steps/1/done')->assertSessionHas('message.kind', 'stopped');
});
