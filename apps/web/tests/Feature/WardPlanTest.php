<?php

declare(strict_types=1);

use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\WardPlan\WardPlanSums;
use App\Wards\Ward;
use App\Wards\WardShift;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const PLAN_OWNER = '0821990001';
const PLAN_LEAD = '0821990002';
const PLAN_NURSE = '0821990003';
const PLAN_DOCTOR = '0821990004';
const PLAN_BILLS = '0821990005';
const PLAN_NIGHT = '0821990006';
const PLAN_HQ = '0821990007';
const PLAN_SALES = '0821990008';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-10-04 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', PLAN_OWNER, 'hospital');

    foreach (['wards', 'ward-plan'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[PLAN_LEAD, 'Lindiwe', 'ward-manager'], [PLAN_NURSE, 'Grace', 'ward-nurse'], [PLAN_DOCTOR, 'Themba', 'ward-doctor'], [PLAN_BILLS, 'Bella', 'billing-and-claims'], [PLAN_NIGHT, 'Ayanda', 'ward-nurse']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->ids = StaffMember::query()->get()->pluck('id', 'name');
        [$this->a, $this->b] = [Ward::create(['name' => 'Ward A'])->id, Ward::create(['name' => 'Ward B'])->id];
        [$this->day, $this->night] = [WardShift::create(['name' => 'Day', 'starts' => '07:00', 'ends' => '19:00'])->id, WardShift::create(['name' => 'Night', 'starts' => '19:00', 'ends' => '07:00'])->id];
    });
    $this->key = fn (): string => (string) str()->uuid();
    $this->post = fn (string $path, array $said = [], string $by = PLAN_LEAD) => at($this, $by, $this->centre)->from('/centre/ward-plan')->post("/centre/ward-plan{$path}", $said);
    $this->all = fn (string $by = PLAN_LEAD): array => at($this, $by, $this->centre)->get('/centre/ward-plan')->assertOk()->viewData('page')['props']['plan'];
    $this->one = fn (string $ward, string $by = PLAN_LEAD): array => at($this, $by, $this->centre)->get("/centre/ward-plan/{$ward}")->assertOk()->viewData('page')['props']['page'];
    $this->list = fn (array $words = ['Everybody has practised', 'Two tablets']) => ($this->post)('', ['lines' => array_map(fn (string $w): array => ['key' => null, 'words' => $w], $words)]);
    $this->date = fn (string $ward, string $on = '2027-10-11', array $more = []) => ($this->post)("/{$ward}/date", ['on' => $on, 'doctor' => $this->ids['Themba'], 'nurse' => $this->ids['Grace'], 'why' => null, 'key' => ($this->key)(), ...$more]);
    $this->tickAll = function (string $ward): void {
        foreach (($this->one)($ward)['ready'] as $l) {
            ($this->post)("/{$ward}/ready", ['ready' => $l['key'], 'done' => true]);
        }
    };
    $this->sign = fn (string $ward, string $by, ?string $print = null) => ($this->post)("/{$ward}/sign", ['print' => $print ?? ($this->one)($ward, $by)['print'], 'words' => 'I was on the ward this morning.'], $by);
    $this->begun = function (): void {
        ($this->list)();
        ($this->date)($this->a, '2027-10-04');
        ($this->tickAll)($this->a);
        ($this->sign)($this->a, PLAN_DOCTOR)->assertSessionHas('message.kind', 'done');
        ($this->sign)($this->a, PLAN_NURSE)->assertSessionHas('message.kind', 'done');
        ($this->post)("/{$this->a}/begin")->assertSessionHas('message.kind', 'done');
    };
});

