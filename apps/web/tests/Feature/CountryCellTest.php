<?php

declare(strict_types=1);

use App\CellSetup\CellSetup;
use App\CellSetup\SetupFile;
use App\Connections\HqConnection;
use App\Country\Country;
use App\Country\CountryKit;
use App\CountryCell\CellRules;
use App\CountryCell\CountryPack;
use App\CountryCell\DataPlaces;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\LocalLab\CountryTest;
use App\Updates\Update;
use App\Watch\Cell;
use App\Watch\CellTalk;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

const CC_HQ = '0820000001';
const CC_LAND = '0820000002';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-10-04 09:00', new DateTimeZone('Africa/Johannesburg')));
    HqMember::query()->where('role', 'hq-super-admin')->exists() || hqMember('hq-super-admin', CC_HQ);
    hqMember('hq-country-manager', CC_LAND);
    Update::query()->updateOrCreate(['key' => CountryKit::UPDATE], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    $this->hq = fn (string $path, array $said = [], string $by = CC_HQ, string $land = 'ZA') => at($this, $by)->from("/hq/countries/{$land}/cell")->post("/hq/countries/{$land}/cell{$path}", $said);
    $this->page = fn (string $by = CC_HQ, string $land = 'ZA'): array => at($this, $by)->get("/hq/countries/{$land}/cell")->assertOk()->viewData('page')['props']['page'];
    $this->flow = fn (string $key): array => collect(($this->page)()['flows'])->firstWhere('key', $key);
    $this->step = fn (string $key): bool => collect(($this->page)()['steps'])->firstWhere('key', $key)['done'];
    $this->place = function (string $flow, string $answer): void {
        ($this->hq)('/places', ['flow' => $flow, 'answer' => $answer, 'words' => 'Made-up company, a town', 'source' => 'Made-up contract'])->assertSessionHas('message.kind', 'done');
        ($this->hq)('/places/'.DB::table('data_places')->where('flow', $flow)->whereNull('checked_at')->whereNull('off_at')->value('id').'/check', [], CC_LAND)->assertSessionHas('message.kind', 'done');
    };
    $this->cell = fn (string $name, array $report = []): Cell => Cell::query()->updateOrCreate(['name' => $name], ['title' => ucfirst($name), 'address' => "https://{$name}.test", 'secret' => str_repeat('ab', 32), 'said_at' => now(), 'seen_at' => now(), 'report' => ['version' => config('platform.version'), 'test' => false, 'ok' => true, 'alarms' => 0, 'used' => 3, 'room' => 1000, 'country' => 'ZA', 'place' => 'A town', 'print' => 'x', ...$report]]);
    $this->body = ['lines' => [], 'days' => [['day' => '2027-11-05', 'title' => 'Made-up election', 'source' => 'Made-up paper']], 'taxes' => [['from' => '2027-12-01', 'rate' => 1600, 'source' => 'Made-up law']],
        'papers' => [['title' => 'Paper for a trip', 'who' => 'doctor', 'source' => 'Made up', 'fields' => [['key' => 'f0', 'label' => 'Day', 'kind' => 'date', 'must' => true, 'options' => []]], 'is' => 'nurse in a clinic', 'on' => '2027-09-01']],
        'ways' => [['title' => 'Testpay', 'number_name' => 'Shop number', 'number_hint' => '123', 'code_name' => 'Code', 'source' => 'Made up', 'is' => 'shop owner', 'on' => '2027-09-01']], 'rule' => [['flow' => 'rule', 'answer' => 'stay', 'words' => 'Made-up answer', 'source' => 'Made-up letter']]];
});

it('writes down where data stands only with two people, and says what is against the rule', function (): void {
    ($this->hq)('/places', ['flow' => 'backup', 'answer' => 'South', 'words' => '', 'source' => ''])->assertSessionHasErrors(['answer', 'words', 'source']);
    ($this->hq)('/places', ['flow' => 'backup', 'answer' => 'us', 'words' => 'Made-up company', 'source' => 'Contract 1'])->assertSessionHas('message.kind', 'done');
    ($this->hq)('/places', ['flow' => 'backup', 'answer' => 'ZA', 'words' => 'Another', 'source' => 'Contract 2'])->assertSessionHas('message.kind', 'stopped');
    $id = DB::table('data_places')->value('id');
    ($this->hq)("/places/{$id}/check")->assertSessionHas('message.kind', 'stopped');
    expect(($this->flow)('backup'))->toMatchArray(['state' => 'open'])->and(($this->flow)('backup')['waits']['answer'])->toBe('US');
    ($this->hq)("/places/{$id}/check", [], CC_LAND)->assertSessionHas('message.kind', 'done');
    expect(($this->flow)('backup')['state'])->toBe('leaves');
    ($this->place)('rule', 'stay');
    expect(($this->flow)('backup')['state'])->toBe('against')->and(($this->step)('rule'))->toBeTrue();
    ($this->place)('backup', 'ZA');
    expect(($this->flow)('backup')['state'])->toBe('stays')->and(DB::table('data_places')->where('flow', 'backup')->count())->toBe(2);
    expect(fn () => DB::transaction(fn () => DB::table('data_places')->update(['answer' => 'ZA'])))->toThrow(QueryException::class);
    at($this, '0829999999')->get('/hq/countries/ZA/cell')->assertNotFound();
});

