<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\CountryKit;
use App\Demo\DemoLocalLab;
use App\Identity\Phone;
use App\Lab\LabResult;
use App\Lab\LabSample;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\LocalLab\CountryTest;
use App\LocalLab\OutsideFile;
use App\LocalLab\OutsideNames;
use App\LocalLab\TestLink;
use App\Patients\Patient;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const LL_OWNER = '0821980001';
const LL_TAKER = '0821980002';
const LL_TECH = '0821980003';
const LL_TECH2 = '0821980004';
const LL_NURSE = '0821980005';
const LL_DESK = '0821980006';
const LL_HQ = '0820000001';
const LL_LAND = '0820000002';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-10-06 09:00', new DateTimeZone('Africa/Johannesburg')));
    Update::query()->updateOrCreate(['key' => CountryKit::UPDATE], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    $this->artisan('demo:centre', ['phone' => LL_OWNER, '--tests' => LL_TAKER, '--outside' => '', '--local-lab' => true])->assertSuccessful();
    $this->centre = Centre::query()->sole();
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner());

        foreach ([[LL_TECH, 'Tumi', 'lab-technologist'], [LL_TECH2, 'Anna', 'lab-technologist'], [LL_NURSE, 'Joy', 'nurse'], [LL_DESK, 'Eve', 'receptionist']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->patient = Patient::query()->get()->firstWhere('first_name', 'Refilwe')->id;
        $this->karoo = DB::table('lab_places')->where('name', 'Karoo Laboratory')->value('id');
        $this->tests = LabTest::query()->get()->keyBy('name')->map(fn (LabTest $t): string => $t->id)->all();
        $this->part = fn (string $test): string => LabTest::query()->findOrFail($this->tests[$test])->parts[0]['key'];
    });
    $this->as = fn (string $who): object => at($this, $who, $this->centre)->from('/centre/tests/local');
    $this->page = fn (string $who = LL_TECH): array => ($this->as)($who)->get('/centre/tests/local')->assertOk()->viewData('page')['props']['page'];
    $this->read = fn (string $csv, array $more = [], string $who = LL_TECH) => $this->travel(1)->minutes() ?? ($this->as)($who)->post('/centre/tests/local/read', ['lab' => $this->karoo, 'file' => UploadedFile::fake()->createWithContent('r.csv', $csv), 'number' => 'KL-1', 'signed' => 'Dr Made-up', 'day' => '2027-10-06', ...$more]);
    $this->work = fn (): LabWork => ($this->in)(fn (): LabWork => LabWork::query()->where('sample_id', LabSample::query()->where('code', DemoLocalLab::TUBE)->sole()->id)->sole());
    $this->csv = fn (string $value, string $unit = 'demo', string $tube = DemoLocalLab::TUBE, string $test = 'Haemogram'): string => "Barcode,Test,Result,Unit,Patient\n{$tube},{$test},{$value},{$unit},Refilwe Tau\n";
});

it('lets two people of HQ and somebody from a laboratory name a test, and one name means one test', function (): void {
    hqMember('hq-super-admin', LL_HQ);
    hqMember('hq-country-manager', LL_LAND);
    $hq = fn (string $path, array $said = [], string $by = LL_HQ) => at($this, $by)->from('/hq/countries/ZA/tests')->post("/hq/countries/ZA/tests{$path}", $said);
    $hq('', ['title' => 'Liver test', 'names' => 'LFT, Liver panel; lft', 'source' => ''])->assertSessionHasErrors('source');
    $hq('', ['title' => 'Liver test', 'names' => 'LFT, Liver panel, K.F.T.', 'source' => 'Made up'])->assertSessionHasErrors('names');
    $hq('', ['title' => 'Liver test', 'names' => 'LFT, Liver panel, liver test', 'source' => 'Made up'])->assertSessionHas('message.kind', 'done');
    $t = CountryTest::query()->where('title', 'Liver test')->sole();
    expect($t->names)->toBe(['LFT', 'Liver panel']);
    $who = ['expert' => 'Made-up Person', 'is' => 'Works in a laboratory', 'on' => '2027-10-01'];
    $hq("/{$t->id}/check", $who)->assertSessionHas('message.kind', 'stopped');
    expect(collect(($this->page)(LL_OWNER)['names'])->pluck('title'))->not->toContain('Liver test');
    $hq("/{$t->id}/check", ['expert' => ''] + $who, LL_LAND)->assertSessionHasErrors('expert');
    $hq("/{$t->id}/check", $who, LL_LAND)->assertSessionHas('message.kind', 'done');
    expect(collect(($this->page)(LL_OWNER)['names'])->pluck('title'))->toContain('Liver test');
    expect(fn () => DB::transaction(fn () => DB::table('country_tests')->where('id', $t->id)->update(['title' => 'Other'])))->toThrow(QueryException::class);
    $hq("/{$t->id}/off")->assertSessionHas('message.kind', 'done');
    at($this, LL_OWNER, $this->centre)->get('/hq/countries/ZA/tests')->assertNotFound();
});

