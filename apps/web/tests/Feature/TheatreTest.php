<?php

declare(strict_types=1);

use App\BeforeOperation\BeforeDesk;
use App\BeforeOperation\SheetDesk;
use App\Booking\CareLink;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\FirstHour\Arrival;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Privacy\MyData;
use App\Tenancy\CentreContext;
use App\Theatre\TheatreCase;
use App\Theatre\TheatreForm;
use App\Theatre\TheatreLine;
use App\Updates\Update;
use App\Wards\Stay;
use App\Wards\StayPlan;
use App\Wards\Ward;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const TH_OWNER = '0821900001';
const TH_SURGEON = '0821900002';
const TH_SLEEP = '0821900003';
const TH_NURSE = '0821900004';
const TH_CLERK = '0821900005';
const TH_WARD = '0821900006';
const TH_PATIENT = '0821900007';

beforeEach(function (): void {
    // Thursday at eight.
    $this->travelTo(new DateTimeImmutable('2027-09-09 08:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', TH_OWNER, 'hospital');

    foreach (['wards', 'stay-ahead', 'before-operation', 'theatre'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([['0821900008', 'Dr Naidoo', 'surgeon'], [TH_SURGEON, 'Dr Moloi', 'surgeon'], [TH_SLEEP, 'Dr Pillay', 'anaesthetist'], [TH_NURSE, 'Zodwa', 'theatre-nurse'], [TH_CLERK, 'Busi', 'admissions-clerk'], [TH_WARD, 'Lindiwe', 'ward-nurse']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        Ward::create(['name' => 'Ward A']);
    });
    $this->key = fn (): string => (string) str()->uuid();
    $this->staff = fn (string $name): string => ($this->in)(fn (): string => StaffMember::query()->get()->firstOrFail('name', $name)->id);
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/theatre');
    $this->do = fn (string $path, array $data = [], string $by = TH_SURGEON): TestResponse => ($this->as)($by)->post("/centre/theatre{$path}", $data);
    $this->step = fn (string $step, array $data = [], string $by = TH_SURGEON): TestResponse => ($this->do)("/{$this->case}/{$step}", ['version' => ($this->file)()['version'], 'key' => ($this->key)(), ...$data], $by);
    $this->person = fn (string $born = '1983-02-25'): string => ($this->in)(fn (): string => app(PatientBook::class)->register(new PatientDetails(($n = Patient::query()->count()) === 0 ? 'Nomvula' : 'Zanele', $n === 0 ? 'Sibiya' : 'Mokoena', $born, 'female', 'none', null, (string) Phone::from(TH_PATIENT), 'cash', null, 'yes'), [], 40, StaffMember::query()->oldest()->orderBy('id')->firstOrFail())->id);
    $this->stay = function (string $born = '1983-02-25'): string {
        $id = ($this->person)($born);

        return ($this->in)(fn (): string => Stay::create(['number' => (int) Stay::query()->max('number') + 1, 'patient_id' => $id, 'state' => 'in', 'why' => 'x', 'asked_by' => StaffMember::query()->firstOrFail()->id, 'asked_at' => now(), 'in_at' => now(), 'key' => ($this->key)()])->id);
    };
    $this->begin = function (array $more = [], ?string $who = null): string {
        $key = ($this->key)();
        ($this->do)('', ['from' => 'stay', 'who' => $who ?? ($this->stay)(), 'what' => 'Knee', 'side' => 'left', 'waits' => true, 'at' => '2027-09-09 10:00', 'surgeon' => ($this->staff)('Dr Moloi'), 'key' => $key, ...$more])->assertSessionHasNoErrors()->assertSessionHas('message.kind', 'done');

        return $this->case = ($this->in)(fn (): string => TheatreCase::query()->where('key', $key)->sole()->id);
    };
    $this->file = fn (string $by = TH_NURSE): array => ($this->as)($by)->get("/centre/theatre/{$this->case}")->assertOk()->viewData('page')['props']['file'];
    $line = fn (string $w, bool $want = true, bool $na = false): array => ['words' => $w, 'want' => $want, 'na' => $na];
    $this->forms = function () use ($line): void {
        ($this->do)('/forms', ['kind' => 'check', 'moments' => ['sleep' => [$line('Name said?'), $line('Side said?', na: true)], 'cut' => [$line('All here?'), $line('Risk seen?', false)], 'leave' => [$line('Counted?')]]], TH_SLEEP)->assertSessionHasNoErrors();
        ($this->do)('/forms', ['kind' => 'consent', 'lang' => 'en', 'words' => 'A doctor has talked with me and I agree.'], TH_SLEEP)->assertSessionHasNoErrors();
        foreach (($this->in)(fn (): array => TheatreForm::query()->whereNull('signed_at')->whereNull('off_at')->pluck('id')->all()) as $id) {
            ($this->do)("/forms/{$id}/sign", ['read' => true])->assertSessionHas('message.kind', 'done');
        }
    };
    $this->form = fn (string $kind, string $lang = 'en'): string => ($this->in)(fn (): string => TheatreForm::query()->where(['kind' => $kind, 'lang' => $lang])->whereNotNull('signed_at')->whereNull('off_at')->sole()->id);
    $this->lines = [[[10, 10], [20, 20], [30, 10], [40, 20], [50, 10], [60, 20], [70, 10], [80, 20], [90, 10]]];
    $this->yes = fn (array $more = [], string $by = TH_SURGEON): TestResponse => ($this->step)('yes', ['talked' => true, 'who' => 'patient', 'lang' => 'en', 'way' => 'screen', 'form' => ($this->form)('consent'), 'lines' => $this->lines, ...$more], $by);
    $this->mark = fn (string $side = 'left'): TestResponse => ($this->step)('mark', ['marks' => true, 'side' => $side, 'words' => 'An arrow', 'awake' => true]);
    $this->good = ['sleep' => ['1' => 'yes', '2' => 'na'], 'cut' => ['1' => 'yes', '2' => 'no'], 'leave' => ['1' => 'yes']];
    $this->check = fn (string $moment, array $more = []): TestResponse => ($this->step)("check/{$moment}", ['form' => ($this->form)('check'), 'answers' => $this->good[$moment], 'words' => [], 'people' => 'Zodwa, Dr Moloi', ...$more], TH_NURSE);
    $this->fields = ['done' => 'a', 'found' => 'b', 'team' => 'c', 'times' => 'd', 'problems' => 'none', 'left' => 'nothing', 'after' => 'e'];
    $this->ready = function (): void {
        ($this->forms)();
        ($this->begin)();
        ($this->yes)()->assertSessionHasNoErrors()->assertSessionHas('message.kind', 'done');
        ($this->mark)()->assertSessionHas('message.kind', 'done');
    };
});

it('is not there when it is off, and each step belongs to somebody', function (): void {
    ($this->forms)();
    ($this->begin)();
    ($this->as)(TH_CLERK)->get('/centre/theatre')->assertForbidden();
    ($this->as)(TH_OWNER)->get('/centre/theatre')->assertForbidden();
    // The ward reads. It does not take a yes, check, or write a note.
    ($this->file)(TH_WARD);
    ($this->yes)(by: TH_WARD)->assertForbidden();
    ($this->yes)(by: TH_NURSE)->assertForbidden();
    ($this->step)('mark', [], TH_SLEEP)->assertForbidden();
    ($this->step)('check/sleep', [], TH_WARD)->assertForbidden();
    ($this->step)('note', ['sign' => true], TH_NURSE)->assertForbidden();
    ($this->step)('check/other', [], TH_NURSE)->assertNotFound();
    Update::query()->where('key', 'theatre')->delete();
    ($this->as)(TH_SURGEON)->get('/centre/theatre')->assertNotFound();
});

it('uses only words that another doctor has signed', function (): void {
    ($this->begin)();
    ($this->do)('/forms', ['kind' => 'check', 'moments' => ['sleep' => [['words' => 'Name?', 'want' => true, 'na' => false]], 'cut' => [], 'leave' => []]])->assertSessionHasErrors('moments.cut');
    ($this->do)('/forms', ['kind' => 'consent', 'lang' => 'en', 'words' => 'A doctor has talked with me and I agree.'])->assertSessionHas('message.kind', 'done');
    $id = ($this->in)(fn (): string => TheatreForm::query()->sole()->id);
    ($this->do)("/forms/{$id}/sign", ['read' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->do)("/forms/{$id}/sign", ['read' => true], TH_NURSE)->assertForbidden();
    expect(($this->file)()['consents'])->toBe([]);
    ($this->step)('yes', ['talked' => true, 'who' => 'patient', 'lang' => 'en', 'way' => 'screen', 'form' => $id, 'lines' => $this->lines])->assertSessionHas('message.kind', 'stopped');
    ($this->do)("/forms/{$id}/sign", ['read' => true], TH_SLEEP)->assertSessionHas('message.kind', 'done');
    expect(($this->file)()['consents'][0]['lang'])->toBe('en');
    // Nobody changes signed words, and a new version takes the place of the old one.
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => TheatreForm::query()->update(['signed_at' => now()->addDay()]))))->toThrow(QueryException::class);
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => TheatreForm::query()->update(['body' => '{}']))))->toThrow(QueryException::class);
    ($this->do)('/forms', ['kind' => 'consent', 'lang' => 'en', 'words' => 'New words that somebody reads.']);
    expect(($this->file)()['consents'][0]['id'])->toBe($id);
});

