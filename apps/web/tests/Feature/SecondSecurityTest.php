<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Http\Middleware\OwnLimit;
use App\Identity\Account;
use App\Identity\Phone;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Updates\UpdateRules;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The second security test, of December 2026. The first one asks who gets in. This one asks what somebody can break who is in:
 * looking changes nothing, senseless words never lead to an error page, and the database gives the program no more than it needs.
 * Made by us. It does not replace a test by people from outside.
 */
const TWO_ALL = '0821400001';
const TWO_HQ = '0820000001';
const TWO_VENDOR = '0821400009';

beforeEach(function (): void {
    Storage::fake('local');
    $this->withoutMiddleware(OwnLimit::class);
    config(['platform.demo' => true]);
});

/** Somebody with every role in a centre with everything in it, and all new functions on. */
function everythingOpen(object $test): array
{
    $test->artisan('demo:centre', ['phone' => TWO_ALL, 'name' => 'Theirs', '--finance' => '', '--scripts' => true, '--talks' => true, '--steps' => true, '--specialists' => true, '--trips' => '', '--beds' => '', '--coming' => '', '--operations' => '', '--theatre' => true, '--first-days' => true, '--country-rules' => true, '--local-money' => true, '--library' => true, '--lessons' => true, '--own-free' => true, '--local-lab' => true, '--theatre-stock' => '', '--monitors' => true, '--count' => true, '--sleep' => true, '--access' => '', '--cleans' => '', '--news' => '', '--round' => '', '--nurse' => '', '--day' => '', '--home' => true, '--after' => true, '--close' => true, '--lead' => '', '--stay-bill' => '', '--bill-check' => true, '--failures' => true, '--ward-pilot' => true, '--ward-plan' => true, '--money-day' => true, '--hospital-app' => true, '--claims' => '', '--stay-claims' => true, '--jobs' => '', '--says' => '', '--hospital-report' => true, '--medicines' => '', '--cases' => '', '--paper' => true, '--shelf' => true, '--cupboards' => '', '--scans' => true, '--giving' => true, '--ambulances' => '', '--first-hour' => '', '--emergency-board' => true, '--after-care' => ''])->assertSuccessful();

    foreach (array_keys(app(UpdateRules::class)->all) as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    // All of it was written a second ago in one go, so the database has not counted it yet, and would choose slow ways.
    DB::statement('set local enable_nestloop = off');
    $centre = Centre::query()->where('name', 'Theirs')->sole();
    $in = fn (Closure $work): mixed => app(CentreContext::class)->run($centre->id, $work);
    $roles = array_column(array_filter(json_decode((string) file_get_contents(base_path('../../packages/domain/roles.json')), true), fn (array $r): bool => in_array($r['group'], ['centre', 'care-team', 'laboratory', 'hospital'], true)), 'key');
    $in(fn () => DB::table('staff_members')->where('id', StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner())->id)->update(['roles' => json_encode($roles)]));
    $ids = $in(fn (): array => array_filter(array_map(fn (string $t): ?string => ($id = DB::table($t)->value('id')) === null ? null : (string) $id, addressTables())));

    return [$centre, $in, $ids];
}

/** @return list<string> Names of the fields that an address reads, taken from the text of the program */
function fieldsOf(Route $route): array
{
    [$class, $action] = array_pad(explode('@', (string) $route->getAction('controller')), 2, '__invoke');

    if (! class_exists($class)) {
        return [];
    }

    $of = new ReflectionClass($class);
    $text = function (ReflectionMethod $m): string {
        return implode('', array_slice((array) file((string) $m->getFileName()), $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1));
    };
    $words = $text($of->getMethod($action));

    foreach ($of->getMethod($action)->getParameters() as $p) {
        $type = $p->getType();
        // A form with rules of its own.
        $type instanceof ReflectionNamedType && method_exists($type->getName(), 'rules') && $words .= file_get_contents((string) (new ReflectionClass($type->getName()))->getFileName());
    }

    preg_match_all('/\$this->(\w+)\(/', $words, $calls);

    foreach (array_unique($calls[1]) as $call) {
        $of->hasMethod($call) && ! str_contains((string) $of->getMethod($call)->getFileName(), '/vendor/') && $words .= $text($of->getMethod($call));
    }

    preg_match_all("/'([a-zA-Z_]+)' => \[/", $words, $rules);
    preg_match_all("/(?:input|string|boolean|integer|date|query)\('([a-zA-Z_]+)'/", $words, $reads);

    return array_values(array_unique([...$rules[1], ...$reads[1]]));
}

/**
 * Sends the same senseless thing into every field of every address.
 *
 * @param  callable(): mixed  $who
 * @param  array<string, string>  $ids
 * @return list<string> What broke
 */
