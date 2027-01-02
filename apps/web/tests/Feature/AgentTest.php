<?php

declare(strict_types=1);

use App\Agents\Agent;
use App\Agents\AgentCentre;
use App\Agents\AgentFees;
use App\Agents\AgentPaper;
use App\Agents\AgentPlan;
use App\Agents\ShareLibrary;
use App\Agents\SharePost;
use App\Centres\Centre;
use App\Joining\JoinRequest;
use App\Packages\Invoice;
use App\Packages\InvoicePayment;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const AG_ONE = '0821990001';
const AG_TWO = '0821990002';
const AG_THREE = '0821990003';
const AG_OWNER = '0821990004';
const AG_SALES = '0820000001';
const AG_MONEY = '0820000002';
const AG_BOSS = '0820000003';
const AG_PHONE = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/130 Mobile';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-10-06 09:00', new DateTimeZone('Africa/Johannesburg')));
    Update::query()->updateOrCreate(['key' => 'agents'], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    hqMember('hq-sales', AG_SALES);
    hqMember('hq-finance', AG_MONEY);
    hqMember('hq-super-admin', AG_BOSS);
    $this->hq = fn (string $who = AG_SALES): object => at($this, $who)->from('/hq/agents');
    $this->in = fn (string $who = AG_ONE): object => at($this, $who)->from('/agent');
    $this->agent = function (string $phone, string $name, ?Agent $by = null): Agent {
        $session = $by === null ? [] : ['agent_brought' => $by->code];
        at($this, $phone)->withSession($session)->post('/agents/begin', ['name' => $name, 'town' => 'Soweto', 'rules' => true])->assertSessionHas('message.kind', 'done');

        return Agent::query()->latest('created_at')->orderByDesc('id')->firstOrFail();
    };
    $this->one = ($this->agent)(AG_ONE, 'Thabiso Maseko');
    $this->plan = function (array $percents = [10, 4.5], array $more = []): AgentPlan {
        ($this->hq)()->post('/hq/agents/plans', ['from' => '2027-10', 'percents' => $percents, 'months' => '12', 'words' => 'Talked about with the owner.', ...$more])->assertSessionHas('message.kind', 'done');
        $p = AgentPlan::query()->whereNull('second_at')->whereNull('off_at')->sole();
        ($this->hq)(AG_MONEY)->post("/hq/agents/plans/{$p->id}/agree")->assertSessionHas('message.kind', 'done');

        return $p->refresh();
    };
    $this->ask = function (Agent $a, string $phone = AG_OWNER, string $name = 'Hillside'): JoinRequest {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        $this->post('/join', ['package' => 'centre', 'centre_name' => $name, 'town' => 'Springs', 'contact_name' => 'Dr Zulu', 'phone' => $phone, 'by' => $a->code])->assertRedirect('/join');

        return JoinRequest::query()->where('centre_name', $name)->sole();
    };
    $this->open = function (Agent $a, string $phone = AG_OWNER, string $name = 'Hillside'): Centre {
        $r = ($this->ask)($a, $phone, $name);
        $r->update(['checks' => JoinRequest::CHECKS]);
        ($this->hq)(AG_BOSS)->post("/hq/requests/{$r->id}/approve", ['name' => $name])->assertSessionHas('message.kind', 'done');

        return Centre::query()->where('name', $name)->sole();
    };
    $this->bill = fn (Centre $c, string $month, int $total = 115_000): Invoice => Invoice::create(['number' => (int) Invoice::query()->max('number') + 1, 'for_centre_id' => $c->id, 'month' => $month, 'day' => $month, 'due_day' => $month, 'total_cents' => $total, 'vat_cents' => intdiv($total * 3, 23),
        'details' => ['from' => ['name' => 'Us', 'address' => '', 'vat' => null, 'bank' => ''], 'to' => ['name' => $c->name, 'address' => null, 'vat' => null], 'lines' => [], 'vatRate' => 15]]);
    $this->pay = fn (Invoice $i, ?int $cents = null) => InvoicePayment::create(['invoice_id' => $i->id, 'amount_cents' => $cents ?? $i->total_cents, 'day' => '2027-10-06', 'key' => (string) str()->uuid7(), 'written_by' => 'Bookkeeper']);
    $this->fees = fn (?Agent $a = null): array => app(AgentFees::class)->open(($a ?? $this->one)->refresh());
    $this->props = fn (object $answer): array => $answer->assertOk()->viewData('page')['props'];
    $this->bank = ['holder' => 'T Maseko', 'bank' => 'Made-up Bank', 'branch' => '00 00 00', 'account' => '0000 001234'];
});