describe('the yes', function (): void {
    it('needs a talk, a person and a signature', function (): void {
        ($this->forms)();
        ($this->begin)();
        ($this->yes)(['talked' => false])->assertSessionHasErrors('talked');
        ($this->yes)(['lines' => [[[1, 1], [2, 2]]]])->assertSessionHas('message.kind', 'stopped');
        ($this->yes)(['who' => 'other'])->assertSessionHasErrors(['name', 'relation', 'why']);
        ($this->yes)(['way' => 'paper'])->assertSessionHasErrors('where');
        ($this->yes)(['lang' => 'zu'])->assertSessionHas('message.kind', 'stopped');
        expect(($this->file)()['said'])->toBe('none');
        ($this->yes)(['lang' => 'zu', 'way' => 'paper', 'where' => 'Folder 3', 'helper' => 'Sister Khumalo'])->assertSessionHas('message.kind', 'done');
        expect(($this->file)())->toMatchArray(['said' => 'yes'])->and(($this->file)()['yes'])->toMatchArray(['name' => 'Nomvula Sibiya', 'langTitle' => 'isiZulu', 'helper' => 'Sister Khumalo', 'words' => null]);
    });

    it('counts only for exactly this operation and side', function (): void {
        ($this->ready)();
        $version = ($this->file)()['version'];
        $plan = ['what' => 'Knee', 'side' => 'left', 'surgeon' => ($this->staff)('Dr Moloi')];
        // Another time: the yes stays.
        ($this->do)("/{$this->case}", [...$plan, 'at' => '2027-09-09 12:00', 'key' => ($this->key)()]);
        expect(($this->file)())->toMatchArray(['said' => 'yes', 'marked' => 'done', 'version' => $version]);
        ($this->do)("/{$this->case}", [...$plan, 'side' => 'right', 'key' => ($this->key)()])->assertSessionHas('message.kind', 'done');
        expect(($this->file)())->toMatchArray(['said' => 'old', 'marked' => 'old', 'version' => $version + 1]);
        // A page that was open before the change.
        ($this->yes)(['version' => $version])->assertSessionHas('message.kind', 'stopped');
        ($this->check)('sleep');
        ($this->check)('cut')->assertSessionHas('message.kind', 'stopped');
    });

    it('is gone when somebody says no, and nobody goes around a no', function (): void {
        ($this->ready)();
        ($this->step)('back', ['by' => 'Nomvula', 'words' => 'I am afraid'], TH_WARD)->assertSessionHas('message.kind', 'done');
        expect(($this->file)())->toMatchArray(['said' => 'back'])->and(($this->file)()['back']['words'])->toBe('I am afraid');
        ($this->step)('without', ['why' => 'It is dangerous to wait', 'second' => 'Dr Pillay'])->assertSessionHas('message.kind', 'stopped');
        ($this->check)('sleep');
        ($this->check)('cut')->assertSessionHas('message.kind', 'stopped');
        ($this->yes)()->assertSessionHas('message.kind', 'done');
        expect(($this->file)()['said'])->toBe('yes');
    });

    it('is not signed by a young child, and says who was beside an older one', function (): void {
        ($this->forms)();
        ($this->begin)(who: ($this->stay)('2018-01-01'));
        ($this->yes)()->assertSessionHas('message.kind', 'stopped');
        ($this->yes)(['who' => 'parent', 'name' => 'Thandi Sibiya'])->assertSessionHas('message.kind', 'done');
        expect(($this->file)())->toMatchArray(['child' => true, 'said' => 'yes']);
        ($this->begin)(who: ($this->stay)('2013-01-02'));
        ($this->yes)(['beside' => 'Thandi Sibiya'])->assertSessionHas('message.kind', 'done');
        expect(($this->file)()['yes']['beside'])->toBe('Thandi Sibiya');
    });
});

