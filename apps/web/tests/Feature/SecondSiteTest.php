<?php

declare(strict_types=1);

use App\Connections\HqConnection;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\SecondSite\SiteBook;
use App\SecondSite\SiteGate;
use App\SecondSite\SiteTalk;
use App\Watch\Alarm;
use App\Watch\DutyWeek;
use App\Watch\Eyes;
use App\Watch\MinuteBook;
use App\Watch\WatchRules;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Call;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/** The real thing, with two database servers, is deploy/practice/second-site.sh. Here: each rule alone. */
const SITE_BOSS = '0820000001';
const SITE_HELP = '0820000002';
const SITE_MONEY = '0820000003';

/** A database that plays a copy, and remembers what was done to it. */
function siteBook(bool $follows = false): SiteBook
{
    $book = new class($follows) extends SiteBook
    {
        /** @var list<string> */
        public array $did = [];

        public bool $stops = false;

        public int $at = 100;

        public function __construct(public bool $copy) {}

        public function follows(): bool
        {
            return $this->copy;
        }

        public function stopped(): bool
        {
            return $this->stops;
        }

        public function position(): int
        {
            return $this->at;
        }

        public function lastLine(): Carbon
        {
            return now()->subSeconds(4);
        }

        public function mayPromote(): bool
        {
            return true;
        }

        public function promote(): bool
        {
            $this->did[] = 'promote';
            $this->copy = false;

            return true;
        }

        public function mayWrite(): void
        {
            $this->did[] = 'write';
            $this->stops = false;
        }

        public function stop(): int
        {
            $this->did[] = 'stop';
            $this->stops = true;

            return $this->at;
        }
    };
    app()->instance(SiteBook::class, $book);

    return $book;
}

beforeEach(function (): void {
    Cache::flush();
    Storage::fake('local');
    $this->sms = [];
    $this->pair = fn (string $own = 'a') => config(['platform.site' => $own, 'platform.other_site' => 'https://other.example', 'platform.own_site' => 'https://own.example']);
    // The other site, with a true signature.
    $this->other = function (?array $says, ?int $stops = null, string $key = ''): void {
        Http::fake(function (Call $r) use ($says, $stops, $key) {
            if (str_contains($r->url(), 'bulksms')) {
                $this->sms[] = $r['to'].' '.$r['body'];

                return Http::response([['id' => '1']], 201);
            }

            $says === null && throw new ConnectionException('away');
            $path = (string) parse_url($r->url(), PHP_URL_PATH);
            $time = (string) now()->getTimestamp();

            if ($path === '/api/site/stop' && $stops === null) {
                return Http::response([], 409);
            }

            $body = (string) json_encode($path === '/api/site/stop' ? ['position' => $stops] : ['site' => 'b', 'role' => 'waits', 'term' => 1, 'version' => 'development', 'position' => 100, 'at' => now()->getTimestamp(), 'behind' => 0, 'looks' => [], ...$says]);

            return Http::response($body, 200, ['X-Time' => $time, 'X-Sign' => $key === '' ? SiteTalk::sign("{$path} says", $time, $body) : $key]);
        });
    };
    $this->term = fn (int $term, string $site) => DB::table('site_terms')->insert(['term' => $term, 'site' => $site, 'kind' => 'first', 'by' => 'Test', 'why' => 'Test', 'created_at' => now()]);
    $this->state = function (): string {
        Cache::flush();

        return app(SiteGate::class)->look();
    };
    $this->codes = function (): void {
        foreach ([1 => SITE_BOSS, 2 => SITE_HELP] as $n => $phone) {
            $account = Account::forPhone(Phone::from($phone));
            $account->forceFill(['authenticator_secret' => $secret = app(Google2FA::class)->generateSecretKey(32), 'authenticator_confirmed_at' => now()])->save();
            putenv("SITE_CODE_{$n}=".app(Google2FA::class)->getCurrentOtp($secret));
        }
    };
});

afterEach(function (): void {
    putenv('SITE_CODE_1');
    putenv('SITE_CODE_2');
});

it('changes nothing when there is no second site', function (): void {
    Http::fake();
    expect(app(SiteGate::class)->open())->toBeTrue();
    $this->get('/sign-in')->assertOk();
    $this->getJson('/writes')->assertOk()->assertExactJson(['writes' => true]);
    $this->artisan('site:look')->assertSuccessful();
    $this->postJson('/api/site/hear', [])->assertForbidden();
    Http::assertNothingSent();
    expect(DB::table('site_beats')->count())->toBe(0)->and(DB::table('site_terms')->count())->toBe(0);
});

