<?php

declare(strict_types=1);

use App\Ask\AskAnswer;
use App\Ask\Lead;
use App\Ask\Leads;
use App\Centres\StaffMember;
use App\Identity\Account;
use App\Identity\Phone;
use App\Joining\JoinRequest;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

const ASK_SALES = '0820000011';
const ASK_BOSS = '0820000012';
const ASK_MONEY = '0820000013';
const ASK_OWNER = '0821980001';

beforeEach(function (): void {
    // A Wednesday.
    $this->travelTo(new DateTimeImmutable('2027-10-06 08:00', new DateTimeZone('Africa/Johannesburg')));
    Cache::flush();
    hqMember('hq-sales', ASK_SALES);
    hqMember('hq-super-admin', ASK_BOSS);
    hqMember('hq-finance', ASK_MONEY);
    $this->hq = fn (string $who = ASK_SALES): object => at($this, $who)->from('/hq/leads');
    $this->seen = fn (object $answer): array => $answer->assertOk()->original->getData()['page']['props'];
    $this->call_us = fn (array $more = []): object => $this->postJson('/ask/call', ['name' => 'Dr Anele Zulu', 'phone' => '082 198 0009', 'kind' => 'centre', 'place' => 'Zulu Practice', 'town' => 'Springs', 'units' => 3, 'at' => '2027-10-07 10:00', 'words' => 'Can we bring our patients over?', ...$more]);
});

it('gives the website answers, prices of today and free times, without a sign-in', function (): void {
    $given = $this->getJson('/ask/site')->assertOk()->json();
    expect(array_column($given['packages'], 'key'))->toContain('solo-gp', 'hospital')
        ->and($given['times'][0])->toMatchArray(['day' => '2027-10-06'])->and($given['times'][0]['times'][0])->toBe('10:30')
        ->and(array_column($given['times'], 'day'))->not->toContain('2027-10-09', '2027-10-10');
});

it('books a talk once, keeps the time free of others, and never says who asked before', function (): void {
    ($this->call_us)()->assertOk()->assertJson(['at' => '2027-10-07 10:00']);
    ($this->call_us)(['phone' => '0821980010'])->assertStatus(422)->assertJsonValidationErrors('at');
    ($this->call_us)(['phone' => '12'])->assertStatus(422)->assertJsonValidationErrors('phone');
    ($this->call_us)(['name' => '', 'kind' => 'patient'])->assertStatus(422)->assertJsonValidationErrors(['name', 'kind']);
    // The same number again is the same lead, with the same answer.
    ($this->call_us)(['at' => '2027-10-07 11:00'])->assertOk()->assertExactJson(['ok' => true, 'at' => '2027-10-07 11:00']);
    ($this->call_us)(['phone' => '0821980010'])->assertOk();
    expect(Lead::query()->count())->toBe(2)
        ->and(DB::table('leads')->value('phone'))->not->toContain('1980')->and(DB::table('leads')->value('name'))->not->toContain('Zulu');
});

it('lets sales go from a question to an order, and the open centre makes it a customer', function (): void {
    ($this->call_us)()->assertOk();
    $l = Lead::query()->sole();
    ($this->hq)(ASK_MONEY)->get('/hq/leads')->assertForbidden();
    ($this->hq)(ASK_MONEY)->get("/hq/leads/{$l->id}")->assertForbidden();
    $page = ($this->seen)(($this->hq)()->get('/hq/leads'));
    expect($page['openLeads'])->toBe(1)->and($page['page']['rows'][0])->toMatchArray(['place' => 'Zulu Practice', 'stage' => 'new', 'source' => 'site'])->and($page['page']['talks'])->toHaveCount(1);
    ($this->hq)()->post("/hq/leads/{$l->id}/note", ['words' => 'Wants to see the diary.', 'next' => '2027-10-05'])->assertSessionHasErrors('next');
    ($this->hq)()->post("/hq/leads/{$l->id}/note", ['words' => 'Wants to see the diary.', 'next' => '2027-10-08'])->assertSessionHas('message.kind', 'done');
    expect($l->refresh()->stage)->toBe('talk')->and($l->owner_id)->not->toBeNull()->and(DB::table('lead_notes')->value('words'))->not->toContain('diary');
    ($this->hq)()->post("/hq/leads/{$l->id}/move", ['stage' => 'won'])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)()->post("/hq/leads/{$l->id}/move", ['stage' => 'lost'])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)()->post("/hq/leads/{$l->id}/move", ['stage' => 'offer'])->assertSessionHas('message.kind', 'done');
    ($this->hq)()->post("/hq/leads/{$l->id}/order", ['package' => 'centre', 'centre_name' => '', 'town' => 'Springs'])->assertSessionHasErrors('centre_name');
    ($this->hq)()->post("/hq/leads/{$l->id}/order", ['package' => 'centre', 'centre_name' => 'Zulu Practice', 'town' => 'Springs', 'practice_number' => ''])->assertSessionHas('message.kind', 'done');
    $r = JoinRequest::query()->sole();
    expect($l->refresh()->stage)->toBe('order')->and($l->join_request_id)->toBe($r->id);
    ($this->hq)()->post("/hq/leads/{$l->id}/order", ['package' => 'centre', 'centre_name' => 'Zulu Practice', 'town' => 'Springs'])->assertSessionHas('message.kind', 'stopped');
    app(Leads::class)->opened($r);
    expect($l->refresh()->stage)->toBe('won');
    $one = ($this->seen)(($this->hq)()->get("/hq/leads/{$l->id}"))['lead'];
    expect($one['notes'][0]['words'])->toBe('The centre is open.')->and($one['phone'])->toBe('+27821980009');
});