describe('with what was said at home', function (): void {
    beforeEach(function (): void {
        ($this->forms)();
        $patient = ($this->person)();
        [$this->operation, $this->sheet] = ($this->in)(function () use ($patient): array {
            $all = StaffMember::query()->get();
            [$a, $b] = [$all->firstOrFail('name', 'Dr Moloi'), $all->firstOrFail('name', 'Dr Pillay')];
            $sheet = app(SheetDesk::class)->save(null, 'Knee', ['parts' => [['key' => 'what', 'title' => 'What', 'words' => 'x']], 'questions' => [], 'stops' => []], $b);
            app(SheetDesk::class)->sign($sheet->id, $a);
            $plan = StayPlan::create(['patient_id' => $patient, 'day' => '2027-09-12', 'why' => 'x', 'made_by' => $a->id, 'key' => ($this->key)()]);

            return [app(BeforeDesk::class)->begin($plan->id, $sheet->id, '2027-09-12 09:00', $this->centre, $a)->id, $sheet->id];
        });
        $person = Account::forPhone(Phone::from(TH_PATIENT))->people()->create(['first_name' => 'Nomvula', 'last_name' => 'Sibiya', 'birth_date' => '1983-02-25', 'relation' => 'self']);
        $this->link = CareLink::create(['person_id' => $person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $patient, 'checked_at' => now(), 'sees_all' => true])->id;
        $this->home = fn (string $kind, array $more = []): TestResponse => at($this, TH_PATIENT)->from('/me')->post("/me/stay/{$this->link}/operation/{$this->operation}/{$kind}", ['sheet' => $this->sheet, 'key' => ($this->key)(), ...$more])->assertSessionHasNoErrors();
        $this->mine = fn (): ?array => at($this, TH_PATIENT)->get('/me/stay/operation')->assertOk()->viewData('page')['props']['page']['rows'][0]['yes'];
        ($this->begin)(['from' => 'operation', 'at' => null], $this->operation);
    });

    it('never takes reading at home for a yes, and gives the patient a copy of the real one', function (): void {
        ($this->home)('read', ['lang' => 'en']);
        expect(($this->file)())->toMatchArray(['said' => 'none', 'at' => '2027-09-12 09:00', 'day' => '2027-09-12'])->and(($this->file)()['home']['read'])->toBe('English')->and(($this->mine)())->toBeNull();
        ($this->yes)()->assertSessionHas('message.kind', 'done');
        expect(($this->mine)())->toMatchArray(['what' => 'Knee', 'side' => 'Left', 'doctor' => 'Dr Moloi', 'counts' => true, 'words' => 'A doctor has talked with me and I agree.']);
        expect(app(MyData::class)->collect(Account::forPhone(Phone::from(TH_PATIENT)))['operations'][0])->toMatchArray(['operation' => 'Knee', 'side' => 'Left', 'surgeon' => 'Dr Moloi', 'note_signed' => null]);
    });

    it('a no at home takes the yes away at once, also when the person prepares again', function (): void {
        ($this->yes)();
        $this->travel(1)->minutes();
        ($this->home)('no', ['words' => 'Not now']);
        expect(($this->file)())->toMatchArray(['said' => 'back'])->and(($this->file)()['home'])->toMatchArray(['no' => true, 'words' => 'Not now'])->and(($this->mine)()['counts'])->toBeFalse();
        $this->travel(1)->minutes();
        ($this->home)('again');
        expect(($this->file)()['said'])->toBe('none');
        $this->travel(1)->minutes();
        ($this->yes)();
        expect(($this->file)()['said'])->toBe('yes')->and(($this->mine)()['counts'])->toBeTrue();
        // One operation stands on the list once.
        ($this->do)('', ['from' => 'operation', 'who' => $this->operation, 'what' => 'Knee', 'side' => 'left', 'waits' => true, 'surgeon' => ($this->staff)('Dr Moloi'), 'key' => ($this->key)()])->assertSessionHas('message.kind', 'stopped');
    });
});

