<?php

declare(strict_types=1);

use App\Calls\Interpreter;
use App\Centres\Centre;
use App\Connections\SendFailed;
use App\Connections\Services\LiveKit;
use App\Diary\Visit;
use App\Messages\CentreMessage;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

const TOLK_DOCTOR = '0821234811';
const TOLK_PATIENT = '0831234812';
const TOLK_PHONE = '0841234813';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-01-05 12:00', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => TOLK_DOCTOR, '--call' => TOLK_PATIENT]);
    $this->centre = Centre::query()->sole();
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $this->turn = fn (string $state) => Update::query()->updateOrCreate(['key' => 'interpreter'], ['state' => $state, 'percent' => 0, 'first' => [$this->centre->id], 'started_at' => now(), 'step_at' => now()]);
    ($this->turn)('running');
    $this->visit = ($this->in)(fn (): Visit => Visit::query()->whereNotNull('link_id')->sole());
    $this->mine = "/me/visits/{$this->visit->link_id}/{$this->visit->id}/online";
    $this->room = "/centre/visits/{$this->visit->id}/online";
    $this->patient = fn () => at($this, TOLK_PATIENT);
    $this->doctor = fn () => at($this, TOLK_DOCTOR, $this->centre);
    $this->open = function (string $want = 'video'): void {
        ($this->patient)()->postJson("{$this->mine}/agree", ['version' => 1, 'agree' => true, 'want' => $want, 'place' => '12 Vilakazi Street, Soweto', 'reach' => ''])->assertOk();
        ($this->doctor)()->postJson("{$this->room}/admit")->assertOk();
    };
    $this->who = ['name' => 'Lindiwe Zulu', 'language' => 'isiZulu', 'phone' => TOLK_PHONE, 'kind' => 'trained', 'adult' => true];
    $this->ask = fn (array $change = []) => ($this->doctor)()->postJson("{$this->room}/interpreter", [...$this->who, ...$change]);
    $this->link = fn (): string => (string) parse_url((string) ($this->in)(fn (): string => (string) (CentreMessage::query()->where('template', 'interpreter_asked')->latest()->orderByDesc('id')->firstOrFail()->values['link'] ?? '')), PHP_URL_PATH);
    $this->alone = function (): void {
        $this->flushSession();
        app('auth')->forgetGuards();
    };
    $this->page = fn (): array => $this->get('/call')->assertOk()->viewData('page')['props'];
});

it('comes in only after the yes of the patient and an own promise', function (): void {
    ($this->ask)()->assertStatus(409);
    ($this->open)();
    ($this->ask)(['adult' => false])->assertJsonValidationErrors('adult');
    ($this->ask)()->assertOk()->assertJsonPath('room.interpreter.state', 'asked');
    ($this->ask)()->assertStatus(409);
    // Nobody hears of it before the patient has said yes.
    expect(($this->in)(fn () => CentreMessage::query()->where('template', 'interpreter_asked')->count()))->toBe(0);
    ($this->patient)()->postJson("{$this->mine}/interpreter", ['yes' => true])->assertOk()->assertJsonPath('room.interpreter.state', 'coming')->assertJsonPath('room.interpreter.language', 'isiZulu');

    ($this->alone)();
    $this->get(($this->link)())->assertRedirect('/call');
    $page = ($this->page)();
    expect($page)->side->toBe('interpreter')->promised->toBeFalse()->want->toBe('voice')->and(json_encode($page))->not->toContain(($this->in)(fn (): string => $this->visit->patient->first_name));
    $this->postJson('/call/ticket')->assertForbidden();
    $this->post('/call/promise', [])->assertSessionHasErrors('all');
    $this->post('/call/promise', ['all' => true])->assertRedirect('/call');
    $this->postJson('/call/ticket')->assertOk()->assertJsonPath('side', 'interpreter')->assertJsonPath('video', false);
    ($this->doctor)()->getJson("{$this->room}/now")->assertJsonPath('room.interpreter.state', 'here');
});

it('stays out after a no, and somebody else can be asked', function (): void {
    ($this->open)();
    ($this->ask)();
    ($this->patient)()->postJson("{$this->mine}/interpreter", ['yes' => false])->assertJsonPath('room.interpreter.state', 'no');
    expect(($this->in)(fn () => CentreMessage::query()->where('template', 'interpreter_asked')->count()))->toBe(0);
    ($this->ask)(['name' => 'Themba Zulu'])->assertOk()->assertJsonPath('room.interpreter.name', 'Themba Zulu');
});