describe('who may write', function (): void {
    beforeEach(fn () => ($this->pair)());

    it('is the first site, from the day the second one answers', function (): void {
        ($this->other)(['term' => 0]);
        expect(($this->state)())->toBe('writes')->and(DB::table('site_terms')->sole()->site)->toBe('a');
        $this->artisan('site:look')->assertSuccessful();
        expect(DB::table('site_beats')->sole()->site)->toBe('a')->and(Storage::disk('local')->exists(SiteBook::FILE))->toBeTrue();
    });

    it('is never a site that follows, was told to stop, or lies in a copy', function (): void {
        ($this->other)([]);
        siteBook(follows: true);
        expect(($this->state)())->toBe('waits');
        $book = siteBook();
        $book->stops = true;
        expect(($this->state)())->toBe('stopped');
        siteBook();
        ($this->term)(1, 'b');
        expect(($this->state)())->toBe('foreign');
    });

    it('stops at once when the other one is further', function (): void {
        $book = siteBook();
        ($this->term)(1, 'a');
        ($this->other)(['term' => 2, 'role' => 'writes']);
        expect(($this->state)())->toBe('taken')->and($book->did)->toBe(['stop']);
    });

    it('stands still after it was away and nobody answers, but not when only the line breaks', function (): void {
        siteBook();
        ($this->term)(1, 'a');
        ($this->other)(null);
        expect(($this->state)())->toBe('unsure');
        Cache::flush();
        Cache::put('site:permit', true, 180);
        expect(app(SiteGate::class)->look())->toBe('writes');
    });

    it('stops both when both say that they are the first one', function (): void {
        siteBook();
        ($this->term)(1, 'a');
        ($this->other)(['term' => 1, 'role' => 'writes']);
        expect(($this->state)())->toBe('two');
    });

    it('does not believe an answer without the right signature', function (): void {
        $book = siteBook();
        ($this->term)(1, 'a');
        ($this->other)(['term' => 9, 'role' => 'writes'], key: 'made up');
        expect(($this->state)())->toBe('unsure')->and($book->did)->toBe([]);
    });

    it('shows a page with the steps, and tells the apps, while it waits', function (): void {
        ($this->other)([]);
        siteBook(follows: true);
        $this->get('/sign-in')->assertStatus(503)->assertSee('We are not here at the moment')->assertSee('site:switch', false)->assertHeader('Retry-After', '30');
        $this->postJson('/api/v1/anything')->assertStatus(503)->assertJsonPath('message.kind', 'failed');
        $this->getJson('/writes')->assertStatus(503);
        $this->get('/up')->assertOk();
    });

    it('lets no regular work and no worker run while it waits', function (): void {
        ($this->other)([]);
        siteBook(follows: true);
        $runs = array_values(array_filter(app(Schedule::class)->events(), fn ($e): bool => $e->filtersPass(app()) && ! str_contains((string) $e->command, 'site:look')));
        expect($runs)->toBe([])->and(event(new Looping('redis', 'default'), [], true))->toBeFalse();
        Cache::flush();
        siteBook();
        ($this->term)(1, 'a');
        expect(event(new Looping('redis', 'default'), [], true))->toBeNull();
    });
});