it('lets anybody join for free, after the rules, and remembers who brought them', function (): void {
    at($this, AG_TWO)->from('/agents/begin')->post('/agents/begin', ['name' => 'Lerato', 'town' => 'Soweto'])->assertSessionHasErrors('rules');
    auth()->forgetGuards();
    $this->get("/agents?by={$this->one->code}")->assertOk();
    $this->get('/agents/begin')->assertRedirect('/sign-in');
    $two = ($this->agent)(AG_TWO, 'Lerato Nkosi', $this->one);
    expect($two->parent_id)->toBe($this->one->id)->and($two->code)->not->toBe($this->one->code)->and(Agent::query()->count())->toBe(2);
    at($this, AG_TWO)->from('/agent')->post('/agents/begin', ['name' => 'Again', 'town' => 'Soweto', 'rules' => true])->assertSessionHas('message.kind', 'stopped');
    at($this, AG_BOSS)->from('/start')->post('/agents/begin', ['name' => 'Boss', 'town' => 'Soweto', 'rules' => true])->assertSessionHas('message.kind', 'stopped');
    at($this, AG_THREE)->withSession(['agent_brought' => $this->one->code])->post('/agents/begin', ['name' => 'Alone', 'town' => 'Soweto', 'rules' => true, 'alone' => true]);
    expect(Agent::query()->whereNull('parent_id')->count())->toBe(2)
        ->and(($this->props)(at($this, AG_ONE)->get('/start'))['agent'])->toBeTrue()
        // Nobody can change afterwards who brought whom.
        ->and(fn () => DB::transaction(fn () => DB::table('agents')->where('id', $two->id)->update(['parent_id' => null])))->toThrow(QueryException::class);
    $team = ($this->props)(($this->in)()->get('/agent/team'))['page'];
    expect(array_column($team['levels'], 'agents'))->toBe([1, 1, 0, 0, 0])->and(json_encode($team))->toContain('Lerato')->not->toContain('Nkosi')->not->toContain('1990002');
});

it('counts people who open the link, and no machines and no own clicks', function (): void {
    auth()->forgetGuards();
    $this->get("/a/{$this->one->code}?w=whatsapp", ['User-Agent' => AG_PHONE])->assertRedirect('/')->assertCookie('told_by', "{$this->one->code}|whatsapp|");
    $this->get("/a/{$this->one->code}?w=whatsapp", ['User-Agent' => AG_PHONE]);
    $this->get("/a/{$this->one->code}?w=evil&to=laboratories", ['User-Agent' => AG_PHONE])->assertRedirect('/for/laboratories');
    foreach (['WhatsApp/2.23', 'facebookexternalhit/1.1', 'Googlebot/2.1', 'curl/8.0', ''] as $machine) {
        $this->get("/a/{$this->one->code}", ['User-Agent' => $machine])->assertStatus($machine === '' ? 302 : 200)->assertCookieMissing('told_by');
    }
    $this->get('/a/NOBODY22?to=//evil.example', ['User-Agent' => AG_PHONE])->assertRedirect('/')->assertCookieMissing('told_by');
    ($this->in)()->get("/a/{$this->one->code}", ['User-Agent' => AG_PHONE]);
    $page = ($this->props)(($this->in)()->get('/agent'))['page'];
    expect($page['numbers'])->toMatchArray(['views' => 3, 'people' => 1])->and($page['ways'])->toBe([['key' => 'whatsapp', 'views' => 2, 'people' => 1], ['key' => '', 'views' => 1, 'people' => 0]])
        // Only numbers of a day, and nothing of the visitor.
        ->and(DB::getSchemaBuilder()->getColumnListing('agent_days'))->toBe(['agent_id', 'day', 'way', 'post', 'views', 'people', 'asked']);
});

