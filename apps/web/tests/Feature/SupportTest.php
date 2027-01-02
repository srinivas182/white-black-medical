<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Centres\Centre;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\HqMessage;
use App\Patients\Patient;
use App\Support\HelpRequest;
use App\Support\SupportLook;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;

const ANSWERER = '0820000001';
const OTHER_ANSWERER = '0820000002';
const PRINCIPAL = '0821111111';
const NEWCOMER = '0834444444';
const TOO_MUCH = ['setup', 'team', 'prices', 'diary', 'messages'];

function inSupport(Centre $centre, Closure $work): mixed
{
    app()->forgetScopedInstances();

    return app(CentreContext::class)->run($centre->id, $work);
}

function member(string $phone, string $born, string $first = 'Sipho', string $relation = 'self'): Account
{
    $account = Account::forPhone(Phone::from($phone));
    $account->people()->create(['first_name' => $first, 'last_name' => 'Khumalo', 'birth_date' => $born, 'relation' => $relation]);

    return $account->refresh();
}

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-01-05 12:00', new DateTimeZone('Africa/Johannesburg')));
    $this->hq = hqMember('hq-support', ANSWERER);
    $this->artisan('demo:centre', ['phone' => PRINCIPAL]);
    $this->centre = Centre::query()->sole();
    // The owner has come in once.
    at($this, PRINCIPAL)->post("/start/centres/{$this->centre->id}");
    $this->get('/centre');
    $this->ask = function (string $words = 'Our reminders do not arrive.', array $change = []): HelpRequest {
        at($this, PRINCIPAL, $this->centre)->post('/centre/help', ['topic' => 'messages', 'words' => $words, 'page' => '/centre/messages', ...$change])->assertSessionHas('message.kind', 'done');

        return HelpRequest::query()->orderByDesc('number')->firstOrFail();
    };
    $this->askLook = function (HelpRequest $r, array $areas = ['setup', 'messages'], int $hours = 1): SupportLook {
        at($this, ANSWERER)->post("/hq/help/{$r->id}/look", ['areas' => $areas, 'hours' => $hours, 'why' => 'To see why no message leaves.'])->assertSessionHas('message.kind', 'done');

        return SupportLook::query()->latest()->orderByDesc('id')->firstOrFail();
    };
    $this->props = fn ($response): array => $response->assertOk()->viewData('page')['props'];
});

it('takes a question of a centre, answers it, and tells the person without the words', function (): void {
    $r = ($this->ask)(change: ['urgent' => true]);
    expect($r->number)->toBeGreaterThan(0)->and($r->getRawOriginal('name'))->not->toContain('Naledi')->and((string) DB::table('help_messages')->value('words'))->not->toContain('reminders');

    $page = ($this->props)(at($this, ANSWERER)->get('/hq/help'));
    expect($page['numbers'])->toMatchArray(['open' => 1, 'urgent' => 1, 'speed' => null])->and($page['openHelp'])->toBe(1)->and($page['requests'][0]['from'])->toBe($this->centre->name)->and($page['topics'][0])->toBe(['name' => 'Messages to patients', 'value' => 1]);

    $this->travel(90)->minutes();
    at($this, ANSWERER)->post("/hq/help/{$r->id}/answer", ['words' => 'Your SMS service has no credit left.'])->assertRedirect('/hq/help');
    $sent = HqMessage::query()->where('template', 'help_answer')->sole();
    expect($sent->phone)->toBe((string) Phone::from(PRINCIPAL))->and(json_encode($sent->values))->not->toContain('credit');

    $page = ($this->props)(at($this, PRINCIPAL, $this->centre)->get('/centre/help'));
    expect($page['answers'])->toBe(1)->and($page['requests'][0])->toMatchArray(['stage' => 'answered', 'unread' => true]);
    $thread = ($this->props)(at($this, PRINCIPAL, $this->centre)->get("/centre/help/{$r->id}"));
    expect(array_column($thread['thread']['messages'], 'words'))->toBe(['Our reminders do not arrive.', 'Your SMS service has no credit left.'])->and($r->refresh()->unread)->toBeFalse();

    // Writing again opens it again, and the first answer time stays.
    $first = $r->first_answer_at;
    $this->post("/centre/help/{$r->id}", ['words' => 'I bought credit. Still nothing.']);
    $this->travel(10)->minutes();
    at($this, PRINCIPAL, $this->centre)->post("/centre/help/{$r->id}", ['words' => 'Hello?']);
    expect($r->refresh()->stage)->toBe('open')->and((int) $r->waiting_since->diffInMinutes(now()))->toBe(10)->and($r->first_answer_at->equalTo($first))->toBeTrue();
    $this->post("/centre/help/{$r->id}/done");
    expect($r->refresh()->stage)->toBe('done')->and($r->waiting_since)->toBeNull();
});