it('does not believe that a service is not used when it is switched on', function (): void {
    ($this->hq)('/places', ['flow' => 'sms', 'answer' => 'none'])->assertSessionHas('message.kind', 'done');
    ($this->hq)('/places/'.DB::table('data_places')->value('id').'/check', [], CC_LAND);
    expect(($this->flow)('sms')['state'])->toBe('none');
    HqConnection::query()->create(['kind' => 'sms', 'service' => 'bulksms', 'keys' => ['a' => 'b'], 'active' => true, 'test_ok' => true, 'tested_at' => now()]);
    expect(($this->flow)('sms')['state'])->toBe('against');
});

it('knows all places only when each line is checked, and that is on the launch list', function (): void {
    ($this->place)('rule', 'stay');

    foreach (array_keys(app(CellRules::class)->flows) as $key) {
        expect(app(DataPlaces::class)->known('ZA'))->toBeFalse();
        ($this->place)($key, 'ZA');
    }

    expect(app(DataPlaces::class)->known('ZA'))->toBeTrue();
    $checks = collect(at($this, CC_HQ)->get('/hq/launch')->viewData('page')['props']['page']['checks'])->keyBy('key');
    expect($checks['places']['done'])->toBeTrue()->and($checks['country']['done'])->toBeFalse();
});

it('lets only the cell of a country say where its data stands, and the rule can be written before', function (): void {
    ($this->hq)('/places', ['flow' => 'backup', 'answer' => 'XT', 'words' => 'A town', 'source' => 'Contract'], CC_HQ, 'XT')->assertSessionHas('message.kind', 'stopped');
    ($this->hq)('/places', ['flow' => 'rule', 'answer' => 'ask', 'words' => 'Made up', 'source' => 'Letter'], CC_HQ, 'XT')->assertSessionHas('message.kind', 'done');
    expect(($this->page)(CC_HQ, 'XT'))->toMatchArray(['own' => false, 'flows' => null, 'pack' => null, 'others' => []]);
});

it('brings what another cell knows, and two people take it over', function (): void {
    ($this->cell)('za-2');
    Http::fake(['*/api/cells/country' => Http::response(['pack' => $this->body])]);
    DB::table('extra_free_days')->insert(['id' => (string) str()->uuid(), 'country' => 'ZA', 'day' => '2027-11-05', 'title' => 'Same day, not checked', 'source' => 'x', 'made_by' => HqMember::query()->value('id'), 'by' => 'A', 'created_at' => now()]);
    ($this->hq)('/packs', ['cell' => 'za-2'])->assertSessionHas('message.kind', 'done');
    ($this->hq)('/packs', ['cell' => 'za-2'])->assertSessionHas('message.kind', 'stopped');
    $pack = ($this->page)()['pack'];
    expect(collect($pack['kinds'])->flatMap(fn (array $k): array => array_column($k['rows'], 'state'))->all())->toBe(['new', 'new', 'new', 'new', 'new'])->and(Country::of('ZA')->vatRateOn('2027-12-01'))->toBe(1500);
    ($this->hq)("/packs/{$pack['id']}/check")->assertSessionHas('message.kind', 'stopped');
    ($this->hq)("/packs/{$pack['id']}/check", [], CC_LAND)->assertSessionHas('message.title', '5 things were taken over');
    app()->forgetScopedInstances();
    expect(Country::of('ZA')->vatRateOn('2027-12-01'))->toBe(1600)->and(Country::of('ZA')->holiday('2027-11-05'))->toBe('Made-up election')->and(($this->page)()['rule']['now']['answer'])->toBe('stay');
    $own = DB::table('country_ways')->sole();
    expect(DB::table('country_forms')->sole()->expert)->toBe('Cell za-2')->and($own->checked_id)->not->toBe($own->made_by);
    // Now both know the same, and there is nothing more to bring.
    ($this->hq)('/packs', ['cell' => 'za-2'])->assertSessionHas('message.text', 'There is nothing new. This cell knows all of it, or has its own version.');
    expect(app(CountryPack::class)->collect('ZA')['ways'][0]['title'])->toBe('Testpay')->and(($this->page)()['last'])->toMatchArray(['cell' => 'za-2', 'taken' => 5]);
});