it('tells the practice who gets a commission, also days later, and leaves the person out when it wants', function (): void {
    auth()->forgetGuards();
    $show = fn (): mixed => ($this->props)($this->withCookie('told_by', "{$this->one->code}|status|")->get('/join'))['agent'];
    expect($show())->toBe(['name' => 'Thabiso Maseko', 'code' => $this->one->code]);
    $send = fn (string $name, string $phone, string $by) => $this->withCookie('told_by', "{$this->one->code}|status|")->post('/join', ['package' => 'centre', 'centre_name' => $name, 'town' => 'Springs', 'contact_name' => 'Dr Zulu', 'phone' => $phone, 'by' => $by])->assertRedirect('/join');
    $send('Hillside', AG_OWNER, $this->one->code);
    $send('Hillside', AG_OWNER, $this->one->code);
    $send('Alone', '0821990009', '');
    expect(JoinRequest::query()->where('centre_name', 'Hillside')->sole()->agent_id)->toBe($this->one->id)->and(JoinRequest::query()->where('centre_name', 'Alone')->sole()->agent_id)->toBeNull()
        ->and(DB::table('agent_days')->where('way', 'status')->value('asked'))->toBe(1);
    $page = ($this->props)(($this->in)()->get('/agent'))['page'];
    expect(array_column($page['asked'], 'name'))->toBe(['Hillside'])->and(json_encode($page))->not->toContain('Zulu')->not->toContain('1990004');
});

it('needs two people of HQ for a plan, keeps locked levels locked and never changes a month that runs', function (): void {
    $send = fn (array $more, string $who = AG_SALES) => ($this->hq)($who)->post('/hq/agents/plans', ['from' => '2027-10', 'percents' => [10, 5], 'months' => '12', 'words' => 'Talked about with the owner.', ...$more]);
    $send(['percents' => [1, 1, 1, 1, 1, 1]])->assertSessionHas('message.kind', 'stopped');
    $send(['percents' => [60, 41]])->assertSessionHas('message.kind', 'stopped');
    $send(['percents' => [101]])->assertSessionHasErrors('percents.0');
    $send(['from' => '2027-09'])->assertSessionHas('message.kind', 'stopped');
    $send([], AG_MONEY)->assertForbidden();
    $send(['percents' => [10, 5, 0, 0]], AG_BOSS)->assertSessionHas('message.kind', 'done');
    $p = AgentPlan::query()->sole();
    expect($p->percents)->toEqual([10, 5])->and($p->state())->toBe('hq');
    ($this->hq)(AG_BOSS)->post("/hq/agents/plans/{$p->id}/agree")->assertSessionHas('message.kind', 'stopped');
    ($this->hq)(AG_SALES)->post("/hq/agents/plans/{$p->id}/agree")->assertForbidden();
    ($this->hq)(AG_MONEY)->post("/hq/agents/plans/{$p->id}/agree")->assertSessionHas('message.kind', 'done');
    $send(['percents' => [1]])->assertSessionHas('message.kind', 'stopped');
    $send(['percents' => [1], 'from' => '2027-11'])->assertSessionHas('message.kind', 'done');
    expect(fn () => DB::transaction(fn () => DB::table('agent_plans')->update(['percents' => '[50]'])))->toThrow(QueryException::class)
        ->and(($this->props)(($this->in)()->get('/agent/money'))['page']['plan'])->toMatchArray(['percents' => [10, 5], 'by' => '', 'second' => null]);
});