it('stops when the mark is not on the side that is planned', function (): void {
    ($this->forms)();
    ($this->begin)();
    ($this->mark)('right')->assertSessionHas('message.kind', 'stopped');
    expect(($this->file)()['marked'])->toBe('none');
    ($this->step)('mark', ['marks' => false, 'words' => ''])->assertSessionHasErrors('words');
    ($this->step)('mark', ['marks' => false, 'words' => 'No skin there'])->assertSessionHas('message.kind', 'done');
    expect(($this->file)()['marked'])->toBe('without');
});

describe('the check', function (): void {
    it('goes in its order, and wants an answer to every line from two people', function (): void {
        ($this->ready)();
        ($this->check)('cut')->assertSessionHas('message.kind', 'stopped');
        ($this->check)('sleep', ['answers' => ['1' => 'yes']])->assertSessionHas('message.kind', 'stopped');
        ($this->check)('sleep', ['answers' => ['1' => 'na', '2' => 'na']])->assertSessionHas('message.kind', 'stopped');
        ($this->check)('sleep', ['people' => 'Zodwa'])->assertSessionHasErrors('people');
        ($this->check)('sleep')->assertSessionHas('message.title', 'The check is done');
        // "No" is right for some lines.
        ($this->check)('cut')->assertSessionHas('message.title', 'The check is done');
        ($this->check)('leave')->assertSessionHas('message.title', 'The check is done');
        expect(($this->file)()['checks'])->toBe(['done', 'done', 'done']);
    });

    it('stays open when something is wrong, until it is read again or somebody says why it goes on', function (): void {
        ($this->ready)();
        ($this->check)('sleep', ['answers' => ['1' => 'no', '2' => 'yes']])->assertSessionHas('message.kind', 'stopped');
        ($this->check)('sleep', ['answers' => ['1' => 'no', '2' => 'yes'], 'words' => ['1' => 'Another name on the band']])->assertSessionHas('message.title', 'Written down, and something is wrong')->assertSessionHas('message.kind', 'stopped');
        expect(($this->file)()['moments'][0]['last']['lines'][0])->toMatchArray(['bad' => true, 'note' => 'Another name on the band']);
        ($this->check)('cut')->assertSessionHas('message.kind', 'stopped');
        ($this->check)('sleep');
        ($this->step)('on/cut', ['why' => ''], TH_NURSE)->assertSessionHasErrors('why');
        ($this->step)('on/cut', ['why' => 'The heart stopped'], TH_NURSE)->assertSessionHas('message.kind', 'done');
        expect(($this->file)()['checks'])->toBe(['done', 'on', 'none']);
    });

    it('says when it was typed in later, and does not count that as in time', function (): void {
        ($this->ready)();
        ($this->check)('sleep', ['at' => '2027-09-09 09:00'])->assertSessionHas('message.kind', 'stopped');
        ($this->check)('sleep', ['at' => '2027-09-09 07:00'])->assertSessionHas('message.kind', 'done');
        expect(($this->file)()['moments'][0])->toMatchArray(['state' => 'late'])->and(($this->file)()['moments'][0]['last'])->toMatchArray(['at' => '2027-09-09 07:00', 'written' => '2027-09-09 08:00']);
        ($this->check)('cut');
        ($this->check)('leave');
        $chart = ($this->as)(TH_NURSE)->get('/centre/theatre')->viewData('page')['props']['board']['chart'];
        expect([array_sum($chart['full']), array_sum($chart['part'])])->toBe([0, 1]);
    });

    it('does not use an old version', function (): void {
        ($this->ready)();
        $old = ($this->form)('check');
        ($this->forms)();
        ($this->check)('sleep', ['form' => $old])->assertSessionHas('message.kind', 'stopped');
    });
});