it('links tests of two laboratories, after somebody has compared the handbooks', function (): void {
    $blood = CountryTest::query()->where('title', 'Blood count (demo)')->sole()->id;
    $link = fn (string $test, ?string $name, bool $compared = true, string $who = LL_OWNER) => ($this->as)($who)->post('/centre/tests/local/link/'.$this->tests[$test], ['name' => $name, 'compared' => $compared]);
    // The name fits exactly, so it is proposed. Nothing happens by itself.
    expect(collect(($this->page)(LL_OWNER)['tests'])->firstWhere('name', 'Full blood count'))->toMatchArray(['link' => null, 'maybe' => $blood]);
    $link('Full blood count', $blood, false)->assertSessionHasErrors('compared');
    $link('Full blood count', $blood, true, LL_NURSE)->assertForbidden();
    $link('Full blood count', $blood)->assertSessionHas('message.kind', 'done');
    // Two tests of one laboratory are never the same test.
    $link('Cholesterol', $blood)->assertSessionHas('message.kind', 'stopped');
    $file = ($this->as)(LL_OWNER)->get("/centre/tests/patients/{$this->patient}")->assertOk()->viewData('page')['props']['file'];
    expect($file['alike'][$this->tests['Full blood count']])->toBe(['Blood count (demo)', 'Full blood count', 'Haemogram', 'FBC'])->and($file['beside'])->toHaveCount(1)
        ->and($file['beside'][0]['units'])->toBeTrue()->and(array_column($file['beside'][0]['rows'], 'lab'))->toBe(['Karoo Laboratory', 'Vaal Laboratory'])
        ->and($file['beside'][0]['rows'][0]['values'][0])->toMatchArray(['value' => '9.1', 'unit' => 'demo-2', 'low' => '5', 'high' => '11']);
    // She has the blood count at one laboratory. Ordering the haemogram at the other one asks for a second look.
    $karabo = ($this->in)(fn (): string => Patient::query()->get()->firstWhere('first_name', 'Karabo')->id);
    $order = ['key' => (string) Str::uuid(), 'tests' => [$this->tests['Haemogram']], 'reason' => 'Control', 'by' => 'patient'];
    $doubts = ($this->as)(LL_OWNER)->postJson("/centre/tests/patients/{$karabo}", $order)->assertOk()->json('doubts');
    expect(implode(' ', $doubts))->toContain('as Full blood count at Vaal Laboratory');
    $link('Haemogram', null)->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): int => TestLink::now()->count()))->toBe(3)->and(($this->in)(fn (): int => TestLink::query()->count()))->toBe(4);
});

it('reads a file, and a second person still releases each result', function (): void {
    ($this->read)(($this->csv)('13.2'))->assertSessionHas('message.kind', 'done');
    $w = ($this->work)();
    expect($w->state)->toBe('typed')->and($w->released_id)->toBeNull()->and(($this->in)(fn (): array => LabResult::query()->findOrFail($w->result_id)->values[0])['value'])->toBe('13.2');
    ($this->as)(LL_TECH)->post("/centre/bench/{$w->id}/release", ['seen' => 1, 'compared' => true])->assertSessionHas('message.kind', 'stopped');
    // The same file again counts nothing twice. Another value never writes over it.
    ($this->read)(($this->csv)('13.2'))->assertSessionHas('message.title', 'Nothing new');
    ($this->as)(LL_TECH2)->post("/centre/bench/{$w->id}/release", ['seen' => 1, 'compared' => true])->assertSessionHas('message.kind', 'done');
    ($this->read)(($this->csv)('9.9'))->assertSessionHas('message.kind', 'stopped');
    $after = ($this->work)();
    expect($after->state)->toBe('out')->and($after->version)->toBe(1)->and(($this->page)()['files'][0]['rows'][0]['words'])->toContain('another value');
    // The name in the file is never read, and what we keep is locked.
    expect(json_encode(($this->page)()))->not->toContain('Refilwe')->and(($this->in)(fn (): string => json_encode(DB::table('outside_files')->get())))->not->toContain('KL-1')->not->toContain(DemoLocalLab::TUBE);
});