it('counts a commission only out of package money that was really paid, for each level', function (): void {
    $two = ($this->agent)(AG_TWO, 'Lerato Nkosi', $this->one);
    $three = ($this->agent)(AG_THREE, 'Ayesha Patel', $two);
    // Nobody gets anything because two agents joined.
    ($this->plan)([10, 4.5]);
    expect(($this->fees)())->toBe(['ready' => [], 'total' => 0, 'waits' => 0]);
    $centre = ($this->open)($two);
    expect(AgentCentre::query()->sole()->agent_id)->toBe($two->id);
    $i = ($this->bill)($centre, '2027-10-01', 115_001);
    expect(($this->fees)($two))->toMatchArray(['total' => 0, 'waits' => 10_000])->and(($this->fees)()['waits'])->toBe(4_500);
    ($this->pay)($i, 115_000);
    expect(($this->fees)($two)['total'])->toBe(0);
    ($this->pay)($i, 1);
    // 115 001 less 15 000 VAT is 100 001. Parts of a cent stay with HQ.
    expect(($this->fees)($two)['total'])->toBe(10_000)->and(($this->fees)()['ready'][0])->toMatchArray(['level' => 2, 'cents' => 4_500])->and(($this->fees)($three)['total'])->toBe(0);
    // A centre of the third agent: level 3 has no percentage.
    ($this->pay)(($this->bill)(($this->open)($three, '0821990007', 'Valley'), '2027-10-01'));
    expect(($this->fees)()['total'])->toBe(4_500)->and(($this->fees)($two)['total'])->toBe(14_500);
});

it('gives nothing for the own practice, also not through somebody below', function (): void {
    $two = ($this->agent)(AG_TWO, 'Lerato Nkosi', $this->one);
    ($this->open)($two, AG_TWO, 'Own place');
    ($this->open)($two, AG_ONE, 'Place of the one above');
    expect(AgentCentre::query()->count())->toBe(0);
    $r = JoinRequest::query()->where('centre_name', 'Own place')->sole();
    expect(($this->props)(($this->hq)(AG_BOSS)->get("/hq/requests/{$r->id}"))['request']['agent'])->toBe(['name' => 'Lerato Nkosi', 'own' => true]);
});

it('writes a paper once, to an account that is old enough, and another person pays', function (): void {
    ($this->plan)();
    $i = ($this->bill)(($this->open)($this->one), '2027-10-01');
    ($this->pay)($i);
    $url = "/hq/agents/{$this->one->id}/paper";
    ($this->hq)(AG_MONEY)->post($url, ['seen' => 10_000])->assertSessionHas('message.kind', 'stopped');
    ($this->in)()->post('/agent/money/bank', [...$this->bank, 'account' => '12'])->assertSessionHasErrors('account');
    ($this->in)()->post('/agent/money/bank', $this->bank)->assertSessionHas('message.kind', 'done');
    expect((string) DB::table('agents')->value('bank'))->not->toContain('1234')->and(json_encode(($this->props)(($this->in)()->get('/agent/money'))))->toContain('ending in 1234')->not->toContain('0000001234');
    ($this->hq)(AG_MONEY)->post($url, ['seen' => 10_000])->assertSessionHas('message.kind', 'stopped');
    $this->travel(4)->days();
    ($this->hq)(AG_MONEY)->post($url, ['seen' => 9_999])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)(AG_SALES)->post($url, ['seen' => 10_000])->assertForbidden();
    ($this->hq)(AG_MONEY)->post('/hq/agents/papers')->assertSessionHas('message.kind', 'done');
    ($this->hq)(AG_MONEY)->post('/hq/agents/papers')->assertSessionHas('message.kind', 'done');
    $p = AgentPaper::query()->sole();
    expect($p->total_cents)->toBe(10_000)->and($p->bank['account'])->toBe('0000001234');
    ($this->hq)(AG_MONEY)->post('/hq/agents/papers/paid', ['papers' => [$p->id], 'on' => '2027-10-10'])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)(AG_BOSS)->post('/hq/agents/papers/paid', ['papers' => [$p->id], 'on' => '2027-10-10'])->assertSessionHas('message.kind', 'done');
    ($this->hq)(AG_BOSS)->post('/hq/agents/papers/paid', ['papers' => [$p->id], 'on' => '2027-10-10'])->assertSessionHas('message.kind', 'stopped');
    // The invoice is taken back later: it comes off the next paper.
    Invoice::create(['number' => 99, 'corrects_id' => $i->id, 'for_centre_id' => $i->for_centre_id, 'month' => $i->month, 'day' => '2027-10-10', 'due_day' => '2027-10-10', 'total_cents' => -$i->total_cents, 'vat_cents' => -$i->vat_cents, 'details' => $i->details]);
    expect(($this->fees)()['total'])->toBe(-10_000);
});