it('lets sales add somebody, close with a reason, and set when we can call', function (): void {
    $add = ['name' => 'Sipho Dlamini', 'phone' => '0821980020', 'kind' => 'hospital', 'units' => '120'];
    ($this->hq)()->post('/hq/leads', $add)->assertSessionHas('message.kind', 'done');
    ($this->hq)()->post('/hq/leads', $add)->assertSessionHas('message.kind', 'stopped');
    $l = Lead::query()->sole();
    ($this->hq)()->post("/hq/leads/{$l->id}/move", ['stage' => 'lost', 'why' => 'Bought another one last month']);
    expect(($this->seen)(($this->hq)()->get('/hq/leads?show=done'))['page']['rows'])->toHaveCount(1)->and(($this->seen)(($this->hq)()->get('/hq/leads'))['page']['rows'])->toHaveCount(0);
    ($this->hq)()->put('/hq/leads/times', ['days' => [6], 'from' => '12:00', 'until' => '10:00', 'atOnce' => 1])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)()->put('/hq/leads/times', ['days' => [6], 'from' => '10:00', 'until' => '11:00', 'atOnce' => 2])->assertSessionHas('message.kind', 'done');
    expect($this->getJson('/ask/site')->json('times'))->toBe([['day' => '2027-10-09', 'times' => ['10:00', '10:30']]]);
});

it('counts what nobody could answer, without numbers, names of illness or who asked', function (): void {
    foreach (['Does it work with my Mindray machine 0821234567?', 'does it work with my mindray machine', 'I have pain in my chest', 'ab'] as $words) {
        $this->postJson('/ask/miss', ['side' => 'site', 'words' => $words])->assertNoContent();
    }
    $this->postJson('/ask/miss', ['side' => 'centre', 'words' => 'how to print'])->assertForbidden();
    expect(DB::table('ask_misses')->get(['words', 'times'])->map(fn ($m) => (array) $m)->all())->toBe([['words' => 'does it work with my mindray machine', 'times' => 2]])
        ->and(DB::table('ask_misses')->where('words', 'like', '%082%')->orWhere('words', 'like', '%pain%')->exists())->toBeFalse();
});

it('takes an answer of HQ only with a second person', function (): void {
    $say = ['side' => 'site', 'question' => 'Does it work with my machine?', 'answer' => 'Ask us for the list.', 'words' => 'mindray', 'web' => '/prices'];
    ($this->hq)(ASK_SALES)->post('/hq/questions/answers', [...$say, 'web' => 'https://elsewhere.test'])->assertSessionHasErrors('web');
    ($this->hq)(ASK_MONEY)->post('/hq/questions/answers', $say)->assertForbidden();
    ($this->hq)(ASK_SALES)->post('/hq/questions/answers', $say)->assertSessionHas('message.kind', 'done');
    $a = AskAnswer::query()->sole();
    expect($this->getJson('/ask/site')->json('answers'))->toBe([]);
    ($this->hq)(ASK_SALES)->post("/hq/questions/answers/{$a->id}", ['yes' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)(ASK_BOSS)->post("/hq/questions/answers/{$a->id}", ['yes' => true])->assertSessionHas('message.kind', 'done');
    expect($this->getJson('/ask/site')->json('answers.0.question'))->toBe('Does it work with my machine?');
    ($this->hq)(ASK_BOSS)->post("/hq/questions/answers/{$a->id}", ['yes' => false]);
    expect($this->getJson('/ask/site')->json('answers'))->toBe([]);
});

it('answers staff out of the own data, and only what the role may see', function (): void {
    $c = openCentre('Ask Practice', ASK_OWNER);
    $owner = array_column(at($this, ASK_OWNER, $c)->getJson('/centre/help/ask')->assertOk()->json('answers'), 'question');
    expect($owner)->toContain('How many people wait now?', 'What is unpaid?');
    $phone = Phone::from('0821980030');
    app(CentreContext::class)->run($c->id, fn () => StaffMember::create(['account_id' => Account::forPhone($phone)->id, 'name' => 'Nomsa', 'phone' => (string) $phone, 'roles' => ['porter-cleaning-and-kitchen'], 'status' => 'active']));
    $porter = array_column(at($this, '0821980030', $c)->getJson('/centre/help/ask')->assertOk()->json('answers'), 'question');
    expect($porter)->not->toContain('What is unpaid?')->and($porter)->not->toContain('How much came in today?');
    at($this, ASK_OWNER, $c)->getJson('/me/help/ask')->assertOk();
    auth()->forgetGuards();
    $this->flushSession();
    $this->getJson('/centre/help/ask')->assertUnauthorized();
});