it('goes the whole way: list, day, ticks, two names, and a person who says that it begins', function (): void {
    expect(($this->all)())->toMatchArray(['list' => [], 'questions' => []])->and(array_column(($this->all)()['wards'], 'state'))->toBe(['none', 'none']);
    ($this->list)(['x'])->assertSessionHasErrors('lines.0.words');
    ($this->list)()->assertSessionHas('message.kind', 'done');
    ($this->date)($this->a)->assertSessionHas('message.kind', 'done');
    expect(($this->one)($this->a)['missing'])->toBe(['early', 'ready', 'signs']);
    ($this->sign)($this->a, PLAN_DOCTOR)->assertSessionHas('message.kind', 'stopped');
    ($this->tickAll)($this->a);
    ($this->sign)($this->a, PLAN_DOCTOR)->assertSessionHas('message.kind', 'done');
    ($this->sign)($this->a, PLAN_DOCTOR)->assertSessionHas('message.kind', 'stopped');
    ($this->sign)($this->a, PLAN_LEAD)->assertSessionHas('message.kind', 'stopped');
    ($this->sign)($this->a, PLAN_NURSE)->assertSessionHas('message.kind', 'done');
    // Everything is there, only the day has not come.
    expect(($this->one)($this->a)['missing'])->toBe(['early']);
    ($this->post)("/{$this->a}/begin")->assertSessionHas('message.kind', 'stopped');
    $this->travelTo(new DateTimeImmutable('2027-10-11 08:00', new DateTimeZone('Africa/Johannesburg')));
    ($this->post)("/{$this->a}/begin", [], PLAN_NURSE)->assertForbidden();
    ($this->post)("/{$this->a}/begin")->assertSessionHas('message.kind', 'done');
    expect(array_column(($this->all)()['wards'], 'state', 'name'))->toBe(['Ward A' => 'live', 'Ward B' => 'none'])->and(($this->all)()['line']['wards'])->toBe([1]);
    ($this->date)($this->a, '2027-10-20')->assertSessionHas('message.kind', 'stopped');
});

it('makes an old name worth nothing when something changes', function (): void {
    ($this->list)();
    ($this->date)($this->a);
    ($this->tickAll)($this->a);
    $print = ($this->one)($this->a)['print'];
    ($this->sign)($this->a, PLAN_DOCTOR);
    ($this->post)("/{$this->a}/ready", ['ready' => ($this->one)($this->a)['ready'][0]['key'], 'done' => false]);
    expect(($this->one)($this->a)['signs'][0]['old'])->toBeTrue()->and(($this->all)()['wards'][0]['signs'])->toBe(0);
    ($this->tickAll)($this->a);
    // The page was opened before the change.
    ($this->sign)($this->a, PLAN_NURSE, $print)->assertSessionHas('message.kind', 'stopped');

    // New words in the list are a new thing. What stayed the same stays ticked.
    $old = ($this->all)()['list'];
    ($this->post)('', ['lines' => [$old[0], [...$old[1], 'words' => 'Four tablets']]]);
    expect(array_map(fn (array $r): bool => $r['done'] !== null, ($this->one)($this->a)['ready']))->toBe([true, false]);
});

it('moves a day only with a reason, and keeps every day', function (): void {
    ($this->date)($this->a, '2027-10-01')->assertSessionHasErrors('on');
    ($this->date)($this->a, '2027-10-11', ['nurse' => $this->ids['Themba']])->assertSessionHasErrors('nurse');
    ($this->date)($this->a, '2027-10-11', ['doctor' => $this->ids['Bella']])->assertSessionHasErrors('doctor');
    ($this->date)($this->a);
    ($this->date)($this->a, '2027-10-18')->assertSessionHasErrors('why');
    $key = ($this->key)();
    ($this->date)($this->a, '2027-10-18', ['why' => 'Two people are ill', 'key' => $key])->assertSessionHas('message.kind', 'done');
    ($this->date)($this->a, '2027-10-18', ['why' => 'Two people are ill', 'key' => $key]);
    expect(($this->all)()['wards'][0])->toMatchArray(['goes' => '2027-10-18', 'moved' => 1])->and(array_column(($this->one)($this->a)['story'], 'kind'))->toBe(['moved', 'date']);
    ($this->post)("/{$this->a}/no-date", ['words' => ''])->assertSessionHasErrors('words');
    ($this->post)("/{$this->a}/no-date", ['words' => 'The roof is repaired first']);
    expect(($this->all)()['wards'][0])->toMatchArray(['goes' => null, 'state' => 'none', 'moved' => 1]);
    $this->travel(20)->days();
    ($this->date)($this->b, '2027-10-25');
    $this->travel(3)->days();
    expect(array_column(($this->all)()['wards'], 'late', 'name')['Ward B'])->toBeTrue();
});