it('never changes what stands here, and takes no tax that has begun where bills are written', function (): void {
    ($this->cell)('za-2');
    openCentre('Sunrise', '0821234567');
    DB::table('data_places')->insert(['id' => (string) str()->uuid(), 'country' => 'ZA', 'flow' => 'rule', 'answer' => 'free', 'words' => 'Ours', 'source' => 'Ours', 'made_by' => HqMember::query()->orderBy('id')->value('id'), 'by' => 'A', 'created_at' => now(), 'checked_id' => HqMember::query()->orderByDesc('id')->value('id'), 'checked_by' => 'B', 'checked_at' => now()]);
    Http::fake(['*/api/cells/country' => Http::response(['pack' => [...$this->body, 'taxes' => [['from' => '2027-09-01', 'rate' => 1600, 'source' => 'Made-up law']]]])]);
    ($this->hq)('/packs', ['cell' => 'za-2']);
    $rows = array_column(($this->page)()['pack']['kinds'], 'rows', 'key');
    expect([$rows['taxes'][0]['state'], $rows['rule'][0]['state'], $rows['ways'][0]['state']])->toBe(['late', 'other', 'new']);
    ($this->hq)('/packs/'.($this->page)()['pack']['id'].'/check', [], CC_LAND)->assertSessionHas('message.title', '3 things were taken over');
    expect(DB::table('tax_changes')->count())->toBe(0)->and(($this->page)()['rule']['now']['answer'])->toBe('free');
});

it('brings the names of tests, and never one name for two tests', function (): void {
    ($this->cell)('za-2');
    $row = ['country' => 'ZA', 'source' => 'Ours', 'made_by' => HqMember::query()->orderBy('id')->value('id'), 'by' => 'A'];
    CountryTest::create([...$row, 'title' => 'Our kidney test', 'names' => ['K.F.T.']]);
    $test = fn (string $title, array $names): array => ['title' => $title, 'names' => $names, 'source' => 'Made up', 'is' => 'works in a laboratory', 'on' => '2027-09-01'];
    Http::fake(['*/api/cells/country' => Http::response(['pack' => ['lines' => [], 'days' => [], 'taxes' => [], 'papers' => [], 'ways' => [], 'rule' => [], 'tests' => [$test('Blood count', ['FBC']), $test('Renal profile', ['KFT']), $test('Haemogram', ['fbc'])]]])]);
    ($this->hq)('/packs', ['cell' => 'za-2'])->assertSessionHas('message.kind', 'done');
    $rows = array_column(($this->page)()['pack']['kinds'], 'rows', 'key')['tests'];
    expect(array_column($rows, 'state'))->toBe(['new', 'other', 'other']);
    ($this->hq)('/packs/'.($this->page)()['pack']['id'].'/check', [], CC_LAND)->assertSessionHas('message.kind', 'done');
    expect(CountryTest::inUse('ZA')->pluck('title')->all())->toBe(['Blood count'])->and(app(CountryPack::class)->collect('ZA')['tests'][0]['names'])->toBe(['FBC']);
});

it('takes nothing that looks wrong, and nothing from a cell that does not answer', function (array $answer): void {
    ($this->cell)('za-2');
    Http::fake(['*/api/cells/country' => $answer === [] ? Http::response('', 500) : Http::response(['pack' => [...$this->body, ...$answer]])]);
    ($this->hq)('/packs', ['cell' => 'za-2'])->assertSessionHas('message.kind', 'stopped');
    expect(DB::table('country_packs')->count())->toBe(0);
})->with([[[]], [['taxes' => [['from' => '2027-12-01', 'rate' => 990000, 'source' => 'x']]]], [['days' => 'all']], [['ways' => [['title' => str_repeat('x', 900)]]]], [['rule' => [['flow' => 'backup', 'answer' => 'stay', 'words' => 'x', 'source' => 'x']]]]]);