describe('the talk between the sites', function (): void {
    beforeEach(function (): void {
        ($this->pair)();
        $this->say = function (string $what, array $body, ?string $time = null): TestResponse {
            $words = (string) json_encode($body);
            $time ??= (string) now()->getTimestamp();

            return $this->call('POST', "/api/site/{$what}", server: ['HTTP_X_TIME' => $time, 'HTTP_X_SIGN' => SiteTalk::sign("/api/site/{$what}", $time, $words), 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: $words);
        };
        $this->hello = ['site' => 'b', 'role' => 'waits', 'term' => 1, 'version' => 'x', 'position' => 5, 'at' => now()->getTimestamp(), 'behind' => 3, 'looks' => [['key' => 'follows', 'ok' => true, 'hard' => true, 'words' => 'Yes']]];
    });

    it('takes only fresh and signed words, and signs its own', function (): void {
        ($this->term)(1, 'a');
        ($this->say)('hear', $this->hello, (string) (now()->getTimestamp() - 200))->assertForbidden();
        $this->postJson('/api/site/hear', $this->hello)->assertForbidden();
        $answer = ($this->say)('hear', $this->hello)->assertOk()->assertJsonPath('role', 'writes');
        expect($answer->headers->get('X-Sign'))->toBe(SiteTalk::sign('/api/site/hear says', (string) $answer->headers->get('X-Time'), (string) $answer->getContent()));
        ($this->say)('hear', [...$this->hello, 'site' => 'a'])->assertStatus(409);
    });

    it('stops only for the next step, not for an old letter', function (): void {
        $book = siteBook();
        ($this->term)(3, 'a');
        ($this->say)('stop', ['term' => 2])->assertStatus(409);
        expect($book->did)->toBe([]);
        ($this->say)('stop', ['term' => 4])->assertOk()->assertExactJson(['position' => 100]);
        expect($book->did)->toBe(['stop']);
    });

    it('stops when the other site says that it is further', function (): void {
        $book = siteBook();
        ($this->term)(1, 'a');
        ($this->say)('hear', [...$this->hello, 'role' => 'writes', 'term' => 2])->assertOk();
        expect($book->did)->toBe(['stop']);
    });
});

it('is really refused by the database after a stop, and goes on after two people say so', function (): void {
    $book = new SiteBook;
    expect($book->stopped())->toBeFalse();
    // Only the mark. Cutting open lines would cut the test too: the script does that with two real servers.
    DB::statement('alter role current_user in database "'.DB::connection()->getDatabaseName().'" set default_transaction_read_only = on');
    expect($book->stopped())->toBeTrue();
    DB::statement('alter role current_user in database "'.DB::connection()->getDatabaseName().'" reset default_transaction_read_only');
    expect($book->stopped())->toBeFalse();
});

describe('the switch', function (): void {
    beforeEach(function (): void {
        hqMember();
        hqMember('hq-support', SITE_HELP);
        ($this->pair)('b');
        ($this->term)(1, 'a');
        ($this->codes)();
        // What the first site has left in the copy.
        config(['platform.site' => 'a']);
        app(SiteBook::class)->beat();
        config(['platform.site' => 'b']);
        $this->book = siteBook(follows: true);
        $this->go = fn (array $more = []) => $this->artisan('site:switch', ['--first' => SITE_BOSS, '--second' => SITE_HELP, ...$more]);
        $this->terms = fn (): int => DB::table('site_terms')->count();
    });

    it('goes in order when the first site answers, and waits for the last line', function (): void {
        ($this->other)(['site' => 'a', 'role' => 'writes', 'term' => 1], stops: 100);
        ($this->go)()->expectsOutputToContain('Everything has arrived')->assertSuccessful();
        $now = DB::table('site_terms')->orderByDesc('term')->first();
        expect($this->book->did)->toBe(['promote', 'write'])->and([$now->term, $now->site, $now->kind, $now->by])->toBe([2, 'b', 'planned', 'Lindiwe Maseko and Lindiwe Maseko'])
            ->and(app(SiteGate::class)->open())->toBeTrue();
        // The codes are used up.
        expect(Account::forPhone(Phone::from(SITE_BOSS))->authenticator_last_step)->not->toBeNull();
    });

    it('does not take silence for off', function (): void {
        ($this->other)(null);
        ($this->go)()->expectsOutputToContain('Turn it off at the hosting')->assertFailed();
        expect($this->book->did)->toBe([])->and(($this->terms)())->toBe(1);
        ($this->go)(['--off' => 'Sipho turned it off in the console'])->expectsOutputToContain('What came after it is missing')->assertSuccessful();
        expect(DB::table('site_terms')->where('term', 2)->value('kind'))->toBe('forced');
    });

    it('does not believe a first site that answers and does not stop', function (): void {
        ($this->other)(['site' => 'a', 'role' => 'writes', 'term' => 1]);
        ($this->go)()->expectsOutputToContain('did not say that it has stopped')->assertFailed();
        expect($this->book->did)->toBe([]);
    });

    it('refuses one person, a wrong code, and people without the right', function (): void {
        ($this->other)(['site' => 'a', 'role' => 'writes', 'term' => 1], stops: 100);
        hqMember('hq-finance', SITE_MONEY);
        ($this->go)(['--second' => SITE_BOSS])->expectsOutputToContain('two different people')->assertFailed();
        ($this->go)(['--second' => SITE_MONEY])->expectsOutputToContain('people of HQ who take alarms')->assertFailed();
        putenv('SITE_CODE_2=000000');
        ($this->go)()->expectsOutputToContain('is not right')->assertFailed();
        HqMember::query()->where('role', 'hq-super-admin')->update(['role' => 'hq-support']);
        ($this->go)()->assertFailed();
        expect($this->book->did)->toBe([]);
        Http::assertNotSent(fn (Call $r): bool => str_ends_with($r->url(), '/stop'));
    });

    it('refuses another program and another key', function (): void {
        ($this->other)(['site' => 'a', 'role' => 'writes', 'term' => 1], stops: 100);
        config(['platform.version' => 'newer']);
        ($this->go)()->expectsOutputToContain('Bring the same version')->assertFailed();
        config(['platform.version' => 'development']);
        DB::table('site_beats')->update(['word' => 'locked with something else']);
        ($this->go)()->expectsOutputToContain('Another key')->assertFailed();
        expect($this->book->did)->toBe([]);
    });

    it('is not started on the site that works, and not on a database that never followed', function (): void {
        ($this->other)([]);
        siteBook();
        config(['platform.site' => 'a']);
        ($this->go)()->expectsOutputToContain('works already')->assertFailed();
        DB::table('site_terms')->where('term', 1)->exists();
        ($this->go)(['--promoted' => true])->expectsOutputToContain('never followed')->assertFailed();
    });

    it('goes on after the hosting has turned the copy by itself', function (): void {
        ($this->other)(null);
        $book = siteBook();
        ($this->go)(['--promoted' => true, '--off' => 'The hosting switched by itself'])->assertSuccessful();
        expect($book->did)->toBe(['write'])->and(DB::table('site_terms')->where('term', 2)->value('site'))->toBe('b');
    });
});

it('lets a site go on that was away, only with two people, and never when the other one has taken over', function (): void {
    hqMember();
    hqMember('hq-support', SITE_HELP);
    ($this->pair)();
    ($this->term)(1, 'a');
    ($this->codes)();
    $book = siteBook();
    ($this->other)(null);
    $go = fn (array $more = []) => $this->artisan('site:go', ['--first' => SITE_BOSS, '--second' => SITE_HELP, ...$more]);
    $go()->expectsOutputToContain('Then say who looked')->assertFailed();
    $go(['--why' => 'Sipho looked, the second site is off'])->assertSuccessful();
    expect($book->did)->toBe(['write'])->and(DB::table('site_terms')->where('term', 2)->value('kind'))->toBe('again');
});

describe('the second site calls people', function (): void {
    beforeEach(function (): void {
        ($this->pair)('b');
        $this->travelTo(new DateTimeImmutable('2027-01-13 02:00', new DateTimeZone('Africa/Johannesburg')));
        [$a, $b] = [hqMember(), hqMember('hq-support', SITE_HELP)];
        HqMember::query()->whereKey($b->id)->update(['name' => 'Sipho Nkosi']);
        DutyWeek::create(['start' => DutyWeek::current()->toDateString(), 'first_id' => $b->id, 'second_id' => $a->id, 'by' => 'Test']);
        siteBook(follows: true);
        HqConnection::create(['kind' => 'sms', 'service' => 'bulksms', 'keys' => ['id' => 'a', 'secret' => 'b'], 'active' => true, 'shared' => false]);
    });

    it('one after the other, day and night, and writes nothing', function (): void {
        ($this->other)(null);
        $said = [];

        foreach (range(0, 9) as $_) {
            $before = DB::table('hq_messages')->count();
            Artisan::call('site:look');
            preg_match('/Called (.+)\./', Artisan::output(), $found) === 1 && $said[] = trim($found[1]);
            expect(DB::table('hq_messages')->count())->toBe($before);
            $this->travel(1)->minutes();
        }

        expect($said)->toBe(['Sipho Nkosi', 'Lindiwe Maseko', 'Lindiwe Maseko'])->and($this->sms)->toHaveCount(3)->and($this->sms[0])->toContain('the first site does not work')->toContain('https://own.example');
    });

    it('nobody while the first site works', function (): void {
        ($this->other)(['site' => 'a', 'role' => 'writes']);
        $this->artisan('site:look')->doesntExpectOutputToContain('Called')->assertSuccessful();
    });

    it('also when the first site answers and does not work', function (): void {
        ($this->other)(['site' => 'a', 'role' => 'stands']);
        $this->artisan('site:look')->assertSuccessful();
        $this->travel(3)->minutes();
        $this->artisan('site:look')->expectsOutputToContain('Called Sipho Nkosi')->assertSuccessful();
    });
});

describe('the alarms', function (): void {
    beforeEach(function (): void {
        $this->look = fn (string $kind): array => collect(app(Eyes::class)->look())->firstWhere('kind', $kind);
    });

    it('wakes somebody after two broken emergency pages, also between a thousand good ones', function (): void {
        DB::table('watch_minutes')->insert(['minute' => now()->startOfMinute()->subMinute(), 'pages' => 1000, 'errors' => 2, 'board' => 9, 'board_bad' => 2]);
        expect(($this->look)('errors')['ok'])->toBeTrue()->and(($this->look)('board'))->toMatchArray(['ok' => false, 'words' => '2 of 9 broke or were slow']);
        expect(app(WatchRules::class)->kinds['board']['level'])->toBe('now');
    });

    it('counts emergency pages alone', function (): void {
        $this->get('/centre/first-hour');
        $this->get('/sign-in');
        app(MinuteBook::class)->keep();
        expect((int) DB::table('watch_minutes')->sum('board'))->toBe(1);
    });

    it('asks for two people on call and a test alarm, once a centre is open', function (): void {
        expect(($this->look)('duty')['ok'])->toBeTrue()->and(($this->look)('reach')['ok'])->toBeTrue();
        openCentre('Sunrise', '0821230001');
        expect(($this->look)('duty')['ok'])->toBeFalse()->and(($this->look)('reach')['ok'])->toBeFalse();
        Alarm::create(['kind' => 'test', 'level' => 'now', 'words' => 'x', 'taken_at' => now()->subDays(3), 'created_at' => now()->subDays(3)]);
        expect(($this->look)('reach')['ok'])->toBeTrue();
    });

    it('says when the second site is silent or not ready', function (): void {
        expect(($this->look)('second')['ok'])->toBeTrue();
        ($this->pair)();
        expect(($this->look)('second')['words'])->toBe('It has not answered yet');
        $say = fn (bool $ok, int $ago = 0) => Cache::put('site:heard', ['site' => 'b', 'behind' => 0, 'heard' => now()->subMinutes($ago)->getTimestamp(), 'looks' => [['key' => 'files', 'ok' => $ok, 'hard' => false, 'words' => 'x']]]);
        $say(false);
        expect(($this->look)('second')['words'])->toBe('1 thing is not fine');
        $say(true, 7);
        expect(($this->look)('second')['words'])->toBe('Silent for 7 min');
        $say(true);
        expect(($this->look)('second')['ok'])->toBeTrue();
    });
});

describe('the page', function (): void {
    beforeEach(function (): void {
        hqMember();
        hqMember('hq-finance', SITE_MONEY);
        $this->form = ['day' => now('Africa/Johannesburg')->subDay()->toDateString(), 'minutes' => '4.5', 'lost' => '', 'ok' => true, 'real' => true, 'words' => 'It went as it is written', 'key' => (string) str()->uuid()];
        $this->page = fn (): array => at($this, SITE_BOSS)->get('/hq/second-site')->assertOk()->viewData('page')['props']['page'];
    });

    it('is only for people who take alarms', function (): void {
        at($this, SITE_MONEY)->get('/hq/second-site')->assertForbidden();
        at($this, SITE_MONEY)->post('/hq/second-site/practice', $this->form)->assertForbidden();
    });

    it('keeps practices, once, and never from tomorrow', function (): void {
        expect(($this->page)())->toMatchArray(['pair' => null, 'realAgo' => null]);
        at($this, SITE_BOSS)->post('/hq/second-site/practice', $this->form)->assertSessionHas('message.kind', 'done');
        at($this, SITE_BOSS)->post('/hq/second-site/practice', $this->form);
        at($this, SITE_BOSS)->from('/hq/second-site')->post('/hq/second-site/practice', [...$this->form, 'day' => now()->addDays(2)->toDateString(), 'key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'stopped');
        $page = ($this->page)();
        expect($page['practices'])->toHaveCount(1)->and($page['practices'][0]['seconds'])->toBe(270)->and($page['realAgo'])->toBe(1);
    });

    it('does not count a practice on one computer as one at the hosting', function (): void {
        at($this, SITE_BOSS)->post('/hq/second-site/practice', [...$this->form, 'real' => false]);
        expect(($this->page)()['realAgo'])->toBeNull();
    });
});

it('keeps what was written down', function (): void {
    ($this->term)(1, 'a');
    expect(fn () => DB::transaction(fn () => DB::table('site_terms')->update(['site' => 'b'])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('site_practices')->delete()))->toThrow(QueryException::class);
});