it('keeps questions with the people they belong to', function (): void {
    $r = ($this->ask)();
    $other = openCentre('Hill Practice', '0829999999');
    at($this, '0829999999', $other)->get("/centre/help/{$r->id}")->assertNotFound();
    $this->post("/centre/help/{$r->id}", ['words' => 'Hello'])->assertNotFound();
    member(NEWCOMER, '1975-03-30');
    at($this, NEWCOMER)->get("/me/help/{$r->id}")->assertNotFound();

    // HQ people without this work do not read questions.
    hqMember('hq-finance', OTHER_ANSWERER);
    at($this, OTHER_ANSWERER)->get('/hq/help')->assertForbidden();
    $this->get("/hq/help/{$r->id}")->assertForbidden();
    $this->post("/hq/help/{$r->id}/look", ['areas' => ['setup'], 'hours' => 1, 'why' => 'x'])->assertForbidden();
});

it('sends back a question with an ID number, and stops a flood', function (): void {
    at($this, PRINCIPAL, $this->centre)->post('/centre/help', ['topic' => 'other', 'words' => 'Patient 750330 5123 081 is double.'])->assertSessionHas('message.kind', 'stopped');
    $this->post('/centre/help', ['topic' => 'nothing', 'words' => ''])->assertSessionHasErrors(['topic', 'words']);
    $this->post('/centre/help', ['topic' => 'other', 'words' => 'Hello there', 'page' => 'https://bad.example'])->assertSessionHasErrors('page');
    expect(HelpRequest::query()->count())->toBe(0);
    array_map(fn (): HelpRequest => ($this->ask)(), range(1, 15));
    at($this, PRINCIPAL, $this->centre)->post('/centre/help', ['topic' => 'other', 'words' => 'One more'])->assertSessionHas('message.kind', 'stopped');
});

it('lets HQ look only after a yes, only at the chosen parts, and only for the time', function (): void {
    $r = ($this->ask)();
    $look = ($this->askLook)($r, TOO_MUCH);
    expect(HqMessage::query()->where('template', 'support_asks')->count())->toBeGreaterThan(0);
    at($this, ANSWERER)->get("/hq/help/looks/{$look->id}/setup")->assertSessionHas('message.kind', 'stopped');

    // Everybody who works there sees it later; the owner answers, and gives less.
    $page = ($this->props)(at($this, PRINCIPAL, $this->centre)->get('/centre/help'));
    expect($page['support']['state'])->toBe('asked')->and($page['looks'][0]['why'])->toBe('To see why no message leaves.');
    $this->post("/centre/help/looks/{$look->id}/answer", ['yes' => true, 'areas' => ['setup', 'messages', 'team']])->assertSessionHas('message.kind', 'done');
    expect($look->refresh()->areas)->toBe(['setup', 'team', 'messages'])->and($look->ends_at->equalTo(now()->addHour()))->toBeTrue();
    $this->post("/centre/help/looks/{$look->id}/answer", ['yes' => true, 'areas' => ['prices']])->assertSessionHas('message.kind', 'stopped');

    foreach (['setup', 'team', 'messages'] as $area) {
        $table = ($this->props)(at($this, ANSWERER)->get("/hq/help/looks/{$look->id}/{$area}"))['table'];
        expect($table['rows'])->each->toHaveCount(count($table['columns']));
        $all = json_encode($table);
        // No name of a patient, no phone number, no key.
        foreach (inSupport($this->centre, fn (): array => Patient::query()->get()->map->last_name->all()) as $name) {
            $area === 'team' || expect($all)->not->toContain($name);
        }
        expect(preg_match('/\+?27\d{9}|0\d{9}/', (string) $all))->toBe(0);
    }
    at($this, ANSWERER)->get("/hq/help/looks/{$look->id}/prices")->assertForbidden();

    // Another person of HQ cannot use this yes.
    hqMember('hq-super-admin', OTHER_ANSWERER);
    at($this, OTHER_ANSWERER)->get("/hq/help/looks/{$look->id}/setup")->assertNotFound();

    $lines = inSupport($this->centre, fn (): array => Activity::query()->where('action', 'like', 'support.%')->orderBy('id')->get()->map(fn (Activity $a): string => "{$a->actor}: {$a->action}")->all());
    expect($lines)->toBe(['Lindiwe Maseko, HQ: support.asked', 'Dr Naledi Mokoena: support.opened', 'Lindiwe Maseko, HQ: support.looked', 'Lindiwe Maseko, HQ: support.looked', 'Lindiwe Maseko, HQ: support.looked']);

    $this->travel(61)->minutes();
    at($this, ANSWERER)->get("/hq/help/looks/{$look->id}/setup")->assertSessionHas('message.kind', 'stopped');
    expect(($this->props)(at($this, PRINCIPAL, $this->centre)->get('/centre/help'))['support'])->toBeNull();
});