it('never holds up an emergency, also for somebody without a name', function (): void {
    $arrival = ($this->in)(fn (): string => Arrival::create(['key' => ($this->key)(), 'number' => 1, 'who' => ['name' => '', 'age' => '40', 'sex' => 'male'], 'what' => 'x', 'way' => 'ambulance', 'came_at' => now(), 'made_by' => ($s = StaffMember::query()->firstOrFail()->id), 'with_id' => $s, 'unnamed' => true])->id);
    ($this->do)('', ['from' => 'arrival', 'who' => $arrival, 'what' => 'Belly', 'side' => 'none', 'waits' => false, 'surgeon' => ($this->staff)('Dr Moloi'), 'key' => ($this->key)()])->assertSessionHasErrors('urgent');
    // Nothing is signed in this hospital yet, and there is no file.
    ($this->begin)(['from' => 'arrival', 'waits' => false, 'urgent' => 'Bleeds inside', 'side' => 'none', 'at' => null], $arrival);
    expect(($this->file)())->toMatchArray(['name' => 'Unknown man or boy', 'patient' => null, 'urgent' => 'Bleeds inside']);
    ($this->step)('without', ['why' => 'Does not wake up and dies without it', 'second' => 'Dr Pillay'])->assertSessionHas('message.kind', 'done');

    foreach (['sleep', 'cut', 'leave'] as $m) {
        ($this->step)("on/{$m}", ['why' => 'No time'], TH_NURSE)->assertSessionHas('message.kind', 'done');
    }

    ($this->step)('note', ['sign' => true, 'side' => 'none', 'fields' => $this->fields])->assertSessionHasNoErrors()->assertSessionHas('message.title', 'Signed');
    expect(($this->file)())->toMatchArray(['said' => 'without', 'checks' => ['on', 'on', 'on'], 'written' => 'signed']);
});