it('stops an agent without taking what was earned, and the ones above go on', function (): void {
    $two = ($this->agent)(AG_TWO, 'Lerato Nkosi', $this->one);
    ($this->plan)();
    $centre = ($this->open)($two);
    ($this->pay)(($this->bill)($centre, '2027-10-01'));
    ($this->hq)()->post("/hq/agents/{$two->id}/stop", ['why' => 'Promised an income'])->assertSessionHas('message.kind', 'done');
    ($this->pay)(($this->bill)($centre, '2027-11-01'));
    expect(($this->fees)($two)['total'])->toBe(10_000)->and(($this->fees)()['total'])->toBe(9_000);
    ($this->in)(AG_TWO)->post('/agent/money/bank', $this->bank)->assertForbidden();
    ($this->in)(AG_TWO)->get('/agent/money')->assertOk();
    auth()->forgetGuards();
    $this->get("/a/{$two->code}", ['User-Agent' => AG_PHONE])->assertRedirect('/')->assertCookieMissing('told_by');
    $this->travelTo(new DateTimeImmutable('2027-11-20 09:00', new DateTimeZone('Africa/Johannesburg')));
    ($this->hq)()->post("/hq/agents/{$two->id}/centres/{$centre->id}/end", ['why' => 'The centre asked for it'])->assertSessionHas('message.kind', 'done');
    ($this->pay)(($this->bill)($centre, '2027-12-01'));
    expect(($this->fees)()['total'])->toBe(9_000);
});

it('is not there while the function is off', function (): void {
    Update::query()->where('key', 'agents')->delete();
    app()->forgetScopedInstances();
    auth()->forgetGuards();
    $this->get('/agents')->assertNotFound();
    $this->get("/a/{$this->one->code}", ['User-Agent' => AG_PHONE])->assertRedirect('/')->assertCookieMissing('told_by');
    at($this, AG_TWO)->get('/agents/begin')->assertNotFound();
    at($this, AG_ONE)->get('/agent')->assertRedirect('/start');
    ($this->hq)()->get('/hq/agents')->assertNotFound();
    expect(($this->props)($this->get('/'))['agents'])->toBeFalse();
});

it('shows HQ all agents, finds one by phone, and keeps the bank account from sales', function (): void {
    $this->artisan('demo:agent', ['phone' => '0821990050'])->assertSuccessful();
    $page = fn (string $find, string $who = AG_SALES): array => ($this->props)(($this->hq)($who)->get('/hq/agents?find='.urlencode($find)))['page'];
    expect($page('')['found'])->toBe(6)->and(array_column($page('0821990050')['agents'], 'name'))->toBe(['Thabiso Maseko'])->and($page('durban')['found'])->toBe(1)->and($page('zzz')['found'])->toBe(0);
    $demo = Agent::query()->where('account_id', DB::table('agents')->whereNull('parent_id')->where('town', 'Johannesburg')->value('account_id'))->sole();
    ($this->hq)(AG_MONEY)->post("/hq/agents/{$demo->id}/paper", ['seen' => ($this->fees)($demo)['total']]);
    ($this->hq)(AG_MONEY)->post('/hq/agents/papers');
    expect($page('', AG_MONEY)['unpaid'])->not->toBe([])->and($page('', AG_MONEY)['unpaid'][0]['bank']['account'])->toBe('0000001234')->and(json_encode($page('')))->not->toContain('0000001234');
    ($this->hq)()->get("/hq/agents/{$demo->id}")->assertOk();
});

