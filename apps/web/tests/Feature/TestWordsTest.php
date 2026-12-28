<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Demo\DemoBench;
use App\Http\Middleware\KnowThePerson;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Lab\LabBench;
use App\Lab\LabSetup;
use App\Lab\LabWork;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\TestWords\TestTextRead;
use App\TestWords\TestTextStuck;
use App\TestWords\TestTextVersion;
use App\TestWords\TestWordDesk;
use App\TestWords\TestWordRules;
use App\TestWords\WordReader;
use App\Updates\Update;
use App\Words\Languages;
use App\Words\WordRules;
use App\Words\WordText;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const TW_OWNER = '0821544001';
const TW_NURSE = '0821544002';
const TW_TECH = '0821544003';
const TW_ME = '0721544008';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-06 08:00', new DateTimeZone('Africa/Johannesburg')));
    $this->turn = function (array $keys = ['laboratory', 'lab-results', 'plain-results', 'test-words', 'languages']): void {
        Update::query()->delete();
        array_map(fn (string $k) => Update::query()->create(['key' => $k, 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]), $keys);
        app()->forgetScopedInstances();
    };
    ($this->turn)();
    /** As on the live system: nothing that no doctor has signed. */
    $this->live = function (bool $live = true): void {
        config(['platform.demo' => ! $live]);
        app()->forgetScopedInstances();
    };
    ($this->live)();
    $this->props = fn (TestResponse $r): array => $r->assertOk()->viewData('page')['props'];
    $this->now = function (string $key): array {
        app()->forgetScopedInstances();

        return app(TestWordDesk::class)->all()[$key];
    };
    $this->hq = function (string $role = 'hq-super-admin', string $phone = '0820000001'): object {
        Account::forPhone(Phone::from($phone));
        HqMember::query()->where('role', $role)->exists() || hqMember($role, $phone);

        return at($this, $phone);
    };
    /** HQ makes a link, and the reader opens it. */
    $this->reader = function (array $who = []): array {
        ($this->hq)()->post('/hq/test-words/readers', ['kind' => 'doctor', 'name' => 'Naledi Mokoena', 'number' => 'MP 0000001', 'looked' => true, ...$who])->assertSessionHas('message.kind', 'done');

        return session('reader_door');
    };
    $this->enter = function (array $door, ?string $code = null): TestResponse {
        app()->forgetScopedInstances();
        $this->flushSession();
        $this->get(parse_url($door['link'], PHP_URL_PATH))->assertRedirect('/reader');

        return $this->post('/reader/open', ['code' => $code ?? $door['code']]);
    };
    $this->say = function (string $step, array $said): TestResponse {
        app()->forgetScopedInstances();

        return $this->post("/reader/{$step}", $said);
    };
    $this->sign = function (string ...$keys): void {
        ($this->enter)(($this->reader)());

        foreach ($keys as $key) {
            ($this->say)('yes', ['key' => $key, 'mark' => ($this->now)($key)['mark']])->assertSessionHas('message.kind', 'done');
        }
    };
    /** A centre with one result that a patient can open. */
    $this->centreWithResult = function (): void {
        $this->centre = openCentre('Sunrise', TW_OWNER, 'hospital');
        $this->in = function (Closure $work): mixed {
            app()->forgetScopedInstances();

            return app(CentreContext::class)->run($this->centre->id, $work);
        };
        $this->work = ($this->in)(function (): string {
            $owner = StaffMember::query()->oldest()->firstOrFail();
            $owner->update(['roles' => [...$owner->roles, 'doctor-and-solo-gp']]);
            app(Team::class)->invite(Phone::from(TW_NURSE), 'Nurse', ['nurse'], $owner);
            app(Team::class)->invite(Phone::from(TW_TECH), 'Tech', ['lab-technologist'], $owner);
            StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
            $p = app(PatientBook::class)->register(new PatientDetails('Lerato', 'Khumalo', '1980-04-15', 'female', 'none', null, '+27721533099', 'cash', null, 'yes'), [], 1, $owner);
            $person = Account::forPhone(Phone::from(TW_ME))->people()->create(['first_name' => 'Lerato', 'last_name' => 'Khumalo', 'birth_date' => '1980-04-15', 'relation' => 'self']);
            $this->link = CareLink::create(['person_id' => $person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $p->id, 'checked_at' => now(), 'sees_all' => true])->id;
            $za = Country::of('ZA');
            $setup = app(LabSetup::class);
            $test = $setup->test(null, ['lab_id' => $setup->place(null, 'Ours', true, '', true, $owner)->id, 'name' => 'Potassium', 'tube' => 'gold', 'keep' => 'room', 'hours' => null, 'prepare' => '', 'alone' => false, 'active' => true, 'careful' => false], $za, $owner);
            // Invented numbers, only for this test.
            $setup->parts($test, [['name' => 'Potassium', 'unit' => 'mmol/l', 'kind' => 'number', 'least' => '', 'most' => '', 'ranges' => [['sex' => 'any', 'from' => 0, 'to' => null, 'low' => '3.5', 'high' => '5.1', 'callLow' => '2.5', 'callHigh' => '6.5']]]], null, null, $za, $owner);
            $test->refresh();
            [$this->test, $this->part] = [$test->id, $test->parts[0]['key']];
            $work = app(DemoBench::class)->tube($p, $test, 30, false, $this->centre, $owner);
            app(LabBench::class)->type($work, [$this->part => '4.2'], '', '', false, 0, StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->roles === ['lab-technologist']));
            app(LabBench::class)->release($work->refresh(), [], 1, $this->centre, $owner);

            return $work->id;
        });
        $seen = ($this->in)(fn (): int => LabWork::query()->findOrFail($this->work)->version);
        at($this, TW_OWNER, $this->centre)->post("/centre/tests/letters/{$this->work}/show", ['seen' => $seen, 'head' => 'well', 'next' => 'none', 'lang' => 'en', 'advice' => 'All is well', 'tell' => true])->assertSessionHas('message.kind', 'done');
        $this->mine = fn (): array => ($this->props)(at($this, TW_ME)->get("/me/results/{$this->link}/{$this->work}"))['page']['result'];
        $this->choose = fn (?string $text, array $parts = [], string $who = TW_OWNER): TestResponse => at($this, $who, $this->centre)->post("/centre/tests/letters/words/{$this->test}/ready", ['text' => $text, 'parts' => $parts]);
        $this->words = fn (): array => ($this->props)(at($this, TW_OWNER, $this->centre)->get('/centre/tests/letters/words'))['page'];
        $this->stuck = fn (string $key, string $why = 'word'): TestResponse => at($this, TW_ME)->post("/me/results/{$this->link}/{$this->work}/stuck", ['text' => $key, 'why' => $why]);
    };
});