it('stops a look at once, and takes a no', function (): void {
    $r = ($this->ask)();
    $look = ($this->askLook)($r, ['prices', 'diary']);
    at($this, ANSWERER)->post("/hq/help/{$r->id}/look", ['areas' => ['setup'], 'hours' => 1, 'why' => 'Again'])->assertSessionHas('message.kind', 'stopped');
    at($this, PRINCIPAL, $this->centre)->post("/centre/help/looks/{$look->id}/answer", ['yes' => true, 'areas' => ['prices', 'diary']]);
    expect(($this->props)(at($this, ANSWERER)->get("/hq/help/looks/{$look->id}/prices"))['table']['rows'])->not->toBeEmpty();
    $this->get("/hq/help/looks/{$look->id}/diary")->assertOk();
    at($this, PRINCIPAL, $this->centre)->post("/centre/help/looks/{$look->id}/stop")->assertSessionHas('message.kind', 'done');
    at($this, ANSWERER)->get("/hq/help/looks/{$look->id}/prices")->assertSessionHas('message.kind', 'stopped');

    $second = ($this->askLook)($r, ['setup']);
    at($this, PRINCIPAL, $this->centre)->post("/centre/help/looks/{$second->id}/answer", ['yes' => false]);
    expect($second->refresh()->state)->toBe('refused');
    at($this, ANSWERER)->get("/hq/help/looks/{$second->id}/setup")->assertSessionHas('message.kind', 'stopped');

    // A yes counts for one centre only.
    $other = openCentre('Hill Practice', '0829999999');
    $third = ($this->askLook)($r, ['setup']);
    at($this, '0829999999', $other)->post("/centre/help/looks/{$third->id}/answer", ['yes' => true, 'areas' => ['setup']])->assertNotFound();
    // Asking for something that is not in the list is not possible.
    at($this, ANSWERER)->post("/hq/help/{$r->id}/look", ['areas' => ['patients'], 'hours' => 1, 'why' => 'x'])->assertSessionHasErrors('areas.0');
});

it('answers patients in the app too', function (): void {
    member(NEWCOMER, '1975-03-30');
    $token = Account::forPhone(Phone::from(NEWCOMER))->createToken('phone');
    $token->accessToken->forceFill(['door_open' => true])->save();
    $api = fn () => $this->withToken($token->plainTextToken);
    $made = $api()->postJson('/api/v1/me/help', ['topic' => 'visit', 'words' => 'I cannot find my centre.'])->assertCreated()->json();
    expect($made['thread']['messages'][0]['by'])->toBe('Sipho')->and($made['topics'])->toHaveKey('passport');
    $id = $made['thread']['id'];
    $api()->postJson("/api/v1/me/help/{$id}", ['words' => 'It is in Durban.'])->assertOk()->assertJsonCount(2, 'thread.messages');
    $api()->getJson('/api/v1/me/help')->assertOk()->assertJsonPath('requests.0.stage', 'open');
    $api()->postJson("/api/v1/me/help/{$id}/done")->assertOk()->assertJsonPath('thread.stage', 'done');
});