describe('the note', function (): void {
    it('needs every field and the side by hand', function (): void {
        ($this->ready)();
        ($this->step)('note', ['sign' => false, 'fields' => ['done' => 'First words']], TH_NURSE)->assertSessionHas('message.title', 'Saved, not signed');
        expect(($this->file)()['note'])->toMatchArray(['kind' => 'note', 'side' => '', 'staff' => 'Zodwa']);
        ($this->step)('note', ['sign' => true, 'fields' => $this->fields])->assertSessionHasErrors('side');
        ($this->step)('note', ['sign' => true, 'side' => 'left', 'fields' => ['done' => 'x']])->assertSessionHasErrors(['fields.problems', 'fields.left', 'fields.after']);
        // The other side: only with words.
        ($this->step)('note', ['sign' => true, 'side' => 'right', 'fields' => $this->fields])->assertSessionHas('message.kind', 'stopped');
        ($this->step)('note', ['sign' => true, 'side' => 'left', 'fields' => $this->fields], '0821900008')->assertSessionHas('message.kind', 'stopped');
        // An anaesthetist does not operate, and somebody else does not sign.
        ($this->do)("/{$this->case}", ['what' => 'Knee', 'side' => 'left', 'surgeon' => ($this->staff)('Dr Pillay'), 'key' => ($this->key)()])->assertSessionHas('message.kind', 'stopped');
        ($this->step)('note', ['sign' => true, 'side' => 'left', 'fields' => $this->fields])->assertSessionHas('message.title', 'Signed');
        ($this->step)('note', ['sign' => false, 'fields' => ['done' => 'Other']])->assertSessionHas('message.kind', 'stopped');
        ($this->step)('added', ['words' => 'The sample went out at noon'], TH_NURSE)->assertSessionHas('message.kind', 'done');
        $file = ($this->file)(TH_WARD);
        expect($file['note']['fields']['done'])->toBe('a')->and($file['added'][0])->toMatchArray(['words' => 'The sample went out at noon', 'by' => 'Zodwa'])->and($file['open'])->toBeFalse();
        expect(fn () => ($this->in)(fn () => DB::transaction(fn () => TheatreCase::query()->update(['side' => 'right']))))->toThrow(QueryException::class);
    });

    it('waits on the menu of the surgeon', function (): void {
        ($this->ready)();
        foreach (['sleep', 'cut', 'leave'] as $m) {
            ($this->check)($m);
        }
        $menu = fn (string $who): ?int => ($this->as)($who)->get('/centre/theatre')->viewData('page')['props']['theatre'];
        expect($menu(TH_SURGEON))->toBe(1)->and($menu(TH_NURSE))->toBe(0);
    });
});

it('is taken off only before it has begun', function (): void {
    ($this->ready)();
    ($this->do)("/{$this->case}/off", ['words' => ''])->assertSessionHasErrors('words');
    ($this->check)('sleep');
    ($this->check)('cut');
    ($this->do)("/{$this->case}/off", ['words' => 'Stopped'])->assertSessionHas('message.kind', 'stopped');
    ($this->begin)();
    ($this->do)("/{$this->case}/off", ['words' => 'Has a fever'])->assertSessionHas('message.kind', 'done');
    expect(($this->file)()['off'])->toBe('Has a fever');
});

it('keeps every line locked, and nobody changes one', function (): void {
    ($this->ready)();
    expect(DB::table('theatre_lines')->count())->toBe(0);
    ($this->in)(function (): void {
        expect((string) DB::table('theatre_lines')->pluck('body')->implode(' '))->not->toContain('Nomvula')->and((string) DB::table('theatre_cases')->value('what'))->not->toContain('Knee');
    });
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => TheatreLine::query()->update(['kind' => 'yes']))))->toThrow(QueryException::class);
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => TheatreLine::query()->delete())))->toThrow(QueryException::class);
});

it('counts a double tap once', function (): void {
    ($this->ready)();
    $key = ($this->key)();
    ($this->check)('sleep', ['key' => $key]);
    ($this->check)('sleep', ['key' => $key])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): int => TheatreLine::query()->where('moment', 'sleep')->count()))->toBe(1);
});