it('signs nothing by itself: fifty drafts, and a live patient sees none', function (): void {
    expect(app(TestWordDesk::class)->all())->toHaveCount(50)->and(app(TestWordDesk::class)->open())->toBe([]);
    ($this->live)(false);
    expect(app(TestWordDesk::class)->open())->toHaveCount(50);
});

it('lets a doctor with a link and a code sign exactly these words', function (): void {
    $door = ($this->reader)();
    expect(WordReader::query()->sole()->toArray())->not->toHaveKeys(['link_print', 'code_print'])->and(json_encode(WordReader::query()->toBase()->first()))->not->toContain(str_replace('-', '', $door['code']));
    // The link alone opens nothing.
    $this->flushSession();
    $this->get(parse_url($door['link'], PHP_URL_PATH));
    expect(($this->props)($this->get('/reader'))['page'])->toBeNull();
    ($this->say)('yes', ['key' => 'potassium', 'mark' => ($this->now)('potassium')['mark']])->assertSessionHas('message.kind', 'stopped');
    expect(TestTextRead::query()->count())->toBe(0);
    ($this->enter)($door)->assertRedirect('/reader');
    app()->forgetScopedInstances();
    $r = $this->get('/reader')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $page = ($this->props)($r)['page'];
    expect($page)->toMatchArray(['kind' => 'doctor', 'number' => 'MP 0000001', 'left' => 50, 'done' => 0, 'test' => false])->and($page['items'][0]['source'])->toStartWith('https://');
    ($this->say)('yes', ['key' => 'potassium', 'mark' => str_repeat('0', 16)])->assertSessionHas('message.kind', 'stopped');
    ($this->say)('yes', ['key' => 'potassium', 'mark' => ($this->now)('potassium')['mark']])->assertSessionHas('message.kind', 'done');
    expect(($this->now)('potassium'))->toMatchArray(['state' => 'signed', 'by' => 'Naledi Mokoena', 'number' => 'MP 0000001'])->and(array_keys(app(TestWordDesk::class)->open()))->toBe(['potassium']);
    app()->forgetScopedInstances();
    expect(($this->props)($this->get('/reader'))['page'])->toMatchArray(['left' => 49, 'done' => 1]);
});

