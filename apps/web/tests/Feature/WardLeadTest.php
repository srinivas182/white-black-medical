<?php

declare(strict_types=1);

use App\Centres\StaffMember;
use App\Centres\Team;
use App\Diary\DaysAway;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\WardLead\LeadDesk;
use App\WardLead\LeadLine;
use App\WardLead\LeadRule;
use App\WardLead\Need;
use App\WardLead\StayMark;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\Ward;
use App\Wards\WardAccessRule;
use App\Wards\WardDuty;
use App\Wards\WardNeed;
use App\Wards\WardShift;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

const LEAD_OWNER = '0821970001';
const LEAD_BOSS = '0821970002';
const LEAD_NURSE = '0821970003';
const LEAD_DOCTOR = '0821970004';
const LEAD_DESK = '0821970005';
const LEAD_QUALITY = '0821970006';

beforeEach(function (): void {
    // Monday, in the day shift.
    $this->travelTo(new DateTimeImmutable('2027-09-20 08:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', LEAD_OWNER, 'hospital');

    foreach (['wards', 'ward-round', 'ward-nurse', LeadDesk::UPDATE] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[LEAD_BOSS, 'Nandi', ['ward-manager']], [LEAD_NURSE, 'Grace', ['ward-nurse']], ['0821970010', 'Busi', ['ward-nurse']], ['0821970011', 'Anna', ['ward-nurse']], [LEAD_DOCTOR, 'Dr Zulu', ['ward-doctor']], [LEAD_DESK, 'Rita', ['receptionist']], [LEAD_QUALITY, 'Lerato', ['quality-lead']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->staff = StaffMember::query()->get()->pluck('id', 'name')->all();
        $this->ward = Ward::create(['name' => 'Ward A'])->id;
        $this->dayShift = WardShift::create(['name' => 'Day', 'starts' => '07:00', 'ends' => '19:00'])->id;
        $this->night = WardShift::create(['name' => 'Night', 'starts' => '19:00', 'ends' => '07:00'])->id;

        foreach (['Nomvula', 'Sipho', 'Zola'] as $i => $first) {
            $p = app(PatientBook::class)->register(new PatientDetails($first, 'Dube', "198{$i}-02-25", 'female', 'none', null, null, 'cash', null, null), [], 40, $owner)->id;
            $stay = Stay::create(['number' => $i + 1, 'patient_id' => $p, 'why' => 'A secret reason', 'state' => 'in', 'asked_by' => $owner->id, 'asked_at' => now()->subDay(), 'in_at' => now()->subDay(), 'key' => (string) str()->uuid()])->id;
            BedTime::create(['stay_id' => $stay, 'patient_id' => $p, 'bed_id' => Bed::create(['ward_id' => $this->ward, 'name' => (string) ($i + 1)])->id, 'from_at' => now()->subDay(), 'given_by' => $owner->id]);
            $this->{$first} = $stay;
        }
    });
    $this->key = fn (): string => (string) str()->uuid();
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/beds/lead');
    $this->post = fn (string $path, array $said = [], string $by = LEAD_BOSS) => ($this->as)($by)->post($path, ['key' => ($this->key)(), ...$said]);
    $this->board = fn (string $by = LEAD_BOSS): array => ($this->as)($by)->get('/centre/beds/lead')->assertOk()->viewData('page')['props']['board'];
    $this->shift = fn (?string $of = null, string $day = '2027-09-20'): array => collect(($this->board)()['shifts'])->first(fn (array $s): bool => $s['shift'] === ($of ?? $this->dayShift) && $s['day'] === $day);
    $this->duty = fn (string $who, ?string $shift = null, string $day = '2027-09-20') => ($this->post)('/centre/beds/plan', ['ward' => $this->ward, 'shift' => $shift ?? $this->dayShift, 'day' => $day, 'person' => $this->staff[$who], 'leads' => false])->assertSessionHas('message.kind', 'done');
    $this->levels = fn (): array => [['name' => 'A little', 'words' => 'Eats alone', 'per' => [$this->dayShift => 6, $this->night => 10]], ['name' => 'Much', 'words' => 'Needs help', 'per' => [$this->dayShift => 2, $this->night => 3]]];
    $this->care = function (array $more = []): void {
        ($this->post)('/centre/beds/lead/rules/care', ['levels' => ($this->levels)(), 'roles' => ['ward-nurse'], 'again' => 24, ...$more])->assertSessionHas('message.kind', 'done');
        ($this->sign)();
    };
    $this->sign = fn (string $by = LEAD_QUALITY) => ($this->post)('/centre/beds/lead/rules/'.($this->in)(fn () => LeadRule::query()->whereNull('signed_at')->whereNull('off_at')->sole()->id).'/sign', ['read' => true], $by)->assertSessionHas('message.kind', 'done');
    $this->riskOf = function (string $name = 'Falls', ?int $again = 12): string {
        ($this->post)('/centre/beds/lead/rules/risk', ['name' => $name, 'todo' => ['The bell lies in the hand'], 'again' => $again])->assertSessionHas('message.kind', 'done');
        ($this->sign)();

        return ($this->in)(fn () => LeadRule::query()->where('kind', 'risk')->latest('created_at')->firstOrFail()->root_id);
    };
    $this->slot = fn (array $more = []): array => ['ward' => $this->ward, 'shift' => $this->dayShift, 'day' => '2027-09-20', ...$more];
    $this->ask = fn (string $shift, string $day = '2027-09-20'): array => ($this->as)(LEAD_BOSS)->get("/centre/beds/lead/ask?ward={$this->ward}&shift={$shift}&day={$day}")->assertOk()->viewData('page')['props']['ask'];
});

it('is gone when it is off, and is for the people of the ward', function (): void {
    ($this->as)(LEAD_DESK)->get('/centre/beds/lead')->assertForbidden();
    ($this->as)(LEAD_NURSE)->get('/centre/beds/lead')->assertOk()->assertDontSee('secret reason');
    ($this->as)(LEAD_NURSE)->get('/centre/beds/lead/rules')->assertForbidden();
    ($this->as)(LEAD_NURSE)->get("/centre/beds/lead/ask?ward={$this->ward}&shift={$this->dayShift}&day=2027-09-20")->assertForbidden();
    ($this->post)('/centre/beds/lead/note', ($this->slot)(['words' => 'We go on']), LEAD_NURSE)->assertForbidden();
    Update::query()->where('key', LeadDesk::UPDATE)->delete();
    app()->forgetScopedInstances();
    ($this->as)(LEAD_BOSS)->get('/centre/beds/lead')->assertNotFound();
    ($this->as)(LEAD_BOSS)->get("/centre/stays/{$this->Nomvula}/risks")->assertNotFound();
});

it('begins with no number and no risk of ours', function (): void {
    $b = ($this->board)();
    expect($b)->toMatchArray(['levels' => null, 'risks' => 0])->and(($this->shift)())->toMatchArray(['need' => null, 'always' => null, 'byPeople' => null, 'missing' => 0]);
    ($this->post)("/centre/stays/{$this->Nomvula}/level", ['level' => 'l1'], LEAD_NURSE)->assertSessionHas('message.kind', 'stopped');
});

it('adds the parts of all people first, and rounds only once', function (): void {
    $per = ['a' => ['d' => 6], 'b' => ['d' => 3], 'c' => ['n' => 1]];
    expect(Need::of(['a' => 2, 'b' => 2], $per, 'd'))->toBe(1)
        ->and(Need::of(['b' => 3], $per, 'd'))->toBe(1)
        ->and(Need::of(['b' => 4], $per, 'd'))->toBe(2)
        ->and(Need::of(['a' => 7], $per, 'd'))->toBe(2)
        ->and(Need::of([], $per, 'd'))->toBe(0)
        ->and(Need::of(['c' => 1], $per, 'd'))->toBeNull()
        ->and(Need::larger(2, 5))->toBe(5)->and(Need::larger(4, 1))->toBe(4)->and(Need::larger(3, null))->toBe(3)->and(Need::larger(null, 2))->toBe(2)->and(Need::larger(null, null))->toBeNull();
});

it('counts nurses against the people who lie here, and says who has no level', function (): void {
    ($this->care)();
    ($this->in)(fn () => WardNeed::create(['ward_id' => $this->ward, 'shift_id' => $this->dayShift, 'many' => 1, 'made_by' => $this->staff['Nandi']]));
    ($this->duty)('Grace');
    ($this->duty)('Dr Zulu');
    expect(($this->shift)())->toMatchArray(['need' => 1, 'there' => 1, 'missing' => 0, 'people' => 3, 'unknown' => 3, 'now' => true]);

    foreach (['Nomvula', 'Sipho', 'Zola'] as $who) {
        ($this->post)("/centre/stays/{$this->{$who}}/level", ['level' => 'l2'], LEAD_NURSE)->assertSessionHas('message.kind', 'done');
    }

    // Three people, two for one nurse: two nurses. The doctor in the plan is not one of them.
    expect(($this->shift)())->toMatchArray(['need' => 2, 'always' => 1, 'byPeople' => 2, 'there' => 1, 'missing' => 1, 'unknown' => 0])
        ->and(collect(($this->shift)()['who'])->firstWhere('name', 'Dr Zulu')['counts'])->toBeFalse()
        ->and(($this->shift)($this->night))->toMatchArray(['need' => 1, 'missing' => 1, 'now' => false]);
    ($this->post)("/centre/stays/{$this->Nomvula}/level", ['level' => 'l9'], LEAD_NURSE)->assertSessionHas('message.kind', 'stopped');
    expect(collect(($this->board)()['people'])->firstWhere('id', $this->Nomvula)['level']['old'])->toBeFalse();
    $this->travel(25)->hours();
    expect(collect(($this->board)()['people'])->firstWhere('id', $this->Nomvula)['level']['old'])->toBeTrue();
});

it('keeps the level of a person when the hospital writes a new version, and forgets a level that is gone', function (): void {
    ($this->care)();
    ($this->post)("/centre/stays/{$this->Nomvula}/level", ['level' => 'l2'], LEAD_NURSE);
    [$little, $much] = ($this->levels)();
    ($this->care)(['levels' => [['name' => 'New one', 'words' => 'Something else', 'per' => $little['per']], ['key' => 'l2', ...$much, 'name' => 'Very much']]]);
    expect(($this->board)()['levels'])->toBe([['key' => 'l3', 'name' => 'New one'], ['key' => 'l2', 'name' => 'Very much']])
        ->and(collect(($this->board)()['people'])->firstWhere('id', $this->Nomvula)['level']['name'])->toBe('Very much');
    ($this->care)(['levels' => [$little]]);
    expect(collect(($this->board)()['people'])->firstWhere('id', $this->Nomvula)['level'])->toBeNull();
});

it('needs a number for every shift, a second person, and never changes what is signed', function (): void {
    $levels = ($this->levels)();
    unset($levels[0]['per'][$this->night]);
    ($this->post)('/centre/beds/lead/rules/care', ['levels' => $levels, 'roles' => ['ward-nurse']])->assertSessionHasErrors("levels.0.per.{$this->night}");
    ($this->post)('/centre/beds/lead/rules/care', ['levels' => ($this->levels)(), 'roles' => ['receptionist']])->assertSessionHasErrors('roles.0');
    ($this->post)('/centre/beds/lead/rules/care', ['levels' => ($this->levels)(), 'roles' => ['ward-nurse']]);
    $id = ($this->in)(fn () => LeadRule::query()->sole()->id);
    ($this->post)("/centre/beds/lead/rules/{$id}/sign", ['read' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->post)("/centre/beds/lead/rules/{$id}/sign", [], LEAD_QUALITY)->assertSessionHasErrors('read');
    expect(($this->board)()['levels'])->toBeNull();
    ($this->sign)(LEAD_DOCTOR);
    expect(fn () => ($this->in)(fn () => DB::table('lead_rules')->update(['body' => '{}'])))->toThrow(QueryException::class)
        ->and(fn () => ($this->in)(fn () => DB::table('lead_rules')->update(['signed_at' => now()->addDay()])))->toThrow(QueryException::class)
        ->and(fn () => ($this->in)(fn () => DB::table('stay_marks')->delete()))->toThrow(QueryException::class)
        ->and(fn () => ($this->in)(fn () => DB::table('lead_lines')->update(['kind' => 'here'])))->toThrow(QueryException::class);
});

it('writes a risk at the bed, looks again, and ends it with words', function (): void {
    $root = ($this->riskOf)();
    $path = "/centre/stays/{$this->Nomvula}/risks";
    $of = fn (): array => collect(($this->board)()['people'])->firstWhere('id', $this->Nomvula)['risks'];
    ($this->post)($path, ['risk' => $root, 'kind' => 'on', 'words' => ''], LEAD_NURSE)->assertSessionHasErrors('words');
    ($this->post)($path, ['risk' => $root, 'kind' => 'look', 'words' => 'As before'], LEAD_NURSE)->assertSessionHas('message.kind', 'stopped');
    $key = ($this->key)();

    foreach ([1, 2] as $twice) {
        ($this->post)($path, ['risk' => $root, 'kind' => 'on', 'words' => 'She is dizzy', 'key' => $key], LEAD_NURSE)->assertSessionHas('message.kind', 'done');
    }

    ($this->post)($path, ['risk' => $root, 'kind' => 'on', 'words' => 'Once more'], LEAD_NURSE)->assertSessionHas('message.kind', 'stopped');
    expect($of())->toHaveCount(1)->and($of()[0])->toMatchArray(['name' => 'Falls', 'words' => 'She is dizzy', 'late' => false, 'todo' => ['The bell lies in the hand']]);
    $this->travel(13)->hours();
    expect($of()[0]['late'])->toBeTrue();
    ($this->post)($path, ['risk' => $root, 'kind' => 'look', 'words' => 'Still dizzy'], LEAD_NURSE);
    expect($of()[0])->toMatchArray(['late' => false, 'words' => 'Still dizzy']);
    ($this->post)($path, ['risk' => $root, 'kind' => 'off', 'words' => 'Walks well'], LEAD_NURSE);
    expect($of())->toBe([])->and(($this->in)(fn () => StayMark::query()->count()))->toBe(3)
        ->and(($this->in)(fn () => (string) DB::table('stay_marks')->value('words')))->not->toContain('dizzy');
});

it('does not lose a risk at a bed when the hospital takes the rule away', function (): void {
    $root = ($this->riskOf)('Own room', null);
    ($this->post)("/centre/stays/{$this->Nomvula}/risks", ['risk' => $root, 'kind' => 'on', 'words' => 'Until somebody ends it'], LEAD_NURSE);
    ($this->post)('/centre/beds/lead/rules/'.($this->in)(fn () => LeadRule::query()->sole()->id).'/off')->assertSessionHas('message.kind', 'done');
    expect(collect(($this->board)()['people'])->firstWhere('id', $this->Nomvula)['risks'][0])->toMatchArray(['name' => 'Own room', 'due' => null]);
    ($this->post)("/centre/stays/{$this->Sipho}/risks", ['risk' => $root, 'kind' => 'on', 'words' => 'Also here'], LEAD_NURSE)->assertNotFound();
    ($this->post)("/centre/stays/{$this->Nomvula}/risks", ['risk' => $root, 'kind' => 'off', 'words' => 'Infection control ended it'], LEAD_NURSE)->assertSessionHas('message.kind', 'done');
});

it('marks who is not here, without a reason, and takes it back', function (): void {
    ($this->care)();
    ($this->duty)('Grace');
    $duty = ($this->in)(fn () => WardDuty::query()->sole()->id);
    ($this->post)("/centre/beds/lead/came/{$duty}", ['here' => false, 'words' => 'She is ill'])->assertSessionHas('message.kind', 'done');
    expect(($this->shift)())->toMatchArray(['there' => 0])->and(($this->in)(fn () => LeadLine::query()->sole()->words))->toBeNull();
    ($this->post)("/centre/beds/lead/came/{$duty}", ['here' => true]);
    expect(($this->shift)()['there'])->toBe(1);
    // Days off that came after the plan look the same.
    ($this->in)(fn () => DaysAway::create(['staff_member_id' => $this->staff['Grace'], 'first_day' => '2027-09-20', 'last_day' => '2027-09-20']));
    expect(($this->shift)())->toMatchArray(['there' => 0])->and(($this->shift)()['who'][0])->toMatchArray(['absent' => true]);
    $this->travel(12)->hours();
    ($this->post)("/centre/beds/lead/came/{$duty}", ['here' => true])->assertSessionHas('message.kind', 'stopped');
});

it('shows who is free by the alphabet, with facts, and never who is away', function (): void {
    ($this->care)();
    ($this->duty)('Grace');
    ($this->in)(fn () => DaysAway::create(['staff_member_id' => $this->staff['Busi'], 'first_day' => '2027-09-19', 'last_day' => '2027-09-21']));
    $a = ($this->ask)($this->night);
    expect(array_column($a['team'], 'name'))->toBe(['Anna', 'Grace'])->and($a['team'][1])->toMatchArray(['before' => 0, 'after' => null, 'week' => 12, 'said' => null]);
    ($this->as)(LEAD_BOSS)->get("/centre/beds/lead/ask?ward={$this->ward}&shift={$this->night}&day=2027-09-20")->assertDontSee('Busi');
    // At the same time nobody works twice.
    expect(array_column(($this->ask)($this->dayShift)['team'], 'name'))->toBe(['Anna']);
    ($this->as)(LEAD_BOSS)->get("/centre/beds/lead/ask?ward={$this->ward}&shift={$this->dayShift}&day=2027-09-18")->assertNotFound();
});

it('plans somebody only after a yes, and a no needs no reason', function (): void {
    ($this->care)();
    $say = fn (string $who, string $kind) => ($this->post)('/centre/beds/lead/ask', ($this->slot)(['person' => $this->staff[$who], 'kind' => $kind]));
    $say('Anna', 'asked')->assertSessionHas('message.kind', 'done');
    expect(($this->shift)())->toMatchArray(['there' => 0, 'asked' => 1]);
    $say('Busi', 'no');
    $say('Anna', 'yes')->assertSessionHas('message.title', 'Planned');
    expect(($this->shift)())->toMatchArray(['there' => 1, 'asked' => 2])->and(($this->in)(fn () => WardDuty::query()->sole()->staff_member_id))->toBe($this->staff['Anna']);
    // The plan says no: then nothing is written down either.
    $before = ($this->in)(fn () => LeadLine::query()->count());
    $say('Anna', 'yes')->assertSessionHas('message.kind', 'stopped');
    expect(($this->in)(fn () => LeadLine::query()->count()))->toBe($before);
});

it('keeps what was decided, only for whoever runs the ward', function (): void {
    ($this->post)('/centre/beds/lead/note', ($this->slot)(['words' => 'Ward B helps until noon']))->assertSessionHas('message.kind', 'done');
    expect(($this->shift)()['notes'][0])->toMatchArray(['words' => 'Ward B helps until noon', 'by' => 'Nandi'])
        ->and(collect(($this->board)(LEAD_NURSE)['shifts'])->pluck('notes')->flatten()->all())->toBe([]);
});

it('follows the rule of the hospital about wards', function (): void {
    ($this->care)();
    Update::query()->create(['key' => 'ward-access', 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    ($this->in)(fn () => WardAccessRule::create(['on' => true, 'always' => ['ward-manager'], 'before_minutes' => 30, 'after_minutes' => 30, 'open_minutes' => 60, 'words' => 'x', 'made_by' => $this->staff['Nandi']]));
    expect(($this->board)(LEAD_NURSE))->toMatchArray(['people' => [], 'shifts' => [], 'wards' => []])->and(($this->board)()['people'])->toHaveCount(3);
    ($this->as)(LEAD_NURSE)->get("/centre/stays/{$this->Nomvula}/risks")->assertInertia(fn (AssertableInertia $p) => $p->component('centre/WardDoor'));
    ($this->post)("/centre/stays/{$this->Nomvula}/level", ['level' => 'l1'], LEAD_NURSE)->assertSessionHas('message.title', 'Another ward');
});

it('counts a night that began yesterday', function (): void {
    ($this->care)();
    ($this->duty)('Anna', $this->night);
    $this->travelTo(new DateTimeImmutable('2027-09-21 02:00', new DateTimeZone('Africa/Johannesburg')));
    expect(($this->board)()['shifts'][0])->toMatchArray(['shift' => $this->night, 'day' => '2027-09-20', 'now' => true, 'there' => 1]);
});