it('asks once for a new name or unit, and never converts', function (): void {
    $part = ($this->in)(fn (): string => ($this->part)('Haemogram'));
    ($this->read)(($this->csv)('13.2', 'demo', DemoLocalLab::TUBE, 'HB PANEL'))->assertSessionHasErrors('names');
    expect(session('ask')[0])->toMatchArray(['key' => 'test:hb panel', 'kind' => 'test'])->and(($this->work)()->state)->toBe('todo');
    $names = [['said' => 'test:hb panel', 'to' => $this->tests['Haemogram'].':'.$part]];
    ($this->read)(($this->csv)('13.2', 'g/x', DemoLocalLab::TUBE, 'HB PANEL'), ['names' => $names])->assertSessionHasErrors('names');
    $unit = session('ask')[0];
    expect($unit['kind'])->toBe('unit')->and(($this->in)(fn (): int => OutsideNames::query()->count()))->toBe(0);
    ($this->read)(($this->csv)('13.2', 'g/x', DemoLocalLab::TUBE, 'HB PANEL'), ['names' => [...$names, ['said' => $unit['key'], 'to' => 'other']]])->assertSessionHas('message.kind', 'stopped');
    expect(($this->work)()->state)->toBe('todo')->and(($this->page)()['files'][0]['rows'][0]['words'])->toContain('never convert');
    // Kept for this laboratory: with the right unit it goes through without a question. Without a unit it does not.
    ($this->read)(($this->csv)('13.2', '', DemoLocalLab::TUBE, 'HB PANEL'))->assertSessionHas('message.kind', 'stopped');
    ($this->read)(($this->csv)('13.2', 'DEMO', DemoLocalLab::TUBE, 'HB PANEL'))->assertSessionHas('message.kind', 'done');
    expect(($this->work)()->state)->toBe('typed');
});

it('stops at everything that does not fit exactly', function (string $csv, string $words): void {
    ($this->read)($csv)->assertSessionHas('message.kind', 'stopped');
    expect(($this->work)()->state)->toBe('todo')->and(($this->page)()['files'][0]['rows'][0]['words'])->toContain($words);
})->with([
    'an unknown tube' => ["Barcode,Test,Result,Unit\nQQ123456,Haemogram,13,demo\n", 'Call it'],
    'no number' => ["Barcode,Test,Result,Unit\nDEMO777777,Haemogram,see note,demo\n", 'no number'],
    'two values' => ["Barcode,Test,Result,Unit\nDEMO777777,Haemogram,13,demo\nDEMO777777,Haemogram,14,demo\n", 'twice'],
    'a test that nobody ordered' => ["Barcode,Test,Result,Unit\nDEMO777777,Renal profile,9,demo-2\n", 'Nobody ordered'],
]);

it('says at once when a result cannot wait, and refuses a paper of before the sample', function (): void {
    ($this->read)(($this->csv)('13'), ['day' => '2027-10-01'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->work)()->state)->toBe('todo');
    ($this->in)(function (): void {
        $t = LabTest::query()->findOrFail($this->tests['Haemogram']);
        $parts = $t->parts;
        $parts[0]['ranges'][0]['callLow'] = '7';
        $t->update(['parts' => $parts]);
    });
    ($this->read)(($this->csv)('5.0'))->assertRedirect('/centre/collect')->assertSessionHas('message.title', 'One result cannot wait');
    expect(($this->work)()->state)->toBe('typed');
});

it('lets only the right people in, and nothing without the switch', function (): void {
    ($this->as)(LL_DESK)->get('/centre/tests/local')->assertForbidden();
    ($this->read)(($this->csv)('13'), [], LL_DESK)->assertForbidden();
    ($this->as)(LL_NURSE)->get('/centre/tests/local/month')->assertForbidden();
    $other = openCentre('Other', '0821980009');
    expect(app(CentreContext::class)->run($other->id, fn (): array => [TestLink::query()->count(), OutsideFile::query()->count()]))->toBe([0, 0]);
    Update::query()->where('key', 'local-lab')->delete();
    app()->forgetScopedInstances();
    ($this->as)(LL_OWNER)->get('/centre/tests/local')->assertNotFound();
    $file = ($this->as)(LL_OWNER)->get("/centre/tests/patients/{$this->patient}")->assertOk()->viewData('page')['props']['file'];
    expect($file['alike'])->toBe([])->and($file['beside'])->toBe([]);
});

it('puts a month on paper in sums, without a patient and without the name of a careful test', function (): void {
    ($this->in)(fn () => LabWork::query()->where('test_id', $this->tests['Haemogram'])->update(['careful' => true]));
    ($this->in)(fn () => TestLink::query()->where('test_id', $this->tests['Kidney test'])->update(['off_at' => now()]));
    $page = fn (string $month): array => ($this->as)(LL_OWNER)->get("/centre/tests/local/month?month={$month}")->assertOk()->viewData('page')['props']['page'];
    $now = $page('2027-10');
    expect($now['over'])->toBeFalse()->and($now['after'])->toBeNull()->and(array_column($now['rows'], 'title'))->toContain('Tests with rules of their own')->not->toContain('Haemogram')
        ->and(json_encode($now))->not->toContain('Refilwe')->not->toContain('Tumi');
    // The renal profile of twelve days ago stands under the common name: five hours from blood to doctor.
    expect(collect($page('2027-09')['rows'])->firstWhere('title', 'Kidney test (demo)'))->toMatchArray(['own' => 0, 'hours' => 5]);
    expect($page('2099-01')['month'])->toBe('2027-09');
});