it('ends the signature with one changed word, and shows the next doctor what is new', function (): void {
    ($this->sign)('potassium', 'sodium');
    $old = ($this->now)('potassium');
    ($this->hq)()->post('/hq/test-words/potassium', ['about' => $old['about'].' Really.', 'why' => $old['why'], 'mark' => $old['mark'], 'old' => 'wrong'])->assertSessionHas('message.kind', 'done');
    expect(($this->now)('potassium')['state'])->toBe('wait')->and(array_keys(app(TestWordDesk::class)->open()))->toBe(['sodium']);
    // Somebody else still has the old words open.
    ($this->hq)()->post('/hq/test-words/potassium', ['about' => 'Something else here.', 'why' => $old['why'], 'mark' => $old['mark'], 'old' => 'stay'])->assertSessionHas('message.kind', 'stopped');
    ($this->enter)(($this->reader)(['name' => 'Pieter Botha', 'number' => 'MP 0000002']));
    app()->forgetScopedInstances();
    $item = collect(($this->props)($this->get('/reader'))['page']['items'])->firstWhere('key', 'potassium');
    expect($item['old'])->toBe(['about' => $old['about'], 'why' => $old['why']])->and($item['about'])->toEndWith('Really.');
    // Somebody said that the old words were wrong. The same words need a new yes.
    ($this->hq)()->post('/hq/test-words/potassium', ['about' => $old['about'], 'why' => $old['why'], 'mark' => $item['mark'], 'old' => 'stay']);
    expect(($this->now)('potassium'))->toMatchArray(['state' => 'asked', 'next' => null]);
});

it('takes the own words of a doctor, a no with a reason, and a yes back', function (): void {
    ($this->enter)(($this->reader)());
    $t = ($this->now)('potassium');
    ($this->say)('yes', ['key' => 'potassium', 'mark' => $t['mark'], 'about' => 'A salt that your heart and muscles need.', 'why' => $t['why']])->assertSessionHas('message.kind', 'done');
    expect(($this->now)('potassium'))->toMatchArray(['about' => 'A salt that your heart and muscles need.', 'state' => 'signed'])->and(TestTextVersion::query()->sole()->by)->toBe('Naledi Mokoena');
    $s = ($this->now)('sodium');
    ($this->say)('no', ['key' => 'sodium', 'mark' => $s['mark'], 'words' => ''])->assertSessionHasErrors('words');
    ($this->say)('no', ['key' => 'sodium', 'mark' => $s['mark'], 'words' => 'Say that it is a salt.'])->assertSessionHas('message.kind', 'done');
    expect(($this->now)('sodium'))->toMatchArray(['state' => 'asked', 'asked' => 'Say that it is a salt.']);
    $mark = ($this->now)('potassium')['mark'];
    ($this->hq)()->post('/hq/test-words/potassium/back', ['why' => 'A mistake', 'mark' => $mark])->assertSessionHas('message.kind', 'done');
    expect(($this->now)('potassium')['state'])->toBe('asked')->and(app(TestWordDesk::class)->open())->toBe([]);
    ($this->hq)()->post('/hq/test-words/potassium/back', ['why' => 'A mistake', 'mark' => $mark])->assertSessionHas('message.kind', 'stopped');
});