it('goes out at once when one of both says so', function (): void {
    ($this->open)();
    ($this->ask)();
    ($this->patient)()->postJson("{$this->mine}/interpreter", ['yes' => true]);
    ($this->alone)();
    $this->get(($this->link)());
    $this->post('/call/promise', ['all' => true]);
    $far = session()->all();
    ($this->patient)()->postJson("{$this->mine}/interpreter/end")->assertOk()->assertJsonPath('room.interpreter', null);
    // The browser of the interpreter hears it from the server, and gets no new ticket.
    ($this->doctor)()->postJson("{$this->room}/notes", ['after' => 0])->assertJsonFragment(['kind' => 'out', 'text' => 'interpreter']);
    ($this->alone)();
    $this->withSession($far);
    $this->postJson('/call/ticket')->assertNotFound();
    expect(($this->page)()['open'])->toBeFalse()->and(($this->in)(fn () => Interpreter::query()->sole()->ended_at))->not->toBeNull()
        ->and(DB::table('interpreter_links')->count())->toBe(0);
});

it('is closed when the visit is over, and never in a chat', function (): void {
    ($this->open)('chat');
    ($this->ask)()->assertStatus(409);
    ($this->patient)()->postJson("{$this->mine}/agree", ['version' => 1, 'agree' => true, 'want' => 'voice', 'place' => '12 Vilakazi Street, Soweto', 'reach' => '']);
    ($this->ask)();
    ($this->patient)()->postJson("{$this->mine}/interpreter", ['yes' => true]);
    $link = ($this->link)();
    ($this->doctor)()->postJson("{$this->room}/finish", ['ended' => 'enough', 'known' => 'known']);
    ($this->alone)();
    $this->get($link);
    expect(($this->page)()['open'])->toBeFalse();
});

it('sends an interpreter out of a real service, and gives a short ticket without a camera', function (): void {
    $keys = ['url' => 'wss://calls.example.org', 'api_key' => 'key1', 'api_secret' => str_repeat('s', 32)];
    [, $body] = explode('.', (new LiveKit)->ticket($keys, 'v1', 'interpreter')['token']);
    $read = json_decode((string) base64_decode(strtr($body, '-_', '+/')), true);
    expect($read['video']['canPublishSources'])->toBe(['microphone'])->and($read['exp'] - now()->getTimestamp())->toBe(30);
    Http::fake(['*/RemoveParticipant' => Http::sequence()->push([])->push([], 404)->push([], 500)]);
    (new LiveKit)->out($keys, 'v1', 'interpreter');
    (new LiveKit)->out($keys, 'v1', 'interpreter');
    Http::assertSent(fn ($r): bool => $r->data() === ['room' => 'v1', 'identity' => 'interpreter']);
    expect(fn () => (new LiveKit)->out($keys, 'v1', 'interpreter'))->toThrow(SendFailed::class);
});

it('is not there without the update', function (): void {
    ($this->turn)('back');
    ($this->open)();
    ($this->ask)()->assertNotFound();
    ($this->doctor)()->getJson("{$this->room}/now")->assertJsonPath('room.mayInterpret', false)->assertJsonPath('room.interpreter', null);
});

it('forgets the phone number after 90 days, and keeps who it was', function (): void {
    ($this->open)();
    ($this->ask)()->assertOk();
    $this->artisan('talks:forget')->assertSuccessful();
    ($this->in)(fn () => expect(Interpreter::query()->sole()->details['phone'])->toBe(TOLK_PHONE));
    $this->travel(91)->days();
    $this->artisan('talks:forget')->assertSuccessful();
    ($this->in)(fn () => expect(Interpreter::query()->sole()->details)->toBe(['name' => 'Lindiwe Zulu', 'language' => 'isiZulu', 'phone' => '']));
});

it('is not shut out by the screen of the waiting room, which asks all the time from the same address', function (): void {
    for ($i = 0; $i < 31; $i++) {
        $this->getJson('/screen/state');
    }

    $this->get('/interpreter/'.str_repeat('a', 40))->assertRedirect('/call');

    for ($i = 0; $i < 29; $i++) {
        $this->get('/interpreter/'.str_repeat('b', 40));
    }

    $this->get('/interpreter/'.str_repeat('c', 40))->assertTooManyRequests();
});