it('has a library for agents, and counts each post by itself', function (): void {
    auth()->forgetGuards();
    $this->get("/a/{$this->one->code}?w=facebook&p=nurses-01&to=hospitals", ['User-Agent' => AG_PHONE])->assertRedirect('/for/hospitals');
    $this->get("/a/{$this->one->code}?w=facebook&p=nobody-wrote-this", ['User-Agent' => AG_PHONE]);
    // A chat that draws a picture of the link reads the words of this post, and is no visitor.
    $this->get("/a/{$this->one->code}?p=nurses-01", ['User-Agent' => 'facebookexternalhit/1.1'])->assertOk()->assertSee('Same numbers on your glove')->assertSee('site/share/nurses-01.jpg')->assertSee('noindex');
    $this->get("/a/{$this->one->code}", ['User-Agent' => 'WhatsApp/2.23'])->assertOk()->assertSee('site/share/everybody.jpg');
    $page = ($this->props)(($this->in)()->get('/agent/library?for=nurses'))['page'];
    expect($page['posts'])->toHaveCount(20)->and($page['posts'][0])->toMatchArray(['key' => 'nurses-01', 'people' => 1])->and(array_column($page['best'], 'key'))->toBe(['nurses-01']);
    foreach (ShareLibrary::book()['kinds'] as $k) {
        expect(is_file(public_path("site/share/{$k['key']}.jpg")))->toBeTrue();
    }

    // Each photo is there in two sizes, and no other one lies around. The screens on them are there too.
    $names = fn (string $in): array => array_map(fn (string $f): string => basename($f, '.webp'), glob(public_path("site/{$in}/*.webp")) ?: []);
    expect($names('photos'))->toEqualCanonicalizing(ShareLibrary::photos())->and($names('photos/small'))->toEqualCanonicalizing(ShareLibrary::photos())
        ->and(array_diff(array_filter(array_column(ShareLibrary::book()['posts'], 'screen')), $names('.')))->toBe([]);
});