it('counts a yes of a test system for nothing on the live one', function (): void {
    ($this->live)(false);
    ($this->sign)('potassium');
    expect(($this->now)('potassium')['state'])->toBe('signed');
    ($this->live)();
    expect(($this->now)('potassium'))->toMatchArray(['state' => 'wait', 'by' => ''])->and(app(TestWordDesk::class)->open())->toBe([]);
});

it('closes after five wrong codes, after the last day, and when HQ closes it', function (): void {
    $door = ($this->reader)();
    foreach (range(1, 5) as $_) {
        ($this->enter)($door, 'AAAAA-AAAAA')->assertSessionHas('message.kind', 'stopped');
    }
    ($this->enter)($door)->assertSessionHas('message.kind', 'stopped');
    expect(WordReader::query()->sole()->stopped_at)->not->toBeNull();

    $door = ($this->reader)(['name' => 'Second Doctor']);
    ($this->enter)($door);
    app()->forgetScopedInstances();
    expect(($this->props)($this->get('/reader'))['page'])->not->toBeNull();
    $session = session()->all();
    $id = WordReader::query()->where('name', 'Second Doctor')->sole()->id;
    ($this->hq)()->post("/hq/test-words/readers/{$id}/stop")->assertSessionHas('message.kind', 'done');
    $this->flushSession();
    app()->forgetScopedInstances();
    expect(($this->props)($this->withSession($session)->get('/reader'))['page'])->toBeNull();

    $door = ($this->reader)(['name' => 'Third Doctor']);
    $this->travel(22)->days();
    ($this->enter)($door)->assertSessionHas('message.kind', 'stopped');
});