it('names a champion only after a yes, and shows which shift has nobody', function (): void {
    ($this->post)("/{$this->a}/champions", ['who' => $this->ids['Bella'], 'shift' => $this->day])->assertSessionHasErrors('who');
    ($this->post)("/{$this->a}/champions", ['who' => $this->ids['Grace'], 'shift' => $this->day])->assertSessionHas('message.kind', 'done');
    ($this->post)("/{$this->a}/champions", ['who' => $this->ids['Grace'], 'shift' => $this->day])->assertSessionHas('message.kind', 'stopped');
    expect(($this->all)()['wards'][0])->toMatchArray(['champions' => 0, 'asked' => 1, 'gaps' => ['Day', 'Night']]);
    $id = ($this->all)(PLAN_NURSE)['asked'][0]['id'];
    // Nobody says yes for somebody else.
    ($this->post)("/champions/{$id}/yes", [], PLAN_NIGHT)->assertForbidden();
    ($this->post)("/champions/{$id}/yes", [])->assertForbidden();
    ($this->post)("/champions/{$id}/yes", [], PLAN_NURSE)->assertSessionHas('message.kind', 'done');
    expect(($this->all)()['wards'][0])->toMatchArray(['champions' => 1, 'asked' => 0, 'gaps' => ['Night']])->and(($this->all)(PLAN_NURSE)['asked'])->toBe([]);
    // Somebody who has left is no champion any more.
    ($this->in)(fn () => StaffMember::query()->whereKey($this->ids['Grace'])->update(['status' => 'left']));
    expect(($this->all)()['wards'][0]['gaps'])->toBe(['Day', 'Night']);
    ($this->in)(fn () => StaffMember::query()->whereKey($this->ids['Grace'])->update(['status' => 'active']));
    ($this->post)("/champions/{$id}/no", [], PLAN_NURSE)->assertSessionHas('message.kind', 'done');
    expect(($this->all)()['wards'][0]['champions'])->toBe(0);
});

it('answers a question once, for every ward', function (): void {
    ($this->post)("/{$this->a}/questions", ['words' => 'The band does not scan', 'key' => ($this->key)()], PLAN_NIGHT)->assertSessionHas('message.kind', 'done');
    $q = ($this->one)($this->a, PLAN_NIGHT)['questions'][0]['id'];
    ($this->post)("/questions/{$q}", ['words' => 'Clean it first'], PLAN_NIGHT)->assertSessionHas('message.kind', 'stopped');
    expect(($this->all)()['wards'][0]['open'])->toBe(1)->and(($this->one)($this->b)['questions'])->toBe([]);
    ($this->post)("/{$this->b}/champions", ['who' => $this->ids['Grace'], 'shift' => $this->day]);
    ($this->post)('/champions/'.($this->all)(PLAN_NURSE)['asked'][0]['id'].'/yes', [], PLAN_NURSE);
    // A champion of another ward can help too.
    ($this->post)("/questions/{$q}", ['words' => 'Clean it first'], PLAN_NURSE)->assertSessionHas('message.kind', 'done');
    ($this->post)("/questions/{$q}", ['words' => 'Something else'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->one)($this->b, PLAN_NIGHT)['questions'][0]['answer'])->toMatchArray(['words' => 'Clean it first', 'by' => 'Grace']);
    // Locked in the database, and an answer stays as it is.
    expect(json_encode(DB::connection('pgsql_owner')->table('ward_questions')->get(['words', 'answer'])))->not->toContain('Clean')->not->toContain('band');
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::statement("update ward_questions set answer = 'x'"))))->toThrow(QueryException::class, 'stays as it is');
});

