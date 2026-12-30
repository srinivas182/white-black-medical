<?php

declare(strict_types=1);

use App\BeforeOperation\Operation;
use App\BeforeOperation\OperationSheet;
use App\Booking\CareLink;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Privacy\MyData;
use App\Shelf\ShelfBook;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfStock;
use App\Staff\StaffLeave;
use App\Tenancy\CentreContext;
use App\Theatre\TheatreCase;
use App\TheatreCount\CountList;
use App\TheatreCount\Sample;
use App\TheatrePlan\TheatrePlace;
use App\TheatrePlan\TheatreSlot;
use App\Updates\Update;
use App\Wards\Stay;
use App\Wards\StayPlan;
use App\Wards\Ward;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const TC_OWNER = '0822210001';
const TC_SURGEON = '0822210002';
const TC_NURSE = '0822210003';
const TC_BOSS = '0822210004';
const TC_WARD = '0822210005';
const TC_DESK = '0822210006';
const TC_PATIENT = '0822210007';
const TC_OTHER = '0822210008';
const TC_SLEEP = '0822210009';

beforeEach(function (): void {
    // Thursday at ten.
    $this->travelTo(new DateTimeImmutable('2027-09-09 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', TC_OWNER, 'hospital');

    foreach (['shelf', 'wards', 'stay-ahead', 'admissions', 'before-operation', 'theatre', 'theatre-stock', 'theatre-count', 'theatre-plan'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $this->key = fn (): string => (string) str()->uuid();
    $this->ids = ($this->in)(function (): array {
        $owner = StaffMember::query()->sole();

        foreach ([[TC_SURGEON, 'Dr Moloi', 'surgeon'], [TC_SLEEP, 'Dr Pillay', 'anaesthetist'], [TC_NURSE, 'Zodwa', 'theatre-nurse'], [TC_BOSS, 'Lerato', 'theatre-manager'], [TC_WARD, 'Lindiwe', 'ward-nurse'], [TC_DESK, 'Sam', 'receptionist']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $ward = Ward::create(['name' => 'Ward A'])->id;
        $stay = function (string $first, string $phone, int $number) use ($owner, $ward): array {
            $id = app(PatientBook::class)->register(new PatientDetails($first, 'Sibiya', '1983-02-25', 'female', 'none', null, (string) Phone::from($phone), 'cash', null, 'yes'), [], 40, $owner)->id;

            return [$id, Stay::create(['number' => $number, 'patient_id' => $id, 'why' => 'x', 'state' => 'in', 'ward_id' => $ward, 'asked_by' => $owner->id, 'asked_at' => now()->subDay(), 'in_at' => now()->subDay(), 'key' => ($this->key)()])->id];
        };
        [$this->patient, $this->stay] = $stay('Nomvula', TC_PATIENT, 7);
        [, $this->stay2] = $stay('Thandi', TC_OTHER, 8);

        return StaffMember::query()->get()->pluck('id', 'name')->all();
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/theatre');
    $this->begin = function (string $stay, ?string $urgent = null): string {
        $key = ($this->key)();
        ($this->as)(TC_SURGEON)->post('/centre/theatre', ['from' => 'stay', 'who' => $stay, 'what' => 'Knee', 'side' => 'left', 'waits' => $urgent === null, 'urgent' => $urgent, 'at' => '2027-09-09 11:00', 'surgeon' => $this->ids['Dr Moloi'], 'key' => $key])->assertSessionHasNoErrors();

        return ($this->in)(fn (): string => TheatreCase::query()->where('key', $key)->sole()->id);
    };
    $this->case = ($this->begin)($this->stay);
    $this->post = fn (string $what, array $more = [], string $by = TC_NURSE): TestResponse => ($this->as)($by)->post("/centre/theatre/{$this->case}/{$what}", ['key' => ($this->key)(), ...$more]);
    $this->signList = function (): void {
        ($this->as)(TC_NURSE)->post('/centre/theatre/counts', ['items' => ['Swabs', 'Needles'], 'times' => [['words' => 'First', 'last' => false], ['words' => 'Skin', 'last' => true]]])->assertSessionHas('message.kind', 'done');
        $id = ($this->in)(fn (): string => CountList::query()->whereNull('off_at')->whereNull('signed_at')->sole()->id);
        ($this->as)(TC_BOSS)->post("/centre/theatre/counts/{$id}/sign", ['read' => true])->assertSessionHas('message.kind', 'done');
    };
    $this->put = fn (array $items, array $more = []): TestResponse => ($this->post)('count/in', ['items' => array_map(fn (string $n): array => ['name' => $n, 'n' => $items[$n]], array_keys($items)), 'second' => $this->ids['Dr Pillay'], ...$more]);
    $this->count = fn (array $found, string $time = 'Skin', array $more = []): TestResponse => ($this->post)('count', ['time' => $time, 'found' => array_map(fn (string $n): array => ['name' => $n, 'n' => $found[$n]], array_keys($found)), 'second' => $this->ids['Dr Pillay'], ...$more]);
    $this->file = fn (?string $case = null, string $by = TC_NURSE): array => ($this->as)($by)->get('/centre/theatre/'.($case ?? $this->case).'/count')->assertOk()->viewData('page')['props']['file'];
    $this->sign = function (): TestResponse {
        foreach (['sleep', 'cut', 'leave'] as $m) {
            ($this->post)("on/{$m}", ['why' => 'No time']);
        }

        return ($this->post)('note', ['sign' => true, 'side' => 'left', 'fields' => ['done' => 'a', 'found' => 'b', 'team' => 'c', 'times' => 'd', 'problems' => 'none', 'left' => 'none', 'after' => 'e']], TC_SURGEON);
    };
    $this->closed = fn (): bool => ($this->in)(fn (): bool => TheatreCase::query()->findOrFail($this->case)->closed_at !== null);
});

describe('the list of the hospital', function (): void {
    it('is empty, written by one and signed by another', function (): void {
        expect(($this->file)()['list'])->toBeNull();
        $save = fn (array $items, array $times): TestResponse => ($this->as)(TC_BOSS)->post('/centre/theatre/counts', ['items' => $items, 'times' => $times]);
        $save(['Swabs', 'swabs'], [['words' => 'Skin', 'last' => true]])->assertSessionHasErrors('items');
        $save(['Swabs'], [['words' => 'Skin', 'last' => false]])->assertSessionHasErrors('times');
        $save(['Swabs'], [['words' => 'Skin', 'last' => true]])->assertSessionHasNoErrors();
        $id = ($this->in)(fn (): string => CountList::query()->sole()->id);
        ($this->as)(TC_BOSS)->post("/centre/theatre/counts/{$id}/sign", ['read' => true])->assertSessionHas('message.kind', 'stopped');
        ($this->as)(TC_NURSE)->post("/centre/theatre/counts/{$id}/sign", ['read' => true])->assertForbidden();
        ($this->as)(TC_SURGEON)->post("/centre/theatre/counts/{$id}/sign", ['read' => true])->assertSessionHas('message.kind', 'done');
        expect(($this->file)()['list']['items'])->toBe(['Swabs']);
    });
});

describe('the count', function (): void {
    it('cannot close with a missing swab until it is found', function (): void {
        ($this->signList)();
        ($this->put)(['Swabs' => 20, 'Needles' => 4])->assertSessionHas('message.kind', 'done');
        ($this->put)(['swabs' => 10]);
        ($this->post)('samples/none');
        ($this->sign)()->assertSessionHas('message.kind', 'stopped');
        ($this->count)(['Swabs' => 29, 'Needles' => 4])->assertSessionHas('message.title', 'Stop. The count is wrong');
        $file = ($this->file)();
        expect($file['state'])->toBe('wrong')->and($file['off'])->toEqual([['name' => 'Swabs', 'found' => 29, 'want' => 30]]);
        expect(($this->sign)()->getSession()->get('message')['text'])->toContain('The count is wrong. Swabs: 29 counted, 30 put in')->and(($this->closed)())->toBeFalse();
        $board = ($this->as)(TC_NURSE)->get('/centre/theatre')->viewData('page')['props']['board'];
        expect($board['rows'][0]['count'])->toBe('wrong');
        // The patient can always leave the room: that was written down above, in the middle of a wrong count.
        ($this->count)(['Swabs' => 30, 'Needles' => 4])->assertSessionHas('message.kind', 'done');
        ($this->sign)()->assertSessionHas('message.title', 'Signed');
        expect(($this->closed)())->toBeTrue()->and(($this->put)(['Swabs' => 1])->getSession()->get('message')['kind'])->toBe('stopped');
    });

    it('stays wrong for ever when somebody writes what was done', function (): void {
        ($this->signList)();
        ($this->put)(['Swabs' => 5]);
        ($this->post)('samples/none');
        $settle = fn (array $more = []): TestResponse => ($this->post)('count/settle', ['picture' => true, 'words' => 'The picture shows nothing', 'doctor' => $this->ids['Dr Moloi'], ...$more]);
        $settle()->assertSessionHas('message.kind', 'stopped');
        ($this->count)(['Swabs' => 4]);
        ($this->post)('count/without', ['why' => 'No time at all'])->assertSessionHas('message.kind', 'stopped');
        $settle(['words' => 'x'])->assertSessionHasErrors('words');
        $settle(['doctor' => $this->ids['Zodwa']])->assertSessionHas('message.kind', 'stopped');
        $settle()->assertSessionHas('message.kind', 'done');
        expect(($this->file)())->toMatchArray(['state' => 'settled'])->and(($this->file)()['settled']['doctor'])->toBe('Dr Moloi');
        ($this->sign)()->assertSessionHas('message.title', 'Signed');
        $account = Account::forPhone(Phone::from(TC_PATIENT));
        $person = $account->people()->create(['first_name' => 'Nomvula', 'last_name' => 'Sibiya', 'birth_date' => '1983-02-25', 'relation' => 'self']);
        CareLink::create(['person_id' => $person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $this->patient, 'checked_at' => now(), 'sees_all' => true]);
        app()->forgetScopedInstances();
        expect(app(MyData::class)->collect($account)['operations'][0]['count'])->toContain('The last count was not right. Swabs: 4 counted, 5 put in');
    });

    it('needs a last count after everything that went in', function (): void {
        ($this->signList)();
        ($this->count)(['Swabs' => 1])->assertSessionHas('message.kind', 'stopped');
        ($this->put)(['Swabs' => 5]);
        ($this->count)(['Swabs' => 5], 'First')->assertSessionHas('message.kind', 'done');
        expect(($this->file)()['state'])->toBe('open');
        ($this->count)(['Swabs' => 5]);
        expect(($this->file)()['state'])->toBe('right');
        ($this->put)(['Clip' => 2]);
        expect(($this->file)()['state'])->toBe('open');
        // Whoever has an old page open cannot count without the new thing.
        ($this->count)(['Swabs' => 5])->assertSessionHas('message.kind', 'stopped');
        ($this->count)(['Swabs' => 5, 'Clip' => 3])->assertSessionHas('message.title', 'Stop. The count is wrong');
        $line = collect(($this->file)()['lines'])->first(fn (array $l): bool => $l['words'] === '2 Clip')['id'];
        ($this->post)('count/undo', ['line' => $line, 'words' => 'They were three'])->assertSessionHas('message.kind', 'done');
        ($this->post)('count/undo', ['line' => $line, 'words' => 'Again'])->assertSessionHas('message.kind', 'stopped');
        ($this->put)(['Clip' => 3]);
        ($this->count)(['Swabs' => 5, 'Clip' => 3]);
        expect(($this->file)()['state'])->toBe('right');
    });

    it('needs two people, and counts the same message once', function (): void {
        ($this->signList)();
        ($this->put)(['Swabs' => 5], ['second' => $this->ids['Zodwa']])->assertSessionHasErrors('second');
        ($this->put)(['Swabs' => 5], ['second' => $this->ids['Sam']])->assertSessionHasErrors('second');
        $key = ($this->key)();
        ($this->put)(['Swabs' => 5], ['key' => $key]);
        ($this->put)(['Swabs' => 5], ['key' => $key]);
        ($this->count)(['Swabs' => 5], more: ['second' => null])->assertSessionHasErrors('second');
        expect(($this->file)()['want'])->toEqual([['name' => 'Swabs', 'n' => 5]])->and(($this->file)()['lines'][0]['second'])->toBe('Dr Pillay');
        ($this->post)('count/team', ['goes' => 'Zodwa', 'comes' => 'Lerato'])->assertSessionHas('message.kind', 'done');
        expect(($this->file)()['lines'][0]['words'])->toBe('Zodwa goes, Lerato takes over');
    });

    it('never holds up an emergency, and asks nothing when the hospital uses paper', function (): void {
        // No list, nothing counted: only the question about samples.
        expect(($this->sign)()->getSession()->get('message')['text'])->toContain('taken out for a laboratory');
        ($this->signList)();
        ($this->post)('samples/none');
        expect(($this->sign)()->getSession()->get('message')['text'])->toContain('The last count is missing');
        ($this->post)('count/without', ['why' => 'She was bleeding'])->assertSessionHas('message.kind', 'done');
        Update::query()->where('key', 'theatre-count')->delete();
        app()->forgetScopedInstances();
        ($this->sign)()->assertSessionHas('message.title', 'Signed');
        ($this->as)(TC_NURSE)->get("/centre/theatre/{$this->case}/count")->assertNotFound();
    });
});

describe('samples', function (): void {
    it('stay on the list until the laboratory has them', function (): void {
        $take = fn (array $more = []): TestResponse => ($this->post)('samples', ['what' => 'Skin of the knee', 'side' => 'left', 'second' => $this->ids['Dr Pillay'], ...$more]);
        $take(['side' => 'right'])->assertSessionHasErrors('over');
        $take(['side' => 'right', 'over' => 'Taken to compare'])->assertSessionHas('message.kind', 'done');
        $take()->assertSessionHas('message.kind', 'done');
        ($this->post)('samples/none')->assertSessionHas('message.kind', 'stopped');
        [$one, $two] = ($this->file)()['samples'];
        expect([$one['number'], $one['over'], $two['number'], $two['over']])->toBe([1, 'Taken to compare', 2, null])->and($one['code'])->not->toBe($two['code']);
        $label = ($this->as)(TC_NURSE)->get("/centre/theatre/samples/{$two['id']}/label")->assertOk()->viewData('page')['props']['sample'];
        expect($label)->toMatchArray(['patient' => 'Nomvula Sibiya', 'born' => '1983-02-25', 'side' => 'left', 'all' => 2]);
        $do = fn (string $id, string $what, array $more = []): TestResponse => ($this->as)(TC_NURSE)->post("/centre/theatre/samples/{$id}/{$what}", $more);
        $do($one['id'], 'off', ['words' => 'Twice'])->assertSessionHas('message.kind', 'done');
        $do($two['id'], 'here')->assertSessionHas('message.kind', 'stopped');
        $do($two['id'], 'gone', ['who' => 'Ben', 'to' => 'Town'])->assertSessionHas('message.kind', 'done');
        $do($two['id'], 'off', ['words' => 'Wrong'])->assertSessionHas('message.kind', 'stopped');
        $page = fn (): array => ($this->as)(TC_NURSE)->get('/centre/theatre/samples')->viewData('page')['props']['page'];
        expect($page()['open'])->toHaveCount(1)->and($page()['open'][0]['late'])->toBeFalse();
        $this->travel(25)->hours();
        expect($page()['open'][0]['late'])->toBeTrue()->and(($this->as)(TC_NURSE)->get('/centre/theatre')->viewData('page')['props']['board']['samples'])->toBe(1);
        $do($two['id'], 'here', ['number' => 'T-9'])->assertSessionHas('message.kind', 'done');
        expect($page()['open'])->toBe([])->and($page()['done'][0]['here']['number'])->toBe('T-9');
    });
});

describe('the plan', function (): void {
    beforeEach(function (): void {
        foreach ([['room', 'One', 20], ['room', 'Two', 0], ['tool', 'Camera', 10]] as [$kind, $name, $minutes]) {
            ($this->as)(TC_BOSS)->post('/centre/theatre/plan/places', ['kind' => $kind, 'name' => $name, 'minutes' => $minutes])->assertSessionHas('message.kind', 'done');
        }

        $this->place = ($this->in)(fn (): array => TheatrePlace::query()->pluck('id', 'name')->all());
        $this->plan = fn (string $case, string $room, string $at, array $more = []): TestResponse => ($this->as)(TC_BOSS)->post('/centre/theatre/plan', ['key' => ($this->key)(), 'case' => $case, 'room' => $this->place[$room], 'from' => "2027-09-09 {$at}", 'minutes' => 60, 'team' => [], 'tools' => [], ...$more]);
        $this->day = fn (string $by = TC_BOSS, string $day = '2027-09-09'): array => ($this->as)($by)->get("/centre/theatre/plan?day={$day}")->assertOk()->viewData('page')['props']['plan'];
        $this->clash = fn (TestResponse $r): string => $r->assertSessionHasErrors('clash')->getSession()->get('errors')->first('clash');
    });

    it('says what clashes: room with cleaning, person, tool, and who is away', function (): void {
        $next = ($this->begin)($this->stay2);
        ($this->plan)($this->case, 'One', '11:00', ['tools' => [$this->place['Camera']], 'team' => [$this->ids['Zodwa']]])->assertSessionHas('message.kind', 'done');
        // The surgeon is the same person, so another room does not help.
        expect(($this->clash)(($this->plan)($next, 'Two', '11:30')))->toBe('Dr Moloi is with another patient, 11:00 to 12:00.');
        ($this->as)(TC_SURGEON)->post("/centre/theatre/{$next}", ['what' => 'Knee', 'side' => 'left', 'at' => null, 'surgeon' => $this->ids['Dr Moloi'], 'key' => ($this->key)()]);
        expect(($this->clash)(($this->plan)($next, 'One', '12:10', ['tools' => [$this->place['Camera']]])))->toBe('One is taken: another patient, 11:00 to 12:00.')
            ->and(($this->clash)(($this->plan)($next, 'Two', '12:05', ['tools' => [$this->place['Camera']]])))->toContain('Camera is needed');
        ($this->in)(fn () => StaffLeave::create(['staff_member_id' => $this->ids['Dr Pillay'], 'kind' => 'year', 'first_day' => '2027-09-09', 'last_day' => '2027-09-10', 'state' => 'yes', 'days' => 2, 'asked_by' => $this->ids['Dr Pillay'], 'key' => ($this->key)()]));
        expect(($this->clash)(($this->plan)($next, 'One', '12:20', ['team' => [$this->ids['Dr Pillay']]])))->toBe('Dr Pillay is away on this day.');
        ($this->plan)($next, 'One', '12:20', ['tools' => [$this->place['Camera']]])->assertSessionHas('message.kind', 'done');
        expect(array_column(($this->day)()['rows'], 'clashes'))->toBe([[], []])->and(($this->day)()['waits'])->toBe([]);
        // The first one gets longer: now both say so, and nobody was moved.
        ($this->plan)($this->case, 'One', '11:00', ['minutes' => 90, 'anyway' => 'It takes longer'])->assertSessionHas('message.kind', 'done');
        expect(count(($this->day)()['rows'][1]['clashes']))->toBe(2)->and(($this->day)()['rows'][0]['anyway'])->toBe('It takes longer');
    });

    it('always lets an emergency in, with a reason', function (): void {
        ($this->plan)($this->case, 'One', '11:00');
        $urgent = ($this->begin)($this->stay2, 'Bleeds');
        expect(($this->day)()['waits'][0]['urgent'])->toBeTrue();
        ($this->plan)($urgent, 'One', '11:00')->assertSessionHasErrors('clash');
        ($this->plan)($urgent, 'One', '11:00', ['anyway' => 'It cannot wait'])->assertSessionHas('message.kind', 'done');
        // Still in there after the planned end: the room is not free.
        // Whoever is out of the room makes it free.
        foreach (['room' => '10:10', 'out' => '10:40'] as $m => $t) {
            $this->travelTo(new DateTimeImmutable("2027-09-09 {$t}", new DateTimeZone('Africa/Johannesburg')));
            ($this->as)(TC_NURSE)->post("/centre/theatre/{$urgent}/time", ['moment' => $m, 'key' => ($this->key)()])->assertSessionHas('message.kind', 'done');
            $m === 'room' && $this->travelTo(new DateTimeImmutable('2027-09-09 12:10', new DateTimeZone('Africa/Johannesburg')));
            $m === 'room' && expect(($this->clash)(($this->plan)($this->case, 'One', '12:05', ['minutes' => 30])))->toContain('10:10 to 12:10');
        }

        expect(collect(($this->day)()['rows'])->pluck('clashes', 'id')->all())->toEqual([$this->case => [], $urgent => []])->and(collect(($this->day)()['rows'])->firstWhere('id', $urgent)['state'])->toBe('out');
    });

    it('goes with the time of the operation, and out of the plan it waits again', function (): void {
        ($this->plan)($this->case, 'One', '11:00', ['minutes' => 45]);
        ($this->as)(TC_SURGEON)->post("/centre/theatre/{$this->case}", ['what' => 'Knee', 'side' => 'left', 'at' => '2027-09-09 14:00', 'surgeon' => $this->ids['Dr Moloi'], 'key' => ($this->key)()]);
        expect(($this->day)()['rows'][0])->toMatchArray(['from' => '2027-09-09 14:00', 'till' => '2027-09-09 14:45']);
        ($this->as)(TC_BOSS)->post("/centre/theatre/plan/places/{$this->place['One']}/off")->assertSessionHas('message.kind', 'stopped');
        ($this->as)(TC_BOSS)->post("/centre/theatre/plan/{$this->case}/off")->assertSessionHas('message.kind', 'done');
        expect(($this->day)()['rows'])->toBe([])->and(($this->day)()['waits'])->toHaveCount(1);
        ($this->as)(TC_BOSS)->post("/centre/theatre/plan/places/{$this->place['One']}/off")->assertSessionHas('message.kind', 'done');
        ($this->plan)($this->case, 'One', '11:00')->assertNotFound();
        expect(($this->in)(fn (): int => TheatreSlot::query()->count()))->toBe(2);
    });

    it('tells whoever waits at home, and only when the time is another one', function (): void {
        $case = ($this->in)(function (): string {
            $me = $this->ids['Zodwa'];
            $plan = StayPlan::create(['patient_id' => $this->patient, 'day' => '2027-09-12', 'why' => 'x', 'made_by' => $me, 'key' => ($this->key)()]);
            $sheet = OperationSheet::create(['name' => 'Knee', 'body' => ['parts' => [], 'questions' => [], 'stops' => []], 'made_by' => $me]);
            $o = Operation::create(['plan_id' => $plan->id, 'sheet_id' => $sheet->id, 'at' => '2027-09-12 07:00:00+00', 'made_by' => $me]);

            return TheatreCase::create(['key' => ($this->key)(), 'patient_id' => $this->patient, 'operation_id' => $o->id, 'what' => 'Knee', 'side' => 'left', 'day' => '2027-09-12', 'at' => $o->at, 'surgeon_id' => $this->ids['Dr Moloi'], 'made_by' => $me])->id;
        });
        $tell = fn (): ?string => ($this->in)(fn (): ?string => Operation::query()->sole()->tell);
        ($this->plan)($case, 'One', '', ['from' => '2027-09-12 09:00'])->assertSessionHas('message.kind', 'done');
        expect($tell())->toBeNull();
        expect(($this->plan)($case, 'One', '', ['from' => '2027-09-12 10:30'])->getSession()->get('message')['text'])->toContain('The patient gets a message')->and($tell())->toBe('changed');
        // Before the day of the stay: refused, and nothing is half done.
        ($this->plan)($case, 'One', '', ['from' => '2027-09-11 09:00'])->assertSessionHas('message.kind', 'stopped');
        expect(($this->day)(day: '2027-09-12')['rows'][0]['from'])->toBe('2027-09-12 10:30');
    });

    it('is seen by the ward, and moved only by the theatre', function (): void {
        expect(($this->day)(TC_WARD)['can'])->toBe(['plan' => false, 'places' => false]);
        ($this->as)(TC_WARD)->post('/centre/theatre/plan', [])->assertForbidden();
        ($this->as)(TC_NURSE)->post('/centre/theatre/plan/places', [])->assertForbidden();
        ($this->as)(TC_DESK)->get('/centre/theatre/plan')->assertForbidden();
        ($this->as)(TC_WARD)->post("/centre/theatre/{$this->case}/count", [])->assertForbidden();
        Update::query()->where('key', 'theatre-plan')->delete();
        app()->forgetScopedInstances();
        ($this->as)(TC_BOSS)->get('/centre/theatre/plan')->assertNotFound();
    });
});

it('stops an implant that is made for the other side', function (): void {
    [$item, $stock] = ($this->in)(function (): array {
        $item = ShelfItem::create(['name' => 'Knee', 'strength' => '', 'unit' => 'pieces', 'schedule' => null, 'book' => false, 'least' => 0, 'code' => '02000001000014', 'side' => 'right']);
        app(ShelfBook::class)->put($item, 'Theatre', 'K-1', '2030-01-01', 5, 'Maker', null, ($this->key)(), Country::of($this->centre->country), StaffMember::query()->firstOrFail());

        return [$item->id, ShelfStock::query()->where('item_id', $item->id)->sole()->id];
    });
    ($this->as)(TC_NURSE)->postJson('/centre/theatre/things/look', ['code' => '(01)02000001000014(10)K-1', 'side' => 'left'])->assertJsonPath('thing.state', 'side');
    ($this->as)(TC_NURSE)->postJson('/centre/theatre/things/look', ['code' => '(01)02000001000014(10)K-1', 'side' => 'right'])->assertJsonPath('thing.state', 'good');
    $use = fn (string $over = ''): TestResponse => ($this->post)('used', ['way' => 'stays', 'amount' => 1, 'scanned' => true, 'stock' => $stock, 'over' => $over]);
    expect($use()->getSession()->get('message')['text'])->toContain('This is made for the other side');
    $use('The surgeon wanted it')->assertSessionHas('message.kind', 'done');
});

it('cannot change a count, reads none in the database, and has two people in it', function (): void {
    ($this->signList)();
    ($this->put)(['Swabs' => 5]);
    ($this->post)('samples', ['what' => 'Skin', 'side' => 'left', 'second' => $this->ids['Dr Pillay']]);
    expect(($this->in)(fn (): string => (string) DB::table('theatre_counts')->value('body')))->not->toContain('Swabs')->and(($this->in)(fn (): string => (string) DB::table('theatre_samples')->value('what')))->not->toContain('Skin');

    foreach ([
        fn () => DB::table('theatre_counts')->delete(), fn () => DB::table('theatre_counts')->update(['kind' => 'without']), fn () => DB::table('theatre_samples')->update(['side' => 'right']), fn () => DB::table('theatre_slots')->update(['from_at' => now()]),
        fn () => DB::table('theatre_counts')->insert(['centre_id' => $this->centre->id, 'key' => ($this->key)(), 'case_id' => $this->case, 'kind' => 'count', 'body' => 'x', 'staff_id' => $this->ids['Zodwa'], 'created_at' => now()]),
    ] as $try) {
        expect(fn () => ($this->in)(fn () => DB::transaction($try)))->toThrow(QueryException::class);
    }

    expect(($this->in)(fn (): int => Sample::query()->count()))->toBe(1);
});