it('gives a phone number to its new owner after a week, without showing the old family', function (): void {
    $old = member(NEWCOMER, '1975-03-30');
    $this->actingAs($old)->withSession([])->get('/me')->assertRedirect('/me/door');
    $this->post('/me/door/start')->assertSessionHas('message.kind', 'stopped');
    $this->post('/me/door/new-owner')->assertSessionHas('message.kind', 'done');
    $this->travel(6)->days();
    $this->post('/me/door/start')->assertSessionHas('message.kind', 'stopped');
    $this->travel(25)->hours();
    $this->post('/me/door/start')->assertRedirect('/sign-in');
    $this->assertGuest();

    $new = Account::forPhone(Phone::from(NEWCOMER));
    expect($new->id)->not->toBe($old->id)->and($new->people()->count())->toBe(0)->and($old->refresh()->people()->count())->toBe(1)->and($old->parked_at)->not->toBeNull();
});

it('stops the new owner when the old one still uses the number, or works with it', function (): void {
    $old = member(NEWCOMER, '1975-03-30');
    $this->actingAs($old)->post('/me/door/new-owner');
    at($this, NEWCOMER)->get('/me')->assertOk();
    expect($old->refresh()->new_owner_asked_at)->toBeNull();

    $this->actingAs($old)->withSession(['door_open' => null])->post('/me/door/new-owner');
    $this->post('/me/door', ['birth_date' => '1975-03-30']);
    expect($old->refresh()->new_owner_asked_at)->toBeNull();

    member(PRINCIPAL, '1980-01-01', 'Naledi');
    $this->actingAs(Account::forPhone(Phone::from(PRINCIPAL)))->post('/me/door/new-owner')->assertSessionHas('message.kind', 'stopped');
});

it('opens the door with a code of the desk, only for a typing mistake', function (string $typed, bool $opens): void {
    [$file, $born, $first, $last] = inSupport($this->centre, function (): array {
        $p = Patient::query()->where('file_number', 1)->sole();

        return [$p->id, $p->birth_date, $p->first_name, $p->last_name];
    });
    $typed = ['day' => substr($born, 0, 8).'29', 'year' => '1957'.substr($born, 4), 'other' => '1990-12-01'][$typed];
    $account = Account::forPhone(Phone::from(NEWCOMER));
    $person = $account->people()->create(['first_name' => mb_strtoupper($first), 'last_name' => " {$last}", 'birth_date' => $typed, 'relation' => 'self']);
    at($this, PRINCIPAL, $this->centre)->post("/centre/patients/{$file}/code");
    $code = (string) session('code');
    $this->flushSession()->actingAs($account)->post('/me/door/code', ['code' => '11111111'])->assertSessionHas('message.kind', 'stopped');
    $this->post('/me/door/code', ['code' => $code])->assertSessionHas('message.kind', $opens ? 'done' : 'stopped');
    expect($person->refresh()->birth_date)->toBe($opens ? $born : $typed);
    $opens ? $this->get('/me')->assertOk() : $this->get('/me')->assertRedirect('/me/door');
})->with([['day', true], ['year', true], ['other', false]]);

it('has a page behind every answer of Ask me', function (): void {
    $book = json_decode((string) file_get_contents(base_path('../../packages/domain/help.json')), true);
    $pages = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r): bool => in_array('GET', $r->methods(), true))->map(fn ($r): string => '/'.ltrim($r->uri(), '/'))->all();
    $links = array_filter(array_merge(...array_map(fn (array $list): array => array_column($list, 'web'), array_values($book['answers']))));
    $links = array_map(fn (string $l): string => explode('?', $l)[0], $links);
    // The pages for each kind of reader share one address, and the book of the website says which ones there are.
    $pages = [...$pages, ...array_column(json_decode((string) file_get_contents(base_path('../../packages/domain/website.json')), true)['pages'], 'path')];
    expect(array_diff($links, $pages))->toBe([]);
});