it('takes a ward back with a reason, and then everybody looks again', function (): void {
    ($this->begun)();
    ($this->post)("/{$this->b}/back", ['words' => 'It does not work'])->assertSessionHas('message.kind', 'stopped');
    $this->travel(2)->days();
    ($this->post)("/{$this->a}/back", ['words' => 'The network breaks each evening'])->assertSessionHas('message.kind', 'done');
    expect(array_column(($this->all)()['wards'], null, 'name')['Ward A'])->toMatchArray(['state' => 'none', 'back' => true, 'goes' => null, 'signs' => 0])
        ->and(array_column(($this->one)($this->a)['story'], 'kind'))->toBe(['back', 'live', 'date']);
    ($this->post)("/{$this->a}/begin")->assertSessionHas('message.kind', 'stopped');
});

it('refuses in the database what the page refuses', function (): void {
    ($this->begun)();

    foreach (["update ward_dates set goes_on = '2027-12-01'", 'delete from ward_dates', 'delete from ward_plan_signs', 'update ward_lives set live = false', 'delete from ward_ready_ticks', 'update ward_champions set staff_member_id = made_by'] as $sql) {
        expect(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::statement($sql))))->toThrow(QueryException::class, 'permission denied');
    }

    // Somebody else cannot stand under it, not even past the page.
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::statement('insert into ward_plan_signs (centre_id, ward_id, kind, print, words, name, made_by, created_at) select centre_id, ward_id, kind, print, words, name, ?, now() from ward_plan_signs limit 1', [$this->ids['Bella']]))))->toThrow(QueryException::class, 'Only the named lead');
});

it('shows HQ numbers only, and nobody else', function (): void {
    ($this->begun)();
    ($this->date)($this->b, '2027-10-12');
    ($this->post)("/{$this->b}/questions", ['words' => 'A question with secret words', 'key' => ($this->key)()]);
    hqMember('hq-super-admin', PLAN_HQ);
    hqMember('hq-sales', PLAN_SALES);
    $hq = fn (): array => at($this, PLAN_HQ)->get('/hq/ward-by-ward')->assertOk()->viewData('page')['props']['page'];
    expect($hq()['rows'])->toHaveCount(1)->and($hq()['rows'][0])->toMatchArray(['name' => 'Hillside', 'wards' => 2, 'live' => 1, 'dated' => 1, 'late' => 0, 'open' => 1, 'next' => '2027-10-12', 'stale' => false])
        ->and(json_encode($hq()))->not->toContain('Ward B')->not->toContain('secret');
    at($this, PLAN_SALES)->get('/hq/ward-by-ward')->assertForbidden();
    at($this, PLAN_BILLS, $this->centre)->get('/centre/ward-plan')->assertForbidden();

    // The day passes, and nobody has opened the page.
    $this->travel(10)->days();
    $this->artisan('wards:count')->assertSuccessful();
    expect($hq()['rows'][0]['late'])->toBe(1);

    $theirs = openCentre('Other', '0821990099', 'hospital');
    at($this, '0821990099', $theirs)->get("/centre/ward-plan/{$this->a}")->assertNotFound();
    at($this, '0821990099', $theirs)->post("/centre/ward-plan/{$this->a}/date", [])->assertSessionHasErrors();

    // Turned off: gone for the hospital and at HQ, and nothing is lost.
    Update::query()->where('key', 'ward-plan')->delete();
    app()->forgetScopedInstances();
    at($this, PLAN_LEAD, $this->centre)->get('/centre/ward-plan')->assertNotFound();
    app(WardPlanSums::class)->run();
    expect($hq()['rows'])->toBe([])->and(($this->in)(fn () => DB::table('ward_dates')->count()))->toBe(2);
});
