<?php

declare(strict_types=1);

use App\BeforeOperation\BeforeDesk;
use App\BeforeOperation\BeforePages;
use App\BeforeOperation\Operation;
use App\BeforeOperation\OperationLine;
use App\BeforeOperation\OperationSheet;
use App\BeforeOperation\OperationWords;
use App\Booking\CareLink;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Privacy\MyData;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\StayPlan;
use App\Wards\Ward;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const BO_OWNER = '0821890001';
const BO_SURGEON = '0821890002';
const BO_SLEEP = '0821890003';
const BO_NURSE = '0821890004';
const BO_CLERK = '0821890005';
const BO_PATIENT = '0821890006';
const BO_STRANGER = '0821890007';

beforeEach(function (): void {
    // A Monday morning. The operation is on Thursday at 09:00.
    $this->travelTo(new DateTimeImmutable('2027-09-06 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', BO_OWNER, 'hospital');

    foreach (['wards', 'stay-ahead', 'before-operation'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[BO_SURGEON, 'Dr Moloi', 'surgeon'], [BO_SLEEP, 'Dr Pillay', 'anaesthetist'], [BO_NURSE, 'Zodwa', 'theatre-nurse'], [BO_CLERK, 'Busi', 'admissions-clerk']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        Ward::create(['name' => 'Ward A']);
    });
    $this->key = fn (): string => (string) str()->uuid();
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/operations');
    $this->do = fn (string $path, array $data = [], string $by = BO_SURGEON): TestResponse => ($this->as)($by)->post("/centre/operations{$path}", $data);
    $this->file = function (string $first = 'Nomvula', string $born = '1983-02-25', string $relation = 'self'): CareLink {
        $id = ($this->in)(fn (): string => app(PatientBook::class)->register(new PatientDetails($first, 'Sibiya', $born, 'female', 'none', null, (string) Phone::from(BO_PATIENT), 'cash', null, 'yes'), [], 40, StaffMember::query()->oldest()->orderBy('id')->firstOrFail())->id);
        $person = Account::forPhone(Phone::from(BO_PATIENT))->people()->create(['first_name' => $first, 'last_name' => 'Sibiya', 'birth_date' => $born, 'relation' => $relation]);

        return CareLink::create(['person_id' => $person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $id, 'checked_at' => now(), 'sees_all' => true]);
    };
    $this->sheet = ['replaces' => null, 'name' => 'Knee', 'parts' => ['what' => 'We open the knee.', 'risks' => 'It can bleed.', 'other' => 'Exercises.', 'without' => 'It stays as it is.', 'medicines' => 'Ask us about each one.'],
        'questions' => [['words' => 'Did you sleep before?', 'kind' => 'yesno', 'tell' => ''], ['words' => 'Was there a problem?', 'kind' => 'yesno', 'tell' => 'yes'], ['words' => 'Who takes you home?', 'kind' => 'words', 'tell' => '']], 'stops' => [['words' => 'Food', 'hours' => '8'], ['words' => 'Water', 'hours' => '1.5']]];
    $this->signed = function (array $more = []): string {
        ($this->do)('/sheets', [...$this->sheet, ...$more], BO_SLEEP)->assertSessionHasNoErrors()->assertSessionHas('message.kind', 'done');
        $id = ($this->in)(fn (): string => OperationSheet::query()->whereNull('signed_at')->whereNull('off_at')->sole()->id);
        ($this->do)("/sheets/{$id}/sign", ['read' => true])->assertSessionHas('message.kind', 'done');

        return $id;
    };
    $this->plan = fn (CareLink $link, string $day = '2027-09-09'): string => ($this->in)(fn (): string => StayPlan::create(['patient_id' => $link->patient_id, 'day' => $day, 'why' => 'A secret reason', 'made_by' => StaffMember::query()->firstOrFail()->id, 'key' => ($this->key)()])->id);
    $this->ahead = function (?CareLink $link = null, ?string $at = '2027-09-09 09:00', ?string $sheet = null): array {
        $link ??= ($this->file)();
        $sheet ??= ($this->signed)();
        ($this->do)('', ['plan' => ($this->plan)($link), 'sheet' => $sheet, 'at' => $at], BO_NURSE)->assertSessionHasNoErrors()->assertSessionHas('message.kind', 'done');

        return [$link, $sheet, ($this->in)(fn (): string => Operation::query()->latest()->orderByDesc('id')->firstOrFail()->id)];
    };
    $this->mine = fn (string $phone = BO_PATIENT): array => at($this, $phone)->get('/me/stay/operation')->assertOk()->viewData('page')['props']['page']['rows'];
    $this->say = fn (string $step, array $more = [], string $phone = BO_PATIENT): TestResponse => at($this, $phone)->from('/me/stay/operation')->post("/me/stay/{$this->row['link']}/operation/{$this->row['id']}/{$step}", ['sheet' => $this->row['sheet'], 'key' => ($this->key)(), ...$more]);
    $this->look = fn (string $id, string $by = BO_NURSE): array => ($this->as)($by)->get("/centre/operations/{$id}")->assertOk()->viewData('page')['props']['file'];
    $this->board = fn (string $by = BO_NURSE): array => ($this->as)($by)->get('/centre/operations')->assertOk()->viewData('page')['props']['board'];
    $this->sent = fn (): array => ($this->in)(fn (): array => CentreMessage::query()->where('template', 'like', 'operation_%')->orderBy('created_at')->pluck('template')->all());
    $this->clock = function (string $at): void {
        $this->travelTo(new DateTimeImmutable($at, new DateTimeZone('Africa/Johannesburg')));
        app()->forgetScopedInstances();
        Artisan::call('operations:remind');
    };
    $this->good = ['1' => 'yes', '2' => 'no', '3' => 'My son'];
});

it('is not there when it is off, and only for the people around an operation', function (): void {
    ($this->ahead)();
    ($this->as)(BO_CLERK)->get('/centre/operations')->assertForbidden();
    ($this->as)(BO_OWNER)->get('/centre/operations')->assertForbidden();
    expect(at($this, BO_PATIENT)->get('/me')->viewData('page')['props']['operation'])->toBe(1);
    Update::query()->where('key', 'before-operation')->delete();
    ($this->as)(BO_NURSE)->get('/centre/operations')->assertNotFound();
    expect(($this->mine)())->toBe([])->and(at($this, BO_PATIENT)->get('/me')->viewData('page')['props']['operation'])->toBeNull();
});

describe('the words of the hospital', function (): void {
    it('need every part, and a doctor who did not write them', function (): void {
        ($this->do)('/sheets', [...$this->sheet, 'parts' => [...$this->sheet['parts'], 'risks' => ' ']])->assertSessionHasErrors('parts.risks');
        ($this->do)('/sheets', [...$this->sheet, 'stops' => [['words' => 'Food', 'hours' => '200']]])->assertSessionHasErrors('stops.0.hours');
        ($this->do)('/sheets', $this->sheet);
        $id = ($this->in)(fn (): string => OperationSheet::query()->sole()->id);
        ($this->do)("/sheets/{$id}/sign", ['read' => true])->assertSessionHas('message.kind', 'stopped');
        ($this->do)("/sheets/{$id}/sign", ['read' => true], BO_NURSE)->assertForbidden();
        expect(($this->board)()['sheets'])->toBe([]);
        ($this->do)("/sheets/{$id}/sign", ['read' => false], BO_SLEEP)->assertSessionHasErrors('read');
        ($this->do)("/sheets/{$id}/sign", ['read' => true], BO_SLEEP)->assertSessionHas('message.kind', 'done');
        expect(($this->board)()['sheets'][0]['name'])->toBe('Knee');
        expect(fn () => ($this->in)(fn () => DB::transaction(fn () => OperationSheet::query()->update(['name' => 'Other']))))->toThrow(QueryException::class);
    });

    it('are shown in another language only after somebody else has compared them', function (): void {
        [, $sheet] = ($this->ahead)();
        $words = ['lang' => 'zu', 'name' => 'Idolo', 'parts' => array_map(fn (string $w): array => ['title' => "T {$w}", 'words' => "Z {$w}"], $this->sheet['parts']), 'questions' => ['1' => 'a', '2' => 'b', '3' => 'c'], 'stops' => ['1' => 'Ukudla']];
        // Half a text is worse than none.
        ($this->do)("/sheets/{$sheet}/words", $words, BO_NURSE)->assertSessionHasErrors('stops.2');
        ($this->do)("/sheets/{$sheet}/words", [...$words, 'stops' => ['1' => 'Ukudla', '2' => 'Amanzi']], BO_NURSE)->assertSessionHas('message.kind', 'done');
        $id = ($this->in)(fn (): string => OperationWords::query()->sole()->id);
        expect(array_column(($this->mine)()[0]['langs'], 'key'))->toBe(['en']);
        $this->row = ($this->mine)()[0];
        ($this->say)('read', ['lang' => 'zu'])->assertNotFound();
        ($this->do)("/words/{$id}/check", ['speaks' => true, 'read' => true], BO_NURSE)->assertSessionHas('message.kind', 'stopped');
        ($this->do)("/words/{$id}/check", ['speaks' => false, 'read' => true], BO_SLEEP)->assertSessionHasErrors('speaks');
        ($this->do)("/words/{$id}/check", ['speaks' => true, 'read' => true], BO_SLEEP)->assertSessionHas('message.kind', 'done');
        expect(($this->mine)()[0]['texts']['zu']['stops'])->toBe(['1' => 'Ukudla', '2' => 'Amanzi']);
        ($this->say)('read', ['lang' => 'zu'])->assertSessionHas('message.kind', 'done');
        expect(($this->mine)()[0]['read'])->toBe('isiZulu');
    });

    it('ask everybody again after a new version, with the old answers filled in', function (): void {
        [, $old, $id] = ($this->ahead)();
        $this->row = ($this->mine)()[0];
        ($this->say)('answers', ['answers' => $this->good]);
        ($this->say)('times', ['at' => $this->row['stamp']]);
        ($this->say)('read', ['lang' => 'en']);
        expect(($this->mine)()[0]['ready'])->toBeTrue();
        ($this->signed)(['replaces' => $old, 'questions' => [$this->sheet['questions'][2], ['words' => 'Something new?', 'kind' => 'yesno', 'tell' => '']], 'stops' => [['words' => 'Food', 'hours' => '10']]]);
        $row = ($this->mine)()[0];
        expect($row)->toMatchArray(['ready' => false, 'said' => null, 'timesRead' => false, 'read' => null, 'before' => ['1' => 'My son']])->and($row['stops'][0]['until'])->toBe('2027-09-08 23:00');
        // The page of before is still open on the phone.
        ($this->say)('answers', ['answers' => $this->good])->assertSessionHas('message.kind', 'stopped');
        ($this->clock)('2027-09-06 11:00');
        expect(($this->sent)())->toBe(['operation_changed']);
        ($this->do)("/sheets/{$row['sheet']}/off")->assertSessionHas('message.kind', 'stopped');
        expect(($this->look)($id)['lines'][0]['old'])->toBeTrue();
    });
});

describe('at home', function (): void {
    it('shows the hours by the clock, and none when nobody has said the time', function (): void {
        [, , $id] = ($this->ahead)(at: null);
        $row = $this->row = ($this->mine)()[0];
        expect($row['at'])->toBeNull()->and(array_column($row['stops'], 'until'))->toBe([null, null])->and(json_encode($row))->not->toContain('secret')->not->toContain('tell');
        ($this->say)('times', ['at' => 1])->assertSessionHas('message.kind', 'stopped');
        ($this->do)("/{$id}/time", ['at' => '2027-09-08 09:00'], BO_NURSE)->assertSessionHas('message.kind', 'stopped');
        ($this->do)("/{$id}/time", ['at' => '2027-09-09 09:00'], BO_NURSE)->assertSessionHas('message.kind', 'done');
        expect(array_column(($this->mine)()[0]['stops'], 'until'))->toBe(['2027-09-09 01:00', '2027-09-09 07:30']);
    });

    it('does not count a yes to old hours', function (): void {
        [, , $id] = ($this->ahead)();
        $this->row = ($this->mine)()[0];
        $old = $this->row['stamp'];
        ($this->say)('times', ['at' => $old])->assertSessionHas('message.kind', 'done');
        expect(($this->look)($id)['state']['times'])->toBeTrue();
        ($this->do)("/{$id}/time", ['at' => '2027-09-09 12:00'], BO_NURSE);
        expect(($this->look)($id)['state']['times'])->toBeFalse();
        ($this->say)('times', ['at' => $old])->assertSessionHas('message.kind', 'stopped');
        // Another day of the stay: nobody knows the hour any more.
        $plan = ($this->look)($id)['plan'];
        at($this, BO_CLERK, $this->centre)->from('/centre')->post("/centre/coming/{$plan}/day", ['day' => '2027-09-14', 'time' => '07:00'])->assertSessionHas('message.kind', 'done');
        expect(($this->mine)()[0])->toMatchArray(['at' => null, 'day' => '2027-09-14']);
    });

    it('wants an answer to every question, and says who has to look', function (): void {
        [, , $id] = ($this->ahead)();
        $this->row = ($this->mine)()[0];
        ($this->say)('answers', ['answers' => ['1' => 'perhaps', '2' => 'no', '3' => '']])->assertSessionHasErrors(['answers.1', 'answers.3']);
        ($this->say)('answers', ['answers' => $this->good])->assertSessionHas('message.kind', 'done');
        expect(($this->board)()['rows'][0])->toMatchArray(['tell' => 0, 'wants' => false]);
        ($this->say)('answers', ['answers' => ['1' => 'unknown', '2' => 'yes', '3' => 'My son']]);
        $file = ($this->look)($id);
        expect($file['state'])->toMatchArray(['tell' => 2])->and($file['state']['unseen'])->toBe($file['answers']['id'])->and(($this->board)()['rows'][0]['wants'])->toBeTrue();
        ($this->do)("/{$id}/seen/{$file['answers']['id']}", ['words' => ''], BO_NURSE)->assertSessionHasErrors('words');
        ($this->do)("/{$id}/seen/{$file['answers']['id']}", ['words' => 'Called her', 'key' => ($this->key)()], BO_NURSE)->assertSessionHas('message.kind', 'done');
        expect(($this->board)()['rows'][0]['wants'])->toBeFalse();
        // A new answer has to be looked at again.
        ($this->say)('answers', ['answers' => ['1' => 'yes', '2' => 'yes', '3' => 'Nobody']]);
        ($this->say)('times', ['at' => $this->row['stamp']]);
        ($this->say)('read', ['lang' => 'en']);
        // Everything is done at home, and still nobody counts as ready before a person has looked.
        expect(($this->board)()['rows'][0]['wants'])->toBeTrue()->and(array_sum(($this->board)()['chart']['ready']))->toBe(0)->and(array_sum(($this->board)()['chart']['open']))->toBe(1);
        expect(DB::table('operation_lines')->value('body') ?? '')->not->toContain('Nobody');
    });

    it('never takes reading for a yes, and tells the hospital at once about a no', function (): void {
        [, , $id] = ($this->ahead)();
        $this->row = ($this->mine)()[0];
        ($this->say)('read', ['lang' => 'en'])->assertSessionHas('message.text', 'This is not a yes to the operation. You say yes or no after a doctor has talked with you.');
        ($this->say)('answers', ['answers' => $this->good]);
        ($this->say)('times', ['at' => $this->row['stamp']]);
        ($this->say)('no', ['words' => 'I am afraid'])->assertSessionHas('message.kind', 'done');
        ($this->say)('no', ['words' => 'Tapped twice']);
        $file = ($this->look)($id);
        expect($file['refused'])->toMatchArray(['words' => 'I am afraid', 'by' => 'Nomvula Sibiya'])->and($file['state'])->toMatchArray(['ready' => false, 'no' => true])->and(($this->board)()['rows'][0]['wants'])->toBeTrue();
        ($this->do)("/{$id}/seen/{$file['refused']['id']}", ['words' => 'The doctor called', 'key' => ($this->key)()]);
        expect(($this->board)()['rows'][0])->toMatchArray(['wants' => false, 'no' => true]);
        ($this->say)('again')->assertSessionHas('message.kind', 'done');
        expect(($this->mine)()[0])->toMatchArray(['no' => false, 'ready' => true]);
    });

    it('answers a question once, or says that they talked', function (): void {
        [, , $id] = ($this->ahead)();
        $this->row = ($this->mine)()[0];
        ($this->say)('ask', ['words' => 'May my daughter come?']);
        $ask = ($this->look)($id)['asks'][0]['id'];
        ($this->do)("/{$id}/reply/{$ask}", ['words' => '', 'key' => ($this->key)()], BO_NURSE)->assertSessionHasErrors('words');
        ($this->do)("/{$id}/reply/{$ask}", ['words' => 'Yes, she may.', 'key' => ($this->key)()], BO_NURSE)->assertSessionHas('message.kind', 'done');
        ($this->do)("/{$id}/reply/{$ask}", ['talked' => true, 'key' => ($this->key)()])->assertSessionHas('message.kind', 'stopped');
        expect(($this->mine)()[0]['asks'][0]['reply'])->toMatchArray(['words' => 'Yes, she may.', 'by' => 'Zodwa']);
    });

    it('sends a message about the answer when the hospital has My hospital, without its words', function (): void {
        Update::query()->create(['key' => 'hospital-app', 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        [, , $id] = ($this->ahead)();
        $this->row = ($this->mine)()[0];

        foreach (['May my daughter come?' => ['words' => 'Yes, she may.'], 'May I walk?' => ['talked' => true]] as $question => $answer) {
            ($this->say)('ask', ['words' => $question]);
            $ask = collect(($this->look)($id)['asks'])->firstWhere('words', $question)['id'];
            ($this->do)("/{$id}/reply/{$ask}", [...$answer, 'key' => ($this->key)()], BO_NURSE)->assertSessionHas('message.kind', 'done');
        }

        // Whoever talked about it knows the answer already.
        expect(array_count_values(($this->sent)())['operation_answer'])->toBe(1)
            ->and((string) json_encode(($this->in)(fn () => CentreMessage::query()->where('template', 'operation_answer')->pluck('values'))))->not->toContain('daughter')->not->toContain('she may');
    });

    it('is only for the patient and a parent of a young child', function (): void {
        ($this->ahead)();
        $this->row = ($this->mine)()[0];
        expect(($this->mine)(BO_STRANGER))->toBe([]);
        ($this->say)('no', [], BO_STRANGER)->assertNotFound();
        $link = ($this->file)('Sipho', '2020-01-01', 'child');
        [, , $id] = ($this->ahead)($link, sheet: $this->row['sheet']);
        $this->row = collect(($this->mine)())->firstWhere('who', 'Sipho');
        ($this->say)('read', ['lang' => 'en']);
        $file = ($this->look)($id);
        expect($file['child'])->toBeTrue()->and($file['lines'][0]['by'])->toBe('Nomvula Sibiya, for Sipho');
        $grown = ($this->file)('Thandi', '2001-01-01', 'other');
        ($this->ahead)($grown, sheet: $this->row['sheet']);
        expect(array_column(($this->mine)(), 'who'))->not->toContain('Thandi');
    });
});

it('writes down what somebody says by phone, with who said it', function (): void {
    [, $sheet, $id] = ($this->ahead)();
    ($this->do)("/{$id}/answers", ['sheet' => $sheet, 'answers' => $this->good, 'told' => '', 'key' => ($this->key)()], BO_NURSE)->assertSessionHasErrors('told');
    ($this->do)("/{$id}/answers", ['sheet' => $sheet, 'answers' => $this->good, 'told' => 'The patient, by phone', 'key' => ($this->key)()], BO_NURSE)->assertSessionHas('message.kind', 'done');
    $at = ($this->in)(fn (): int => (int) Operation::query()->sole()->at?->getTimestamp());
    ($this->do)("/{$id}/times", ['sheet' => $sheet, 'at' => $at, 'told' => 'Her sister', 'key' => ($this->key)()], BO_NURSE)->assertSessionHas('message.kind', 'done');
    expect(($this->look)($id)['answers'])->toMatchArray(['by' => 'The patient, by phone, written down by Zodwa', 'staff' => true])->and(($this->look)($id)['state']['times'])->toBeTrue();
});

describe('the messages', function (): void {
    it('come once at the beginning and once before the first hour without food, and name no operation', function (): void {
        ($this->ahead)();
        ($this->clock)('2027-09-06 11:00');
        ($this->clock)('2027-09-06 12:00');
        expect(($this->sent)())->toBe(['operation_ahead']);
        // Food ends at 01:00 on Thursday, so 12 hours before is Wednesday 13:00, earlier than 15:00.
        ($this->clock)('2027-09-08 12:00');
        expect(($this->sent)())->toHaveCount(1);
        ($this->clock)('2027-09-08 13:00');
        ($this->clock)('2027-09-08 14:00');
        expect(($this->sent)())->toBe(['operation_ahead', 'operation_soon']);
        $words = ($this->in)(fn (): string => (string) json_encode(CentreMessage::query()->where('template', 'like', 'operation_%')->pluck('values')));
        expect($words)->not->toContain('Knee')->not->toContain('secret');
    });

    it('come again when the time changes', function (): void {
        [, , $id] = ($this->ahead)();
        ($this->clock)('2027-09-08 13:00');
        // So late that the first message is the reminder too.
        expect(($this->sent)())->toBe(['operation_ahead']);
        ($this->do)("/{$id}/time", ['at' => '2027-09-10 09:00'], BO_NURSE);
        ($this->clock)('2027-09-08 14:00');
        ($this->clock)('2027-09-09 13:00');
        expect(($this->sent)())->toBe(['operation_ahead', 'operation_changed', 'operation_soon']);
    });

    it('stop when the operation is taken off', function (): void {
        [, , $id] = ($this->ahead)();
        ($this->do)("/{$id}/off", [], BO_NURSE)->assertSessionHas('message.kind', 'done');
        ($this->clock)('2027-09-08 13:00');
        expect(($this->sent)())->toBe([])->and(($this->mine)())->toBe([]);
    });
});

it('counts the hours right in a night when the clock is changed', function (): void {
    // South Africa has no such night. Another country can.
    $sheet = ($this->signed)();
    $o = new Operation(['at' => new DateTimeImmutable('2027-03-28 09:00', new DateTimeZone('Europe/Berlin'))]);
    $stops = ($this->in)(fn (): array => app(BeforePages::class)->stops($o, OperationSheet::query()->findOrFail($sheet), Country::of('ZA')));
    expect($o->at->getTimestamp() - $stops[0]['stamp'])->toBe(8 * 3600);
});

it('gives everything back in "my data", and works in the app as on the website', function (): void {
    ($this->ahead)();
    $this->row = ($this->mine)()[0];
    ($this->say)('answers', ['answers' => $this->good]);
    $account = Account::forPhone(Phone::from(BO_PATIENT));
    expect(app(MyData::class)->collect($account)['before_an_operation'][0]['answers'][2])->toBe(['question' => 'Who takes you home?', 'answer' => 'My son']);
});

it('keeps what was said', function (): void {
    ($this->ahead)();
    $this->row = ($this->mine)()[0];
    ($this->say)('ask', ['words' => 'A question']);
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => OperationLine::query()->update(['kind' => 'no']))))->toThrow(QueryException::class);
    expect(($this->in)(fn (): bool => app(BeforeDesk::class)->on($this->centre)))->toBeTrue();
});

it('shows nothing of another hospital', function (): void {
    [, $sheet, $id] = ($this->ahead)();
    $other = openCentre('Far away', '0821890099', 'hospital');
    app(CentreContext::class)->run($other->id, function (): void {
        app(Team::class)->invite(Phone::from('0821890098'), 'Other', ['surgeon'], StaffMember::query()->sole());
        StaffMember::query()->update(['status' => 'active']);
    });
    $there = fn () => at($this, '0821890098', $other)->from('/centre');
    expect($there()->get('/centre/operations')->assertOk()->viewData('page')['props']['board'])->toMatchArray(['rows' => [], 'sheets' => [], 'free' => []]);
    $there()->get("/centre/operations/{$id}")->assertNotFound();
    $there()->post("/centre/operations/sheets/{$sheet}/off")->assertNotFound();
});