function broken(object $test, string $start, callable $who, array $ids, mixed $sent): array
{
    $broken = [];

    foreach (allRoutes($start) as [$route, $method]) {
        DB::beginTransaction();

        try {
            $who();
            $answer = $test->from('/x')->call($method, addressOf($route, $ids), array_fill_keys(fieldsOf($route), $sent));
            $answer->getStatusCode() >= 500 && $broken[] = "{$method} {$route->uri()}: ".mb_substr((string) $answer->exception?->getMessage(), 0, 160).' at '.basename((string) $answer->exception?->getFile()).':'.$answer->exception?->getLine();
        } finally {
            while (DB::transactionLevel() > 1) {
                DB::rollBack();
            }
        }
    }

    return $broken;
}

it('answers a list where one word belongs with a mistake of the sender, on every address of a centre', function (): void {
    [$centre, , $ids] = everythingOpen($this);
    expect(broken($this, 'centre', fn () => at($this, TWO_ALL, $centre), $ids, ['a' => ['b' => ['c']]]))->toBe([]);
});

it('does the same for patients, vendors, HQ and people without an account', function (string $start, string $phone): void {
    hqMember('hq-super-admin', TWO_HQ);
    $this->artisan('demo:shop', ['phone' => TWO_VENDOR])->assertSuccessful();
    $phone === '' || Account::forPhone(Phone::from($phone));
    $who = $phone === '' ? fn () => auth()->logout() : fn () => at($this, $phone);

    foreach ([['a' => ['b' => ['c']]], "x\0y'\"<b>", '99999999999999999999', '0000-00-00'] as $sent) {
        expect(broken($this, $start, $who, [], $sent))->toBe([]);
    }
})->with([['me', '0834000001'], ['vendor', TWO_VENDOR], ['hq', TWO_HQ], ['reviewer', ''], ['api/v1', '0834000001']]);

it('does the same for partners, on both sides', function (): void {
    hqMember('hq-super-admin', TWO_HQ);
    $this->artisan('demo:partner', ['phone' => TWO_VENDOR])->assertSuccessful();
    $ids = array_filter(array_map(fn (string $t): string => (string) DB::table($t)->value('id'), array_filter(addressTables(), fn (string $t): bool => str_starts_with($t, 'partner'))));
    expect($ids)->toHaveCount(5);
    $partner = fn () => at($this, TWO_VENDOR)->withSession(['partner_id' => $ids['partner']]);
    $partner()->get('/partner/money')->assertOk();

    foreach ([['a' => ['b' => ['c']]], "x\0y'\"<b>", '99999999999999999999', '0000-00-00'] as $sent) {
        expect(broken($this, 'partner', $partner, $ids, $sent))->toBe([])->and(broken($this, 'hq/partners', fn () => at($this, TWO_HQ), $ids, $sent))->toBe([]);
    }
});

it('does the same for agents, on both sides', function (): void {
    hqMember('hq-super-admin', TWO_HQ);
    $this->artisan('demo:agent', ['phone' => TWO_VENDOR])->assertSuccessful();
    $ids = array_filter(array_map(fn (string $t): string => (string) DB::table($t)->value('id'), array_filter(addressTables(), fn (string $t): bool => str_starts_with($t, 'agent'))));
    at($this, TWO_HQ)->post('/hq/agents/plans', ['from' => now()->addMonth()->format('Y-m'), 'percents' => [10], 'months' => '0', 'words' => 'Talked about with the owner.']);
    $ids['agentplan'] = (string) DB::table('agent_plans')->value('id');
    expect($ids)->toHaveCount(2);
    at($this, TWO_VENDOR)->get('/agent/money')->assertOk();
    at($this, TWO_HQ)->post('/hq/share-library', ['for' => 'nurses', 'title' => 'One', 'text' => 'Two', 'ask' => 'Three?', 'tag' => 'four']);
    $ids['sharepost'] = (string) DB::table('share_posts')->value('id');

    foreach ([['a' => ['b' => ['c']]], "x\0y'\"<b>", '99999999999999999999', '0000-00-00'] as $sent) {
        expect(broken($this, 'agent', fn () => at($this, TWO_VENDOR), $ids, $sent))->toBe([])->and(broken($this, 'hq/agents', fn () => at($this, TWO_HQ), $ids, $sent))->toBe([])->and(broken($this, 'hq/share-library', fn () => at($this, TWO_HQ), $ids, $sent))->toBe([]);
    }
});