it('tells another cell only what two people have checked, and no name', function (): void {
    ($this->place)('rule', 'stay');
    ($this->hq)('/places', ['flow' => 'backup', 'answer' => 'ZA', 'words' => 'Secret vault', 'source' => 'Contract']);
    ($this->cell)('za-2');
    $send = function (array $what, string $secret): TestResponse {
        [$body, $time] = [json_encode($what), (string) now()->getTimestamp()];

        return $this->call('POST', '/api/cells/country', [], [], [], ['HTTP_X-Cell' => 'za-2', 'HTTP_X-Time' => $time, 'HTTP_X-Sign' => CellTalk::sign($secret, 'za-2', '/api/cells/country', $time, $body), 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $body);
    };
    $send(['country' => 'ZA'], str_repeat('cd', 32))->assertForbidden();
    $said = $send(['country' => 'ZA'], str_repeat('ab', 32))->assertOk();
    expect($said->json('pack.rule.0.answer'))->toBe('stay')->and($said->getContent())->not->toContain('Secret vault');

    foreach (HqMember::query()->pluck('name') as $name) {
        expect($said->getContent())->not->toContain($name);
    }
});

it('asks no cell of another country about a phone, and answers none', function (): void {
    ($this->cell)('ke-1', ['country' => 'KE']);
    ($this->cell)('za-2');
    Http::fake(['*' => Http::response(['works' => true])]);
    $account = Account::forPhone(Phone::from('0829999999'));
    expect(array_column(app(CellTalk::class)->elsewhere($account), 'title'))->toBe(['Za-2']);
    Http::assertNotSent(fn ($r): bool => str_contains($r->url(), 'ke-1'));
    expect(app(CellTalk::class)->isNear(Cell::query()->findOrFail('ke-1')))->toBeFalse();
});

it('says in one mark if two cells know the same', function (): void {
    $mark = app(CountryPack::class)->mark('ZA');
    ($this->cell)('za-2', ['kit' => $mark, 'places' => false, 'open' => false]);
    Cache::flush();
    expect(($this->step)('carried'))->toBeTrue()->and(($this->step)('version'))->toBeTrue()->and(($this->step)('places'))->toBeFalse();
    ($this->place)('rule', 'stay');
    Cache::flush();
    expect(($this->step)('carried'))->toBeFalse()->and(app(CountryPack::class)->mark('ZA'))->not->toBe($mark);
});

it('calls nothing ready while a cell of the country is silent', function (): void {
    ($this->cell)('za-2', ['kit' => app(CountryPack::class)->mark('ZA')]);
    Cache::flush();
    expect(($this->step)('version'))->toBeTrue();
    $this->travel(2)->hours();
    $step = collect(($this->page)()['steps'])->firstWhere('key', 'version');
    expect($step['done'])->toBeFalse()->and($step['words'])->toBe('Not heard: Za-2');
});

it('sets up no cell without its country and place', function (): void {
    $path = sys_get_temp_dir().'/cell-'.bin2hex(random_bytes(4));
    touch($path);
    $file = new SetupFile($path);
    $ask = ['cell' => 'xa-1', 'country' => '', 'place' => '', 'title' => '', 'address' => 'https://xa1.example', 'phone' => '', 'person' => '', 'other' => '', 'secret' => '', 'admin' => '', 'adminPassword' => '', 'test' => false];
    $file->fill(['PHONE_INDEX_KEY' => 'one', 'BACKUP_PUBLIC_KEY' => 'two']);
    $run = fn (array $more = []): array => array_column(app(CellSetup::class)->run([...$ask, ...$more], $file), null, 'key')['country'];
    expect($run()['words'])->toContain('--country and --place');
    expect($run(['country' => 'ZA'])['state'])->toBe('stopped');
    expect($run(['country' => 'KE', 'place' => 'A town'])['words'])->toContain('does not know the country KE');
    expect($run(['country' => 'XT', 'place' => 'A town'])['words'])->toContain('made up');
    expect((new SetupFile($path))->all())->not->toHaveKey('PLATFORM_COUNTRY');
    expect($run(['country' => 'za', 'place' => 'A town, South Africa']))->toMatchArray(['state' => 'done', 'words' => 'South Africa, A town, South Africa']);
    expect((new SetupFile($path))->get('PLATFORM_COUNTRY'))->toBe('ZA');
    expect($run()['state'])->toBe('already')->and($run(['country' => 'XT'])['words'])->toContain('never changes its country');
    unlink($path);
});

it('gives the updater the country and the night of each cell', function (): void {
    ($this->cell)('za-2');
    ($this->cell)('ke-1', ['country' => 'KE']);
    Artisan::call('cells:list');
    $list = array_column(json_decode(Artisan::output(), true), null, 'name');
    expect($list['za-2'])->toMatchArray(['country' => 'ZA', 'zone' => 'Africa/Johannesburg'])->and($list['ke-1'])->not->toHaveKey('zone');
});