it('lets HQ change, add and take off a post, always with a second person', function (): void {
    $said = ['for' => 'nurses', 'kind' => 'challenge', 'look' => 'nurse', 'things' => ['clock'], 'title' => 'A new headline', 'text' => 'Something that the program does.', 'ask' => 'And you?', 'tag' => 'NurseLife'];
    $write = fn (array $more = [], string $who = AG_SALES) => ($this->hq)($who)->post('/hq/share-library', [...$said, ...$more]);
    $posts = fn (): array => ($this->props)(($this->in)()->get('/agent/library?for=nurses'))['page']['posts'];
    $waiting = fn (): string => SharePost::query()->where('state', 'asked')->sole()->id;
    $write(['tag' => '#two words'])->assertSessionHasErrors('tag');
    $write([], AG_MONEY)->assertForbidden();
    $write(['key' => 'nurses-01'])->assertSessionHas('message.kind', 'done');
    $write(['key' => 'nurses-01'])->assertSessionHas('message.kind', 'stopped');
    $write(['key' => 'doctors-01'])->assertNotFound();
    expect($posts()[0]['title'])->not->toBe('A new headline');
    ($this->hq)()->post("/hq/share-library/waiting/{$waiting()}", ['yes' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)(AG_BOSS)->post("/hq/share-library/waiting/{$waiting()}", ['yes' => true])->assertSessionHas('message.kind', 'done');
    expect($posts()[0])->toMatchArray(['key' => 'nurses-01', 'title' => 'A new headline', 'tag' => '#NurseLife']);
    $write(['title' => 'One more'])->assertSessionHas('message.kind', 'done');
    ($this->hq)(AG_BOSS)->post("/hq/share-library/waiting/{$waiting()}", ['yes' => true]);
    expect($posts())->toHaveCount(21);
    ($this->hq)()->post('/hq/share-library/nurses-01/turn', ['hidden' => true])->assertSessionHas('message.kind', 'done');
    ($this->hq)(AG_BOSS)->post("/hq/share-library/waiting/{$waiting()}", ['yes' => true]);
    expect($posts())->toHaveCount(20)->and(($this->props)(($this->hq)()->get('/hq/share-library?for=nurses'))['page']['hidden'])->toHaveCount(1);
    ($this->hq)()->post('/hq/share-library/nurses-01/turn', ['hidden' => false]);
    ($this->hq)()->post("/hq/share-library/waiting/{$waiting()}", ['yes' => false])->assertSessionHas('message.kind', 'done');
    expect($posts())->toHaveCount(20);
});

it('lets everybody share from where they work, with one yes, and never HQ', function (): void {
    $c = openCentre('Zola Practice', AG_OWNER);
    $mine = fn (string $who): object => at($this, $who)->withSession(['centre_id' => $c->id]);
    $seen = ($this->props)($mine(AG_OWNER)->get('/agent/library'));
    expect($seen['begin']['name'])->not->toBe('')->and($seen['link'])->toBeNull()->and($seen['page']['posts'])->toHaveCount(20)->and($seen['page']['kind'])->not->toBe('everybody')->and($seen['sharing'])->toBeTrue();
    $mine(AG_OWNER)->from('/agent/library')->post('/agents/begin', ['name' => $seen['begin']['name'], 'rules' => true, 'stay' => true])->assertRedirect('/agent/library')->assertSessionHas('message.kind', 'done');
    expect(($this->props)($mine(AG_OWNER)->get('/agent/library')))->toMatchArray(['begin' => null])->and(($this->props)($mine(AG_OWNER)->get('/agent/library'))['link'])->toContain('/a/');
    ($this->hq)()->get('/agent/library')->assertRedirect('/start');
    expect(($this->props)(($this->hq)()->get('/hq/agents'))['sharing'])->toBeFalse();
    // The posts and the numbers need no second step. Money does.
    at($this, AG_OWNER)->withSession(['second_step_at' => null, 'strong' => false])->get('/agent')->assertOk();
    at($this, AG_OWNER)->withSession(['second_step_at' => null, 'strong' => false])->get('/agent/money')->assertRedirect();
});

it('keeps the photo that came with a post until HQ chooses another one, or a drawing', function (): void {
    $said = ['key' => 'nurses-01', 'for' => 'nurses', 'kind' => 'challenge', 'look' => 'nurse', 'things' => ['clock'], 'title' => 'A new headline', 'text' => 'Words.', 'ask' => 'And you?', 'tag' => '#NurseLife'];
    $first = app(ShareLibrary::class)->post('nurses-01')['photo'] ?? '';
    expect($first)->toBeIn(ShareLibrary::photos());
    $now = function (array $more) use ($said): ?string {
        ($this->hq)()->post('/hq/share-library', [...$said, ...$more])->assertSessionHasNoErrors();
        ($this->hq)(AG_BOSS)->post('/hq/share-library/waiting/'.SharePost::query()->where('state', 'asked')->sole()->id, ['yes' => true]);

        return app(ShareLibrary::class)->post('nurses-01')['photo'] ?? null;
    };
    ($this->hq)()->post('/hq/share-library', [...$said, 'photo' => '../../secret'])->assertSessionHasErrors('photo');
    expect($now([]))->toBe($first)->and($now(['photo' => '5721671']))->toBe('5721671')->and($now(['photo' => 'none']))->toBe('none');
});

it('keeps three tips together, and refuses a drawing that is no word', function (): void {
    $said = ['for' => 'nurses', 'kind' => 'tips', 'look' => 'nurse', 'things' => ['clock'], 'title' => 'Three things', 'text' => '', 'ask' => 'Which one?', 'tag' => '#NurseLife'];
    $write = fn (array $more = []): object => ($this->hq)()->post('/hq/share-library', [...$said, ...$more]);
    $write(['tips' => ['One', 'Two', '']])->assertSessionHasErrors('tips.2');
    $write(['tips' => ['One', 'Two', 'Three'], 'things' => ['<b>']])->assertSessionHasErrors('things.0');
    $write(['tips' => ['One', 'Two', 'Three']])->assertSessionHas('message.kind', 'done');
    expect(SharePost::query()->sole()->tips)->toBe(['One', 'Two', 'Three']);
});