it('does the same for questions and leads', function (): void {
    hqMember('hq-super-admin', TWO_HQ);
    $this->postJson('/ask/call', ['name' => 'Anele', 'phone' => '0821980009', 'kind' => 'centre'])->assertOk();
    at($this, TWO_HQ)->post('/hq/questions/answers', ['side' => 'site', 'question' => 'One?', 'answer' => 'Two']);
    $ids = ['lead' => (string) DB::table('leads')->value('id'), 'askanswer' => (string) DB::table('ask_answers')->value('id')];

    foreach ([['a' => ['b' => ['c']]], "x\0y'\"<b>", '99999999999999999999', '0000-00-00'] as $sent) {
        expect(broken($this, 'hq/leads', fn () => at($this, TWO_HQ), $ids, $sent))->toBe([])->and(broken($this, 'hq/questions', fn () => at($this, TWO_HQ), $ids, $sent))->toBe([])->and(broken($this, 'ask', fn () => at($this, TWO_HQ), $ids, $sent))->toBe([]);
    }
});

it('takes out a hidden sign, and refuses words that no database can keep', function (): void {
    $me = Account::forPhone(Phone::from(TWO_ALL));
    hqMember('hq-super-admin', TWO_HQ);
    at($this, TWO_HQ)->post('/hq/safety-review/points', ['kind' => 'care', 'area' => 'data', 'weight' => 'small', 'title' => "Pasted\0 words", 'words' => "With a hidden\0 sign in the middle.", 'key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'done');
    expect(DB::table('review_points')->value('title'))->toBe('Pasted words');
    at($this, TWO_HQ)->post('/hq/safety-review/points', ['title' => "\xff\xfe"])->assertStatus(400);
    at($this, TWO_HQ)->post('/hq/safety-review/points', ["\xff" => 'x'])->assertStatus(400);
    at($this, TWO_HQ)->get("/hq/safety-review?x=\xff")->assertStatus(400);
    $this->actingAs($me)->postJson('/api/v1/sign-in', ['phone' => ["\0"]])->assertStatus(422);
});

it('changes nothing when somebody only looks, except who has looked', function (): void {
    [$centre, $in, $ids] = everythingOpen($this);
    $tables = array_column(DB::select("select table_name t from information_schema.tables where table_schema = 'public' and table_type = 'BASE TABLE'"), 't');
    // One question for all tables: how many lines, and which version of each.
    $sum = 'select '.implode(', ', array_map(fn (string $t): string => "(select count(*)||':'||coalesce(sum(xmin::text::bigint),0) from \"{$t}\") as \"{$t}\"", $tables));
    $print = fn (): array => $in(fn (): array => (array) DB::selectOne($sum));
    $look = function (bool $each) use ($print, $centre, $ids): array {
        $changed = [];
        $before = $print();
        $pages = 0;

        foreach (allRoutes('centre') as [$route, $method]) {
            if ($method !== 'GET') {
                continue;
            }

            $answer = at($this, TWO_ALL, $centre)->from('/x')->get(addressOf($route, $ids));
            $answer->getStatusCode() >= 500 && $changed[] = "{$route->uri()} {$answer->getStatusCode()}";
            $pages++;

            if ($each) {
                $more = array_keys(array_diff_assoc($after = $print(), $before));
                $before = $after;
                $more === [] || $changed[] = "{$route->uri()}: ".implode(', ', $more);
            }
        }

        // The log of who has opened what, and the first day of a centre.
        return [$changed, array_values(array_diff(array_keys(array_diff_assoc($print(), $before)), ['activities', 'centre_starts'])), $pages];
    };
    [$broken, $tables, $pages] = $look(false);
    // Something changed: say which page did it.
    expect($tables)->toBe([], $tables === [] ? '' : implode("\n", $look(true)[0]))->and($broken)->toBe([])->and($pages)->toBeGreaterThan(300);
});

it('gives the program no more of the database than it needs', function (): void {
    $me = DB::selectOne('select rolsuper s, rolbypassrls b, rolcreatedb d, rolcreaterole r from pg_roles where rolname = current_user');
    expect([$me->s, $me->b, $me->d, $me->r])->toBe([false, false, false, false])->and(DB::selectOne("select has_schema_privilege(current_user, 'public', 'create') c")->c)->toBeFalse();
    // Everything with the number of a centre is closed by the database itself. Where somebody works has to be found before a centre is open.
    $open = array_column(DB::select("select c.relname t from pg_class c join pg_attribute a on a.attrelid = c.oid and a.attname = 'centre_id' and not a.attisdropped where c.relkind = 'r' and c.relnamespace = 'public'::regnamespace and not (c.relrowsecurity and c.relforcerowsecurity) order by 1"), 't');
    expect($open)->toBe(['workplaces']);
    // Functions with the rights of the owner: only the one that erases an account, and nobody can put another table under it.
    $strong = DB::select("select proname n, proconfig::text c from pg_proc where prosecdef and pronamespace = 'public'::regnamespace");
    expect(array_column($strong, 'n'))->toBe(['erase_account'])->and($strong[0]->c)->toContain('search_path');
});