it('wants the number of a doctor looked up, and lets nobody else at HQ in', function (): void {
    ($this->hq)()->post('/hq/test-words/readers', ['kind' => 'doctor', 'name' => 'Naledi', 'number' => '', 'looked' => false])->assertSessionHasErrors(['number', 'looked']);
    ($this->hq)()->post('/hq/test-words/readers', ['kind' => 'doctor', 'name' => 'Naledi', 'number' => 'MP 0000001', 'looked' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)()->post('/hq/test-words/readers', ['kind' => 'speaker', 'name' => 'Nomsa Dlamini', 'lang' => 'xx'])->assertSessionHasErrors('lang');
    expect(WordReader::query()->count())->toBe(0);
    ($this->hq)('hq-billing', '0820000002')->get('/hq/test-words')->assertForbidden();
});

it('lets the database change nothing that somebody has said', function (string $table): void {
    ($this->sign)('potassium');
    $t = ($this->now)('potassium');
    app(TestWordDesk::class)->write('potassium', 'New words that are here.', $t['why'], $t['mark'], 'HQ', wrong: true);
    expect(fn () => DB::table($table)->update(['text_key' => 'x']))->toThrow(QueryException::class);
})->with(['test_text_versions', 'test_text_reads']);

it('shows ready words to a patient only after a doctor of the centre said that they fit', function (): void {
    ($this->sign)('potassium');
    ($this->centreWithResult)();
    $page = ($this->words)();
    expect(array_column($page['ready'], 'key'))->toBe(['potassium'])->and($page['tests'][0]['suggest'])->toEqual(['test' => 'potassium', 'parts' => (object) [$this->part => 'potassium']]);
    // A proposal is no words.
    expect(($this->mine)())->toMatchArray(['about' => '', 'why' => '', 'ready' => null]);
    ($this->choose)('potassium', [], TW_NURSE)->assertForbidden();
    ($this->choose)('sodium')->assertSessionHas('message.kind', 'stopped');
    ($this->choose)('potassium', [$this->part => 'potassium', 'nothing' => 'potassium'])->assertSessionHas('message.kind', 'done');
    $t = ($this->now)('potassium');
    $mine = ($this->mine)();
    expect($mine)->toMatchArray(['about' => $t['about'], 'why' => $t['why'], 'ready' => ['keys' => [['key' => 'potassium', 'name' => 'Potassium']], 'signed' => true]])->and($mine['values'][0]['about'])->toBe('');
    ($this->choose)(null, [$this->part => 'potassium']);
    expect(($this->mine)())->toMatchArray(['about' => ''])->and(($this->mine)()['values'][0]['about'])->toBe($t['about']);
    ($this->choose)('potassium', [$this->part => 'potassium']);
    // The signature ends, and so do the words.
    app(TestWordDesk::class)->write('potassium', 'New words that are here.', $t['why'], $t['mark'], 'HQ', wrong: true);
    expect(($this->mine)())->toMatchArray(['about' => '', 'ready' => null])->and(($this->mine)()['values'][0]['about'])->toBe('');
});

it('keeps the own words of a centre, and they win when somebody writes them', function (): void {
    ($this->sign)('potassium');
    ($this->centreWithResult)();
    $own = fn (string $w): TestResponse => at($this, TW_OWNER, $this->centre)->post("/centre/tests/letters/words/{$this->test}", ['about' => $w, 'values' => []]);
    $own('Our own words about it.')->assertSessionHas('message.kind', 'done');
    ($this->choose)('potassium');
    expect(($this->mine)()['about'])->toBe(($this->now)('potassium')['about']);
    ($this->choose)(null);
    expect(($this->mine)())->toMatchArray(['about' => 'Our own words about it.', 'ready' => null]);
    ($this->choose)('potassium');
    $own('Better own words about it.');
    expect(($this->mine)()['about'])->toBe('Better own words about it.');
});

it('is as before while the update is off', function (): void {
    ($this->sign)('potassium');
    ($this->centreWithResult)();
    ($this->choose)('potassium');
    ($this->turn)(['laboratory', 'lab-results', 'plain-results']);
    expect(($this->words)()['ready'])->toBeNull()->and(($this->mine)())->toMatchArray(['about' => '', 'ready' => null]);
    ($this->choose)('potassium')->assertNotFound();
    ($this->stuck)('potassium')->assertNotFound();
});

it('counts what is not understood once, without a name, and only for words on the page', function (): void {
    ($this->sign)('potassium', 'sodium');
    ($this->centreWithResult)();
    ($this->stuck)('potassium')->assertNotFound();
    ($this->choose)('potassium');
    ($this->stuck)('sodium')->assertNotFound();
    ($this->stuck)('potassium', 'I am ill')->assertSessionHasErrors('why');
    ($this->stuck)('potassium')->assertSessionHas('message.kind', 'done');
    ($this->stuck)('potassium', 'long')->assertSessionHas('message.kind', 'done');
    $row = TestTextStuck::query()->sole();
    expect(array_keys($row->getAttributes()))->toEqualCanonicalizing(['id', 'text_key', 'mark', 'lang', 'why', 'print', 'created_at'])->and($row->print)->not->toContain(Account::forPhone(Phone::from(TW_ME))->id);
    $page = ($this->props)(($this->hq)()->get('/hq/test-words'))['page'];
    expect($page['numbers'])->toMatchArray(['all' => 50, 'signed' => 2, 'stuck' => 1])->and(collect($page['rows'])->firstWhere('key', 'potassium')['stuckWhy'])->toEqual((object) ['There is a word that I do not know' => 1]);
    // Other words: nobody has got stuck in those yet.
    $t = ($this->now)('potassium');
    app(TestWordDesk::class)->write('potassium', 'New words that are here.', $t['why'], $t['mark'], 'HQ', wrong: true);
    expect(($this->props)(($this->hq)()->get('/hq/test-words'))['page']['numbers']['stuck'])->toBe(0);
});

it('gives the app the same', function (): void {
    ($this->sign)('potassium');
    ($this->centreWithResult)();
    ($this->choose)('potassium');
    app()->forgetScopedInstances();
    $this->withoutMiddleware(KnowThePerson::class)->actingAs(Account::forPhone(Phone::from(TW_ME)), 'sanctum')->postJson("/api/v1/me/results/{$this->link}/{$this->work}/stuck", ['text' => 'potassium', 'why' => 'what'])->assertOk()->assertJsonPath('page.result.ready.signed', true);
    expect(TestTextStuck::query()->sole()->why)->toBe('what');
});

it('gives signed words to native speakers, and needs two of them', function (): void {
    ($this->sign)('potassium');
    app()->forgetScopedInstances();
    $en = ($this->now)('potassium')['about'];
    $id = 'w'.substr(hash('sha256', $en), 0, 15);
    expect(app(WordRules::class)->words()[$id])->toMatchArray(['place' => 'tests', 'careful' => true]);
    ($this->enter)(($this->reader)(['kind' => 'speaker', 'name' => 'Nomsa Dlamini', 'lang' => 'zu']));
    app()->forgetScopedInstances();
    $page = ($this->props)($this->get('/reader'))['page'];
    expect($page)->toMatchArray(['kind' => 'speaker', 'lang' => 'zu'])->and($page['items'][0])->toMatchArray(['id' => $id, 'en' => $en, 'text' => '', 'two' => true]);
    // A speaker signs no medical words.
    ($this->say)('yes', ['key' => 'sodium', 'mark' => ($this->now)('sodium')['mark']])->assertSessionHas('message.kind', 'stopped');
    ($this->say)('word', ['id' => $id, 'version' => 0, 'text' => 'Amagama ayisibonelo'])->assertSessionHas('message.kind', 'done');
    expect(app(Languages::class)->texts('zu'))->not->toHaveKey($en);
    ($this->say)('word', ['id' => $id, 'version' => WordText::query()->sole()->version])->assertSessionHas('message.kind', 'stopped');
    ($this->enter)(($this->reader)(['kind' => 'speaker', 'name' => 'Sipho Zulu', 'lang' => 'zu']));
    ($this->say)('word', ['id' => $id, 'version' => WordText::query()->sole()->version])->assertSessionHas('message.kind', 'done');
    app()->forgetScopedInstances();
    expect(app(Languages::class)->texts('zu')[$en])->toBe('Amagama ayisibonelo');
    // Without the signature of the doctor the translation is gone too.
    $t = ($this->now)('potassium');
    app(TestWordDesk::class)->write('potassium', 'New words that are here.', $t['why'], $t['mark'], 'HQ', wrong: true);
    app()->forgetScopedInstances();
    expect(app(Languages::class)->texts('zu'))->not->toHaveKey($en);
});

it('keeps every text short, with a source, and names no test twice', function (): void {
    $rules = app(TestWordRules::class);
    expect(count(app(TestWordDesk::class)->names()))->toBe(array_sum(array_map(fn (array $d): int => 1 + count($d['also']), $rules->drafts())));
    foreach ($rules->drafts() as $d) {
        expect(mb_strlen($d['about']))->toBeLessThanOrEqual($rules->number('most'))->and($d['source'])->toStartWith('https://');
    }
});

it('has a demo that fills all of it', function (): void {
    ($this->live)(false);
    ($this->hq)();
    Update::query()->delete();
    $this->artisan('demo:centre', ['phone' => TW_OWNER, 'name' => 'Ready', '--letters' => TW_ME, '--ready-words' => true])->assertSuccessful();
    $page = ($this->props)(($this->hq)()->get('/hq/test-words'))['page'];
    expect($page['numbers'])->toMatchArray(['asked' => 1])->and($page['numbers']['signed'])->toBeGreaterThan(25)->and($page['numbers']['stuck'])->toBeGreaterThan(10);
    expect(DB::table('plain_tests')->count())->toBe(0);
    ($this->live)();
    expect(app(TestWordDesk::class)->open())->toBe([]);
});
